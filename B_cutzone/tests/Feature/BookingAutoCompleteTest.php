<?php

namespace Tests\Feature;

use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\City;
use App\Models\Payment;
use App\Models\PlatformSetting;
use App\Models\Salon;
use App\Models\SalonMember;
use App\Models\ShiftTemplate;
use App\Models\User;
use App\Services\BookingService;
use App\Services\WalletService;
use Database\Seeders\SystemWalletSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class BookingAutoCompleteTest extends TestCase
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
        $this->setting('no_show_window_hours', 24);
    }

    public function test_no_show_cannot_be_marked_after_the_window_closes(): void
    {
        $booking = $this->confirmedBooking();
        $this->moveToPast($booking, 25);

        $this->expectException(LogicException::class);

        $this->bookings->markNoShow($booking);
    }

    public function test_no_show_can_be_marked_inside_the_window(): void
    {
        $booking = $this->confirmedBooking();
        $this->moveToPast($booking, 5);

        $this->bookings->markNoShow($booking);

        $this->assertSame(Booking::STATUS_NO_SHOW, $booking->fresh()->status);
    }

    public function test_auto_complete_completes_only_bookings_past_the_window(): void
    {
        $customer = $this->customerWithFunds(100000);

        $overdue = $this->confirmedBooking($customer);
        $this->moveToPast($overdue, 26);

        $insideWindow = $this->confirmedBooking($customer);
        $this->moveToPast($insideWindow, 2);

        $future = $this->confirmedBooking($customer);

        $count = $this->bookings->autoCompleteOverdue();

        $this->assertSame(1, $count);
        $this->assertSame(Booking::STATUS_COMPLETED, $overdue->fresh()->status);
        $this->assertSame(Booking::STATUS_CONFIRMED, $insideWindow->fresh()->status);
        $this->assertSame(Booking::STATUS_CONFIRMED, $future->fresh()->status);

        $this->assertSame(0, $this->bookings->autoCompleteOverdue());
    }

    public function test_auto_complete_releases_the_penalty_hold(): void
    {
        $customer = $this->customerWithFunds(50000);
        $booking = $this->confirmedBooking($customer);
        $this->moveToPast($booking, 30);

        $wallet = $this->wallets->walletFor($customer);
        $this->assertSame(20000, $this->wallets->available($wallet));

        $this->bookings->autoCompleteOverdue();

        $this->assertSame(40000, $this->wallets->available($wallet));
    }

    private function setting(string $key, int $value): void
    {
        PlatformSetting::updateOrCreate(['key' => $key], ['value' => (string) $value, 'type' => 'int']);
    }

    private function customerWithFunds(int $amount): User
    {
        $user = User::factory()->create();

        $payment = Payment::create([
            'user_id' => $user->id,
            'gateway' => 'test',
            'amount' => $amount,
            'status' => Payment::STATUS_PAID,
            'gateway_ref' => 'ref-'.uniqid(),
            'paid_at' => now(),
        ]);

        $this->wallets->topUp($payment);

        return $user;
    }

    private function confirmedBooking(?User $customer = null): Booking
    {
        $customer ??= $this->customerWithFunds(50000);

        return $this->bookings->createOnlineBooking($customer, $this->makeSlot());
    }

    private function moveToPast(Booking $booking, int $hoursAgoEnd): void
    {
        $booking->update([
            'starts_at' => now()->subHours($hoursAgoEnd)->subMinutes(30),
            'ends_at' => now()->subHours($hoursAgoEnd),
        ]);
    }

    private function makeSlot(): AvailabilitySlot
    {
        $startsAt = now()->addDay()->setTime(9, 0)->addMinutes(random_int(1, 500) * 7);

        $city = City::firstOrCreate(['slug' => 'tehran'], ['name' => 'Tehran']);
        $salon = Salon::create(['name' => 'Salon', 'slug' => 'salon-'.uniqid(), 'city_id' => $city->id, 'status' => 'active']);
        $barber = User::factory()->create();
        $member = SalonMember::create([
            'salon_id' => $salon->id,
            'user_id' => $barber->id,
            'is_owner' => true,
            'is_barber' => true,
            'free_cancel_hours' => 2,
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
