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
use Carbon\CarbonInterface;
use Database\Seeders\SystemWalletSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class CustomerApiTest extends TestCase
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

    public function test_salon_list_shows_only_active_salons_of_the_requested_city(): void
    {
        $tehran = City::create(['name' => 'Tehran', 'slug' => 'tehran']);
        $shiraz = City::create(['name' => 'Shiraz', 'slug' => 'shiraz']);

        $this->makeSalon('alpha', Salon::STATUS_ACTIVE, $tehran);
        $this->makeSalon('beta', Salon::STATUS_PENDING, $tehran);
        $this->makeSalon('gamma', Salon::STATUS_ACTIVE, $shiraz);

        $response = $this->getJson('/api/salons?city=tehran')->assertOk();

        $this->assertCount(1, $response->json('data'));
        $this->assertSame('alpha', $response->json('data.0.slug'));
    }

    public function test_salon_details_list_only_active_barbers(): void
    {
        $salon = $this->makeSalon('alpha');
        $this->makeMember($salon, 'Ali', isBarber: true);
        $this->makeMember($salon, 'Owner only', isBarber: false);

        $response = $this->getJson('/api/salons/alpha')->assertOk();

        $this->assertCount(1, $response->json('data.barbers'));
        $this->assertSame('Ali', $response->json('data.barbers.0.name'));
    }

    public function test_pending_salon_is_not_visible(): void
    {
        $this->makeSalon('hidden', Salon::STATUS_PENDING);

        $this->getJson('/api/salons/hidden')->assertNotFound();
    }

    public function test_slots_endpoint_returns_only_open_unbooked_future_slots_of_the_day(): void
    {
        $salon = $this->makeSalon('alpha');
        $member = $this->makeMember($salon, 'Ali');
        $day = now()->addDay()->setTime(9, 0);

        $open = $this->makeSlot($member, $day);
        $booked = $this->makeSlot($member, $day->copy()->addHour());
        $blocked = $this->makeSlot($member, $day->copy()->addHours(2), AvailabilitySlot::STATUS_BLOCKED);

        $this->bookings->createOnlineBooking($this->customerWithFunds(50000), $booked);

        $date = $open->starts_at->copy()->setTimezone('Asia/Tehran')->format('Y-m-d');

        $response = $this->getJson("/api/salons/alpha/barbers/{$member->id}/slots?date={$date}")->assertOk();

        $this->assertCount(1, $response->json('data'));
        $this->assertSame($open->id, $response->json('data.0.id'));
    }

    public function test_booking_requires_authentication(): void
    {
        $this->postJson('/api/bookings', ['slot_id' => 1])->assertUnauthorized();
    }

    public function test_customer_can_book_a_slot(): void
    {
        $customer = $this->customerWithFunds(50000);
        $slot = $this->bookableSlot();

        Passport::actingAs($customer);

        $this->postJson('/api/bookings', ['slot_id' => $slot->id])
            ->assertCreated()
            ->assertJsonPath('data.status', Booking::STATUS_CONFIRMED)
            ->assertJsonPath('data.commission_amount', 10000);

        $this->assertSame(40000, $this->wallets->walletFor($customer)->balance());
    }

    public function test_second_customer_gets_a_conflict_for_the_same_slot(): void
    {
        $slot = $this->bookableSlot();

        Passport::actingAs($this->customerWithFunds(50000));
        $this->postJson('/api/bookings', ['slot_id' => $slot->id])->assertCreated();

        Passport::actingAs($this->customerWithFunds(50000));
        $this->postJson('/api/bookings', ['slot_id' => $slot->id])
            ->assertStatus(409)
            ->assertJsonPath('code', 'slot_unavailable');
    }

    public function test_low_balance_returns_insufficient_funds(): void
    {
        $slot = $this->bookableSlot();

        Passport::actingAs($this->customerWithFunds(5000));

        $this->postJson('/api/bookings', ['slot_id' => $slot->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'insufficient_funds');
    }

    public function test_customer_can_cancel_own_booking_but_not_someone_elses(): void
    {
        $owner = $this->customerWithFunds(50000);
        $stranger = $this->customerWithFunds(50000);
        $booking = $this->bookings->createOnlineBooking($owner, $this->bookableSlot());

        Passport::actingAs($stranger);
        $this->postJson("/api/bookings/{$booking->public_id}/cancel")->assertForbidden();

        Passport::actingAs($owner);
        $this->postJson("/api/bookings/{$booking->public_id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', Booking::STATUS_CANCELLED_BY_CUSTOMER);
    }

    public function test_my_bookings_lists_only_own_bookings(): void
    {
        $mine = $this->customerWithFunds(50000);
        $other = $this->customerWithFunds(50000);

        $this->bookings->createOnlineBooking($mine, $this->bookableSlot());
        $this->bookings->createOnlineBooking($other, $this->bookableSlot());

        Passport::actingAs($mine);

        $this->assertCount(1, $this->getJson('/api/bookings')->assertOk()->json('data'));
    }

    public function test_wallet_endpoint_shows_balance_held_and_available(): void
    {
        $customer = $this->customerWithFunds(50000);
        $this->bookings->createOnlineBooking($customer, $this->bookableSlot());

        Passport::actingAs($customer);

        $this->getJson('/api/wallet')
            ->assertOk()
            ->assertJsonPath('data.balance', 40000)
            ->assertJsonPath('data.held', 20000)
            ->assertJsonPath('data.available', 20000);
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
            'gateway_ref' => 'ref-' . uniqid(),
            'paid_at' => now(),
        ]);

        $this->wallets->topUp($payment);

        return $user;
    }

    private function makeSalon(string $slug, string $status = Salon::STATUS_ACTIVE, ?City $city = null): Salon
    {
        $city ??= City::firstOrCreate(['slug' => 'tehran'], ['name' => 'Tehran']);

        return Salon::create([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'city_id' => $city->id,
            'status' => $status,
        ]);
    }

    private function makeMember(Salon $salon, string $name, bool $isBarber = true): SalonMember
    {
        $user = User::factory()->create(['name' => $name]);

        return SalonMember::create([
            'salon_id' => $salon->id,
            'user_id' => $user->id,
            'is_owner' => true,
            'is_barber' => $isBarber,
            'free_cancel_hours' => 2,
        ]);
    }

    private function makeSlot(SalonMember $member, CarbonInterface $startsAt, string $status = AvailabilitySlot::STATUS_OPEN): AvailabilitySlot
    {
        $template = ShiftTemplate::firstOrCreate(
            ['name' => 'Morning'],
            ['start_time' => '09:00:00', 'end_time' => '12:00:00'],
        );

        return AvailabilitySlot::create([
            'salon_member_id' => $member->id,
            'shift_template_id' => $template->id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addMinutes(30),
            'status' => $status,
        ]);
    }

    private function bookableSlot(): AvailabilitySlot
    {
        $salon = $this->makeSalon('salon-' . uniqid());
        $member = $this->makeMember($salon, 'Barber');

        return $this->makeSlot($member, now()->addDay()->setTime(9, 0));
    }
}
