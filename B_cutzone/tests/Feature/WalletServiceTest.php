<?php

namespace Tests\Feature;

use App\Exceptions\InsufficientFundsException;
use App\Models\Booking;
use App\Models\City;
use App\Models\Payment;
use App\Models\Salon;
use App\Models\SalonMember;
use App\Models\ShiftTemplate;
use App\Models\AvailabilitySlot;
use App\Models\User;
use App\Models\WalletHold;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Database\Seeders\SystemWalletSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class WalletServiceTest extends TestCase
{
    use RefreshDatabase;

    private WalletService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SystemWalletSeeder::class);
        $this->service = new WalletService();
    }

    public function test_top_up_credits_wallet_and_is_idempotent(): void
    {
        $user = User::factory()->create();
        $payment = $this->paidPayment($user, 100000);

        $first = $this->service->topUp($payment);
        $second = $this->service->topUp($payment);

        $this->assertSame($first, $second);
        $this->assertSame(100000, $this->service->walletFor($user)->balance());
        $this->assertSame(2, WalletTransaction::count());
        $this->assertSame(0, (int) WalletTransaction::sum('amount'));
    }

    public function test_transfer_moves_money_in_two_rows_that_sum_to_zero(): void
    {
        $customer = User::factory()->create();
        $this->service->topUp($this->paidPayment($customer, 50000));

        $customerWallet = $this->service->walletFor($customer);
        $platform = $this->service->platformWallet();

        $this->service->transfer($customerWallet, $platform, 10000, WalletTransaction::TYPE_COMMISSION, 'commission:test');

        $this->assertSame(40000, $customerWallet->balance());
        $this->assertSame(10000, $platform->balance());
        $this->assertSame(0, (int) WalletTransaction::sum('amount'));
    }

    public function test_transfer_with_same_key_applies_once(): void
    {
        $customer = User::factory()->create();
        $this->service->topUp($this->paidPayment($customer, 50000));

        $customerWallet = $this->service->walletFor($customer);
        $platform = $this->service->platformWallet();

        $a = $this->service->transfer($customerWallet, $platform, 10000, WalletTransaction::TYPE_COMMISSION, 'commission:same');
        $b = $this->service->transfer($customerWallet, $platform, 10000, WalletTransaction::TYPE_COMMISSION, 'commission:same');

        $this->assertSame($a, $b);
        $this->assertSame(40000, $customerWallet->balance());
    }

    public function test_transfer_fails_when_funds_are_insufficient(): void
    {
        $customer = User::factory()->create();
        $this->service->topUp($this->paidPayment($customer, 5000));

        $this->expectException(InsufficientFundsException::class);

        $this->service->transfer(
            $this->service->walletFor($customer),
            $this->service->platformWallet(),
            10000,
            WalletTransaction::TYPE_COMMISSION,
            'commission:too-much',
        );
    }

    public function test_hold_reduces_available_balance_and_release_restores_it(): void
    {
        $customer = User::factory()->create();
        $this->service->topUp($this->paidPayment($customer, 30000));
        $wallet = $this->service->walletFor($customer);
        $booking = $this->makeBooking($customer);

        $hold = $this->service->hold($wallet, $booking, 20000);

        $this->assertSame(10000, $this->service->available($wallet));
        $this->assertSame(30000, $wallet->balance());

        $this->service->releaseHold($hold);

        $this->assertSame(30000, $this->service->available($wallet));
    }

    public function test_hold_fails_when_available_balance_is_too_low(): void
    {
        $customer = User::factory()->create();
        $this->service->topUp($this->paidPayment($customer, 10000));
        $wallet = $this->service->walletFor($customer);
        $booking = $this->makeBooking($customer);

        $this->expectException(InsufficientFundsException::class);

        $this->service->hold($wallet, $booking, 20000);
    }

    public function test_capture_hold_pays_the_barber_earnings_bucket(): void
    {
        $customer = User::factory()->create();
        $barber = User::factory()->create();
        $this->service->topUp($this->paidPayment($customer, 30000));
        $customerWallet = $this->service->walletFor($customer);
        $barberWallet = $this->service->walletFor($barber);
        $booking = $this->makeBooking($customer);

        $hold = $this->service->hold($customerWallet, $booking, 20000);
        $group = $this->service->captureHold($hold, $barberWallet, WalletTransaction::TYPE_PENALTY_PAYOUT, 'penalty:booking-'.$booking->id);
        $again = $this->service->captureHold($hold->fresh(), $barberWallet, WalletTransaction::TYPE_PENALTY_PAYOUT, 'penalty:booking-'.$booking->id);

        $this->assertSame($group, $again);
        $this->assertSame(10000, $customerWallet->balance());
        $this->assertSame(20000, $barberWallet->balance());
        $this->assertSame(WalletHold::STATUS_CAPTURED, $hold->fresh()->status);
        $this->assertSame(
            20000,
            (int) $barberWallet->transactions()->where('bucket', WalletTransaction::BUCKET_EARNINGS)->sum('amount'),
        );
        $this->assertSame(0, (int) WalletTransaction::sum('amount'));
    }

    public function test_released_hold_cannot_be_captured(): void
    {
        $customer = User::factory()->create();
        $this->service->topUp($this->paidPayment($customer, 30000));
        $wallet = $this->service->walletFor($customer);
        $booking = $this->makeBooking($customer);

        $hold = $this->service->hold($wallet, $booking, 20000);
        $this->service->releaseHold($hold);

        $this->expectException(LogicException::class);

        $this->service->captureHold($hold->fresh(), $this->service->platformWallet(), WalletTransaction::TYPE_PENALTY_PAYOUT, 'penalty:released');
    }

    public function test_ledger_rows_are_immutable(): void
    {
        $user = User::factory()->create();
        $this->service->topUp($this->paidPayment($user, 1000));

        $row = WalletTransaction::first();

        $this->expectException(LogicException::class);

        $row->update(['amount' => 5]);
    }

    private function paidPayment(User $user, int $amount): Payment
    {
        return Payment::create([
            'user_id' => $user->id,
            'gateway' => 'test',
            'amount' => $amount,
            'status' => Payment::STATUS_PAID,
            'gateway_ref' => 'ref-'.uniqid(),
            'paid_at' => now(),
        ]);
    }

    private function makeBooking(User $customer): Booking
    {
        $city = City::firstOrCreate(['slug' => 'tehran'], ['name' => 'Tehran']);
        $salon = Salon::create(['name' => 'Salon', 'slug' => 'salon-'.uniqid(), 'city_id' => $city->id, 'status' => 'active']);
        $owner = User::factory()->create();
        $member = SalonMember::create(['salon_id' => $salon->id, 'user_id' => $owner->id, 'is_owner' => true, 'is_barber' => true]);
        $template = ShiftTemplate::create(['name' => 'Morning', 'start_time' => '09:00:00', 'end_time' => '12:00:00']);
        $slot = AvailabilitySlot::create([
            'salon_member_id' => $member->id,
            'shift_template_id' => $template->id,
            'starts_at' => now()->addDay()->setTime(9, 0),
            'ends_at' => now()->addDay()->setTime(9, 30),
        ]);

        return Booking::create([
            'salon_id' => $salon->id,
            'salon_member_id' => $member->id,
            'availability_slot_id' => $slot->id,
            'customer_user_id' => $customer->id,
            'starts_at' => $slot->starts_at,
            'ends_at' => $slot->ends_at,
            'status' => Booking::STATUS_CONFIRMED,
            'source' => Booking::SOURCE_ONLINE,
        ]);
    }
}
