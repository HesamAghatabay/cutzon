<?php

namespace App\Services;

use App\Models\AvailabilitySlot;
use App\Models\PlatformSetting;
use App\Models\SalonMember;
use App\Models\ShiftTemplate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ScheduleService
{
    public const ALLOWED_PER_HOUR = [1, 2, 3, 4];

    public const DEFAULT_PER_HOUR = 2;

    public const DEFAULT_EDIT_DEADLINE_HOURS = 4;

    /**
     * The week starts on Saturday. Returns the local date (Y-m-d) of that Saturday.
     */
    public function weekStart(string $date, string $timezone): string
    {
        $day = CarbonImmutable::parse($date, $timezone)->startOfDay();

        return $day->subDays(($day->dayOfWeek + 1) % 7)->format('Y-m-d');
    }

    /**
     * Slots may not be changed when they start sooner than this many hours from now.
     */
    public function deadlineHours(): int
    {
        return (int) PlatformSetting::get('schedule_edit_deadline_hours', self::DEFAULT_EDIT_DEADLINE_HOURS);
    }

    /**
     * Slot windows (UTC) that one shift template produces on a local date for a number of clients per hour.
     *
     * @return array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    public function windows(ShiftTemplate $template, string $date, string $timezone, int $perHour): array
    {
        $this->assertPerHour($perHour);

        $step = intdiv(60, $perHour);
        $start = CarbonImmutable::parse($date.' '.substr($template->start_time, 0, 5), $timezone);
        $end = CarbonImmutable::parse($date.' '.substr($template->end_time, 0, 5), $timezone);

        $windows = [];

        for ($cursor = $start; $cursor->addMinutes($step)->lessThanOrEqualTo($end); $cursor = $cursor->addMinutes($step)) {
            $windows[] = [$cursor->utc(), $cursor->addMinutes($step)->utc()];
        }

        return $windows;
    }

    /**
     * Make the open slots of one barber, one shift template and one local date match the selected starts.
     * Booked slots and slots inside the edit deadline are never changed.
     * A slot that ever had a booking is blocked instead of deleted (the booking keeps pointing at it).
     *
     * @param  array<int, string>  $selectedKeys  slot starts in UTC, format "Y-m-d H:i:s"
     * @return array{created: int, removed: int, kept: int}
     */
    public function applyTemplateDay(SalonMember $member, ShiftTemplate $template, string $date, int $perHour, array $selectedKeys): array
    {
        $this->assertPerHour($perHour);

        if (! $member->is_barber) {
            throw new InvalidArgumentException('Only a barber has a schedule.');
        }

        if (! $member->shiftTemplates()->whereKey($template->id)->exists()) {
            throw new InvalidArgumentException('This shift template is not assigned to the barber.');
        }

        $timezone = $member->salon->timezone;
        $deadline = now()->addHours($this->deadlineHours());
        $selected = array_flip($selectedKeys);

        return DB::transaction(function () use ($member, $template, $date, $perHour, $timezone, $deadline, $selected) {
            $created = 0;
            $removed = 0;
            $kept = 0;

            $wanted = [];

            foreach ($this->windows($template, $date, $timezone, $perHour) as [$start, $end]) {
                $key = $start->format('Y-m-d H:i:s');

                if (isset($selected[$key])) {
                    $wanted[$key] = [$start, $end];
                }
            }

            foreach ($this->existingSlots($member, $template, $date, $timezone, true) as $slot) {
                $key = $slot->starts_at->format('Y-m-d H:i:s');
                $hasActiveBooking = $slot->bookings()->active()->exists();
                $locked = $hasActiveBooking || $slot->starts_at->lessThan($deadline);
                $matches = isset($wanted[$key]) && $slot->ends_at->equalTo($wanted[$key][1]);

                if ($matches) {
                    unset($wanted[$key]);

                    if ($slot->status !== AvailabilitySlot::STATUS_OPEN && ! $locked) {
                        $slot->update(['status' => AvailabilitySlot::STATUS_OPEN]);
                        $created++;
                    } else {
                        $kept++;
                    }

                    continue;
                }

                if ($locked) {
                    $kept++;

                    continue;
                }

                if ($slot->status === AvailabilitySlot::STATUS_BLOCKED) {
                    continue;
                }

                if ($slot->bookings()->exists()) {
                    $slot->update(['status' => AvailabilitySlot::STATUS_BLOCKED]);
                } else {
                    $slot->delete();
                }

                $removed++;
            }

            foreach ($wanted as [$start, $end]) {
                if ($start->lessThan($deadline)) {
                    continue;
                }

                $sameStart = AvailabilitySlot::query()
                    ->where('salon_member_id', $member->id)
                    ->where('starts_at', $start)
                    ->first();

                if ($sameStart !== null) {
                    if ($sameStart->bookings()->active()->exists()) {
                        continue;
                    }

                    $sameStart->update([
                        'shift_template_id' => $template->id,
                        'ends_at' => $end,
                        'status' => AvailabilitySlot::STATUS_OPEN,
                    ]);
                    $created++;

                    continue;
                }

                $overlaps = AvailabilitySlot::query()
                    ->where('salon_member_id', $member->id)
                    ->where('starts_at', '<', $end)
                    ->where('ends_at', '>', $start)
                    ->where(function ($query) {
                        $query->where('status', AvailabilitySlot::STATUS_OPEN)
                            ->orWhereHas('bookings', fn ($bookings) => $bookings->active());
                    })
                    ->exists();

                if ($overlaps) {
                    continue;
                }

                AvailabilitySlot::create([
                    'salon_member_id' => $member->id,
                    'shift_template_id' => $template->id,
                    'starts_at' => $start,
                    'ends_at' => $end,
                    'status' => AvailabilitySlot::STATUS_OPEN,
                ]);
                $created++;
            }

            return ['created' => $created, 'removed' => $removed, 'kept' => $kept];
        });
    }

    /**
     * Make the week that starts on $weekStart look like the previous week (same templates, density and times).
     * Locked slots in the target week are left as they are.
     *
     * @return array{created: int, removed: int, kept: int}
     */
    public function copyPreviousWeek(SalonMember $member, string $weekStart): array
    {
        $timezone = $member->salon->timezone;
        $totals = ['created' => 0, 'removed' => 0, 'kept' => 0];
        $templates = $member->shiftTemplates()->get();

        for ($i = 0; $i < 7; $i++) {
            $targetDate = CarbonImmutable::parse($weekStart, $timezone)->addDays($i)->format('Y-m-d');
            $sourceDate = CarbonImmutable::parse($weekStart, $timezone)->subDays(7 - $i)->format('Y-m-d');

            foreach ($templates as $template) {
                $source = $this->existingSlots($member, $template, $sourceDate, $timezone)
                    ->where('status', AvailabilitySlot::STATUS_OPEN);

                $perHour = $this->detectPerHour($source) ?? self::DEFAULT_PER_HOUR;

                $keys = $source
                    ->map(fn (AvailabilitySlot $slot) => CarbonImmutable::instance($slot->starts_at)
                        ->setTimezone($timezone)
                        ->addDays(7)
                        ->utc()
                        ->format('Y-m-d H:i:s'))
                    ->values()
                    ->all();

                $result = $this->applyTemplateDay($member, $template, $targetDate, $perHour, $keys);

                foreach ($totals as $name => $value) {
                    $totals[$name] = $value + $result[$name];
                }
            }
        }

        return $totals;
    }

    /**
     * Everything the schedule screen needs for one day: for each allowed template, the density and the windows.
     * A window is "selected" when an open slot with the same start and end exists.
     * It is "locked" when it has an active booking ("booked") or starts inside the edit deadline ("deadline").
     *
     * @param  array<int, int>  $perHourByTemplate  explicit densities chosen by the barber (template id => per hour)
     * @return array<int, array{id: int, name: string, range: string, per_hour: int, windows: array<int, array{key: string, label: string, selected: bool, locked: string|null}>}>
     */
    public function dayGrid(SalonMember $member, string $date, array $perHourByTemplate = []): array
    {
        $timezone = $member->salon->timezone;
        $deadline = now()->addHours($this->deadlineHours());
        $groups = [];

        $templates = $member->shiftTemplates()->where('is_active', true)->orderBy('start_time')->get();

        foreach ($templates as $template) {
            $existing = $this->existingSlots($member, $template, $date, $timezone);

            $perHour = isset($perHourByTemplate[$template->id])
                ? (int) $perHourByTemplate[$template->id]
                : ($this->detectPerHour($existing->where('status', AvailabilitySlot::STATUS_OPEN)) ?? self::DEFAULT_PER_HOUR);

            $byStart = $existing->keyBy(fn (AvailabilitySlot $slot) => $slot->starts_at->format('Y-m-d H:i:s'));
            $windows = [];

            foreach ($this->windows($template, $date, $timezone, $perHour) as [$start, $end]) {
                $key = $start->format('Y-m-d H:i:s');
                $slot = $byStart->get($key);
                $selected = $slot !== null
                    && $slot->status === AvailabilitySlot::STATUS_OPEN
                    && $slot->ends_at->equalTo($end);
                $booked = $slot !== null && $slot->bookings()->active()->exists();

                $windows[] = [
                    'key' => $key,
                    'label' => $start->setTimezone($timezone)->format('H:i'),
                    'selected' => $selected,
                    'locked' => $booked ? 'booked' : ($start->lessThan($deadline) ? 'deadline' : null),
                ];
            }

            $groups[] = [
                'id' => $template->id,
                'name' => $template->name,
                'range' => substr($template->start_time, 0, 5).' - '.substr($template->end_time, 0, 5),
                'per_hour' => $perHour,
                'windows' => $windows,
            ];
        }

        return $groups;
    }

    /**
     * Clients per hour implied by the first slot, or null when it is not a supported length.
     */
    public function detectPerHour(Collection $slots): ?int
    {
        $slot = $slots->first();

        if ($slot === null) {
            return null;
        }

        $minutes = (int) round($slot->starts_at->diffInMinutes($slot->ends_at));

        if ($minutes <= 0 || 60 % $minutes !== 0) {
            return null;
        }

        $perHour = intdiv(60, $minutes);

        return in_array($perHour, self::ALLOWED_PER_HOUR, true) ? $perHour : null;
    }

    /**
     * @return Collection<int, AvailabilitySlot>
     */
    private function existingSlots(SalonMember $member, ShiftTemplate $template, string $date, string $timezone, bool $lock = false): Collection
    {
        $from = CarbonImmutable::parse($date.' '.substr($template->start_time, 0, 5), $timezone)->utc();
        $to = CarbonImmutable::parse($date.' '.substr($template->end_time, 0, 5), $timezone)->utc();

        $query = AvailabilitySlot::query()
            ->where('salon_member_id', $member->id)
            ->where('shift_template_id', $template->id)
            ->where('starts_at', '>=', $from)
            ->where('starts_at', '<', $to)
            ->orderBy('starts_at');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get();
    }

    private function assertPerHour(int $perHour): void
    {
        if (! in_array($perHour, self::ALLOWED_PER_HOUR, true)) {
            throw new InvalidArgumentException('Clients per hour must be 1, 2, 3 or 4.');
        }
    }
}
