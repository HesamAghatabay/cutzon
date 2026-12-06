<?php

namespace Tests\Feature;

use App\Exceptions\InsufficientFundsException;
use App\Exceptions\SlotNotAvailableException;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\City;
use App\Models\Payment;
use App\Models\PlatformSetting;
use App\Models\Salon;
use App\Models\SalonMember;
use App\Models\ShiftTemplate;
use App\Models\User;
use App\Models\WalletHold;
use App\Models\WalletTransaction;
use App\Services\BookingService;
use App\Services\WalletService;
use Carbon\CarbonInterface;
use Database\Seeders\SystemWalletSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingServiceTest extends TestCase
{
    use RefreshDatabase;

    private WalletService $wallets;

    private BookingService $bookings;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SystemWalletSeeder::class);

        $this->wallets = new WalletService();
        $this->bookings = new BookingService($this->wallets);

        $this->setting('booking_commission_amount', 10000);
        $this->setting('no_show_penalty_amount', 20000);
        $this->setting('min_wallet_balance', 0);
        $this->setting('default_free_cancel_hours', 0);
    }

    public function test_online_booking_charges_commission_and_holds_penalty(): void
    {
        $customer = $this->customerWithFunds(50000);
        $slot = $this->makeSlot();

        $booking = $this->bookings->createOnlineBooking($customer, $slot);
        $wallet = $this->wallets->walletFor($customer);

        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->status);
        $this->assertSame(10000, $booking->commission_amount);
        $this->assertSame(20000, $booking->penalty_amount);
        $this->assertTrue($booking->free_cancel_until->equalTo($slot->starts_at->copy()->subHours(2)));
        $this->assertSame(40000, $wallet->balance());
        $this->assertSame(20000, $this->wallets->available($wallet));
        $this->assertSame(10000, $this->wallets->platformWallet()->balance());
        $this->assertSame(0, (int) WalletTransaction::sum('amount'));
    }

    public function test_booking_fails_when_funds_are_too_low_and_leaves_no_trace(): void
    {
        $customer = $this->customerWithFunds(15000);
        $slot = $this->makeSlot();

        $this->expectException(InsufficientFundsException::class);

        try {
            $this->bookings->createOnlineBooking($customer, $slot);
        } finally {
            $this->assertSame(0, Booking::count());
            $this->assertSame(0, WalletHold::count());
            $this->assertSame(2, WalletTransaction::count());
        }
    }

    public function test_same_slot_cannot_be_booked_twice(): void
    {
        $first = $this->customerWithFunds(50000);
        $second = $this->customerWithFunds(50000);
        $slot = $this->makeSlot();

        $this->bookings->createOnlineBooking($first, $slot);

        $this->expectException(SlotNotAvailableException::class);

        $this->bookings->createOnlineBooking($second, $slot);
    }

    public function test_past_slot_cannot_be_booked(): void
    {
        $customer = $this->customerWithFunds(50000);
        $slot = $this->makeSlot(now()->subHour());

        $this->expectException(SlotNotAvailableException::class);

        $this->bookings->createOnlineBooking($customer, $slot);
    }

    public function test_free_cancellation_refunds_commission_releases_hold_and_frees_the_slot(): void
    {
        $customer = $this->customerWithFunds(50000);
        $other = $this->customerWithFunds(50000);
        $slot = $this->makeSlot();

        $booking = $this->bookings->createOnlineBooking($customer, $slot);
        $this->bookings->cancel($booking, BookingService::CANCELLED_BY_CUSTOMER);

        $wallet = $this->wallets->walletFor($customer);

        $this->assertSame(Booking::STATUS_CANCELLED_BY_CUSTOMER, $booking->fresh()->status);
        $this->assertSame(50000, $wallet->balance());
        $this->assertSame(50000, $this->wallets->available($wallet));
        $this->assertSame(0, $this->wallets->platformWallet()->balance());

        $rebooked = $this->bookings->createOnlineBooking($other, $slot);

        $this->assertSame(Booking::STATUS_CONFIRMED, $rebooked->status);
    }

    public function test_late_customer_cancellation_keeps_the_commission(): void
    {
        $customer = $this->customerWithFunds(50000);
        $slot = $this->makeSlot();

        $booking = $this->bookings->createOnlineBooking($customer, $slot);
        $booking->update(['free_cancel_until' => now()->subMinute()]);

        $this->bookings->cancel($booking, BookingService::CANCELLED_BY_CUSTOMER);

        $wallet = $this->wallets->walletFor($customer);

        $this->assertSame(40000, $wallet->balance());
        $this->assertSame(40000, $this->wallets->available($wallet));
        $this->assertSame(10000, $this->wallets->platformWallet()->balance());
    }

    public function test_barber_cancellation_always_refunds(): void
    {
        $customer = $this->customerWithFunds(50000);
        $slot = $this->makeSlot();

        $booking = $this->bookings->createOnlineBooking($customer, $slot);
        $booking->update(['free_cancel_until' => now()->subMinute()]);

        $this->bookings->cancel($booking, BookingService::CANCELLED_BY_BARBER);

        $this->assertSame(Booking::STATUS_CANCELLED_BY_BARBER, $booking->fresh()->status);
        $this->assertSame(50000, $this->wallets->walletFor($customer)->balance());
        $this->assertSame(0, $this->wallets->platformWallet()->balance());
    }

    public function test_no_show_pays_the_penalty_to_the_barber(): void
    {
        $customer = $this->customerWithFunds(50000);
        $slot = $this->makeSlot();
        $barber = $slot->salonMember->user;

        $booking = $this->bookings->createOnlineBooking($customer, $slot);
        $booking->update([
            'starts_at' => now()->subHour(),
            'ends_at' => now()->subMinutes(30),
        ]);

        $this->bookings->markNoShow($booking);

        $barberWallet = $this->wallets->walletFor($barber);

        $this->assertSame(Booking::STATUS_NO_SHOW, $booking->fresh()->status);
        $this->assertSame(20000, $this->wallets->walletFor($customer)->balance());
        $this->assertSame(20000, $barberWallet->balance());
        $this->assertSame(
            20000,
            (int) $barberWallet->transactions()->where('bucket', WalletTransaction::BUCKET_EARNINGS)->sum('amount'),
        );
        $this->assertSame(0, (int) WalletTransaction::sum('amount'));
    }

    public function test_completed_booking_releases_the_hold(): void
    {
        $customer = $this->customerWithFunds(50000);
        $slot = $this->makeSlot();

        $booking = $this->bookings->createOnlineBooking($customer, $slot);
        $this->bookings->markCompleted($booking);

        $wallet = $this->wallets->walletFor($customer);

        $this->assertSame(Booking::STATUS_COMPLETED, $booking->fresh()->status);
        $this->assertSame(40000, $wallet->balance());
        $this->assertSame(40000, $this->wallets->available($wallet));
    }

    public function test_manual_booking_charges_the_actor_and_has_no_hold(): void
    {
        $slot = $this->makeSlot();
        $actor = $slot->salonMember->user;
        $this->topUp($actor, 30000);

        $booking = $this->bookings->createManualBooking($actor, $slot, null, 'Walk-in guest', '09120000001');

        $this->assertSame(Booking::SOURCE_MANUAL, $booking->source);
        $this->assertNull($booking->customer_user_id);
        $this->assertSame('09120000001', $booking->guest_phone);
        $this->assertSame($actor->id, $booking->created_by_user_id);
        $this->assertSame(20000, $this->wallets->walletFor($actor)->balance());
        $this->assertSame(0, WalletHold::count());

        $this->bookings->cancel($booking, BookingService::CANCELLED_BY_BARBER);

        $this->assertSame(30000, $this->wallets->walletFor($actor)->balance());
    }

    private function setting(string $key, int $value): void
    {
        PlatformSetting::updateOrCreate(['key' => $key], ['value' => (string) $value, 'type' => 'int']);
    }

    private function topUp(User $user, int $amount): void
    {
        $payment = Payment::create([
            'user_id' => $user->id,
            'gateway' => 'test',
            'amount' => $amount,
            'status' => Payment::STATUS_PAID,
            'gateway_ref' => 'ref-'.uniqid(),
            'paid_at' => now(),
        ]);

        $this->wallets->topUp($payment);
    }

    private function customerWithFunds(int $amount): User
    {
        $user = User::factory()->create();
        $this->topUp($user, $amount);

        return $user;
    }

    private function makeSlot(?CarbonInterface $startsAt = null, int $freeCancelHours = 2): AvailabilitySlot
    {
        $startsAt ??= now()->addDay()->setTime(9, 0);

        $city = City::firstOrCreate(['slug' => 'tehran'], ['name' => 'Tehran']);
        $salon = Salon::create(['name' => 'Salon', 'slug' => 'salon-'.uniqid(), 'city_id' => $city->id, 'status' => 'active']);
        $barber = User::factory()->create();
        $member = SalonMember::create([
            'salon_id' => $salon->id,
            'user_id' => $barber->id,
            'is_owner' => true,
            'is_barber' => true,
            'free_cancel_hours' => $freeCancelHours,
        ]);
        $template = ShiftTemplate::firstOrCreate(
            ['name' => 'Morning'],
            ['start_time' => '09:00:00', 'end_time' => '12:00:00'],
        );

        return AvailabilitySlot::create([
            'salon_member_id' => $member->id,
            'shift_template_id' => $template->id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addMinutes(30),
        ]);
    }
}
