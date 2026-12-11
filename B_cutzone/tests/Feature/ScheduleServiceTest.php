<?php

namespace Tests\Feature;

use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\City;
use App\Models\PlatformSetting;
use App\Models\Salon;
use App\Models\SalonMember;
use App\Models\ShiftTemplate;
use App\Models\User;
use App\Services\ScheduleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class ScheduleServiceTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Tehran';

    private ScheduleService $schedule;

    private SalonMember $member;

    private ShiftTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-10 06:00:00');

        PlatformSetting::updateOrCreate(['key' => 'schedule_edit_deadline_hours'], ['value' => '4', 'type' => 'int']);

        $this->schedule = new ScheduleService();

        $city = City::create(['name' => 'Tehran', 'slug' => 'tehran']);
        $salon = Salon::create(['name' => 'Salon', 'slug' => 'salon', 'city_id' => $city->id, 'status' => 'active']);
        $this->member = SalonMember::create([
            'salon_id' => $salon->id,
            'user_id' => User::factory()->create()->id,
            'is_owner' => true,
            'is_barber' => true,
        ]);
        $this->template = ShiftTemplate::create(['name' => 'Morning', 'start_time' => '09:00:00', 'end_time' => '12:00:00']);
        $this->member->shiftTemplates()->attach($this->template->id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_week_starts_on_saturday(): void
    {
        $this->assertSame('2026-12-05', $this->schedule->weekStart('2026-12-10', self::TZ));
        $this->assertSame('2026-12-12', $this->schedule->weekStart('2026-12-12', self::TZ));
        $this->assertSame('2026-12-05', $this->schedule->weekStart('2026-12-11', self::TZ));
    }

    public function test_windows_follow_the_chosen_density(): void
    {
        foreach ([1 => 3, 2 => 6, 3 => 9, 4 => 12] as $perHour => $expected) {
            $this->assertCount($expected, $this->schedule->windows($this->template, '2026-12-12', self::TZ, $perHour));
        }

        $first = $this->schedule->windows($this->template, '2026-12-12', self::TZ, 2)[0];

        $this->assertSame('2026-12-12 05:30:00', $first[0]->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-12 06:00:00', $first[1]->format('Y-m-d H:i:s'));
    }

    public function test_an_unsupported_density_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->schedule->windows($this->template, '2026-12-12', self::TZ, 5);
    }

    public function test_selected_windows_become_open_slots_in_utc(): void
    {
        $result = $this->schedule->applyTemplateDay($this->member, $this->template, '2026-12-12', 2, [
            '2026-12-12 05:30:00',
            '2026-12-12 06:00:00',
        ]);

        $this->assertSame(2, $result['created']);
        $this->assertSame(2, AvailabilitySlot::count());

        $slot = AvailabilitySlot::orderBy('starts_at')->first();

        $this->assertSame('2026-12-12 05:30:00', $slot->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-12 06:00:00', $slot->ends_at->format('Y-m-d H:i:s'));
        $this->assertSame(AvailabilitySlot::STATUS_OPEN, $slot->status);
    }

    public function test_unselected_slots_are_removed(): void
    {
        $this->applyKeys(['2026-12-12 05:30:00', '2026-12-12 06:00:00', '2026-12-12 06:30:00']);

        $result = $this->applyKeys(['2026-12-12 05:30:00']);

        $this->assertSame(2, $result['removed']);
        $this->assertSame(1, AvailabilitySlot::count());
    }

    public function test_a_booked_slot_is_never_removed(): void
    {
        $this->applyKeys(['2026-12-12 05:30:00', '2026-12-12 06:00:00']);

        $booked = AvailabilitySlot::orderBy('starts_at')->first();
        $this->bookSlot($booked, Booking::STATUS_CONFIRMED);

        $result = $this->applyKeys([]);

        $this->assertSame(1, $result['removed']);
        $this->assertSame(1, $result['kept']);
        $this->assertNotNull(AvailabilitySlot::find($booked->id));
        $this->assertSame(AvailabilitySlot::STATUS_OPEN, $booked->fresh()->status);
    }

    public function test_a_slot_with_only_a_cancelled_booking_is_blocked_and_can_be_reopened(): void
    {
        $this->applyKeys(['2026-12-12 05:30:00']);

        $slot = AvailabilitySlot::first();
        $this->bookSlot($slot, Booking::STATUS_CANCELLED_BY_CUSTOMER);

        $this->applyKeys([]);

        $this->assertSame(AvailabilitySlot::STATUS_BLOCKED, $slot->fresh()->status);

        $this->applyKeys(['2026-12-12 05:30:00']);

        $this->assertSame(AvailabilitySlot::STATUS_OPEN, $slot->fresh()->status);
    }

    public function test_changing_density_never_overlaps_a_booked_slot(): void
    {
        $this->applyKeys(['2026-12-12 05:30:00', '2026-12-12 06:00:00']);

        $booked = AvailabilitySlot::orderBy('starts_at')->first();
        $this->bookSlot($booked, Booking::STATUS_CONFIRMED);

        $result = $this->schedule->applyTemplateDay($this->member, $this->template, '2026-12-12', 1, [
            '2026-12-12 05:30:00',
            '2026-12-12 06:30:00',
        ]);

        $this->assertSame(1, $result['created']);
        $this->assertSame('2026-12-12 06:00:00', $booked->fresh()->ends_at->format('Y-m-d H:i:s'));
        $this->assertNotNull(AvailabilitySlot::where('starts_at', '2026-12-12 06:30:00')->first());
    }

    public function test_slots_inside_the_edit_deadline_cannot_be_added(): void
    {
        $keys = collect($this->schedule->windows($this->template, '2026-12-10', self::TZ, 2))
            ->map(fn (array $window) => $window[0]->format('Y-m-d H:i:s'))
            ->all();

        $result = $this->schedule->applyTemplateDay($this->member, $this->template, '2026-12-10', 2, $keys);

        $this->assertSame(0, $result['created']);
        $this->assertSame(0, AvailabilitySlot::count());
    }

    public function test_a_template_that_is_not_assigned_is_rejected(): void
    {
        $other = ShiftTemplate::create(['name' => 'Evening', 'start_time' => '16:00:00', 'end_time' => '19:00:00']);

        $this->expectException(InvalidArgumentException::class);

        $this->schedule->applyTemplateDay($this->member, $other, '2026-12-12', 2, []);
    }

    public function test_the_day_grid_marks_selected_and_booked_windows(): void
    {
        $this->applyKeys(['2026-12-12 05:30:00', '2026-12-12 06:00:00']);
        $this->bookSlot(AvailabilitySlot::orderBy('starts_at')->first(), Booking::STATUS_CONFIRMED);

        $grid = $this->schedule->dayGrid($this->member, '2026-12-12');
        $windows = collect($grid[0]['windows'])->keyBy('key');

        $this->assertSame(2, $grid[0]['per_hour']);
        $this->assertTrue($windows['2026-12-12 05:30:00']['selected']);
        $this->assertSame('booked', $windows['2026-12-12 05:30:00']['locked']);
        $this->assertTrue($windows['2026-12-12 06:00:00']['selected']);
        $this->assertNull($windows['2026-12-12 06:00:00']['locked']);
        $this->assertFalse($windows['2026-12-12 06:30:00']['selected']);
    }

    public function test_copying_the_previous_week_repeats_days_and_density(): void
    {
        Carbon::setTestNow('2026-12-01 06:00:00');

        $this->schedule->applyTemplateDay($this->member, $this->template, '2026-12-05', 2, [
            '2026-12-05 05:30:00',
            '2026-12-05 06:00:00',
        ]);
        $this->schedule->applyTemplateDay($this->member, $this->template, '2026-12-07', 3, [
            '2026-12-07 05:30:00',
            '2026-12-07 05:50:00',
            '2026-12-07 06:10:00',
        ]);

        $result = $this->schedule->copyPreviousWeek($this->member, '2026-12-12');

        $this->assertSame(5, $result['created']);
        $this->assertSame(10, AvailabilitySlot::count());
        $this->assertNotNull(AvailabilitySlot::where('starts_at', '2026-12-12 05:30:00')->first());
        $this->assertNotNull(AvailabilitySlot::where('starts_at', '2026-12-12 06:00:00')->first());

        $monday = AvailabilitySlot::where('starts_at', '2026-12-14 05:50:00')->first();

        $this->assertNotNull($monday);
        $this->assertSame('2026-12-14 06:10:00', $monday->ends_at->format('Y-m-d H:i:s'));
    }

    /**
     * @param  array<int, string>  $keys
     * @return array{created: int, removed: int, kept: int}
     */
    private function applyKeys(array $keys, int $perHour = 2): array
    {
        return $this->schedule->applyTemplateDay($this->member, $this->template, '2026-12-12', $perHour, $keys);
    }

    private function bookSlot(AvailabilitySlot $slot, string $status): Booking
    {
        return Booking::create([
            'salon_id' => $this->member->salon_id,
            'salon_member_id' => $this->member->id,
            'availability_slot_id' => $slot->id,
            'customer_user_id' => User::factory()->create()->id,
            'starts_at' => $slot->starts_at,
            'ends_at' => $slot->ends_at,
            'status' => $status,
            'source' => Booking::SOURCE_ONLINE,
        ]);
    }
}
