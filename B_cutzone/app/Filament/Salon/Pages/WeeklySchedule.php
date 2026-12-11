<?php

namespace App\Filament\Salon\Pages;

use App\Models\AvailabilitySlot;
use App\Models\SalonMember;
use App\Models\ShiftTemplate;
use App\Services\ScheduleService;
use App\Support\Jalali;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/**
 * The barber's weekly schedule: pick a day, tick the slots he will be in the salon, save.
 */
class WeeklySchedule extends Page
{
    protected string $view = 'filament.salon.pages.weekly-schedule';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    public ?int $memberId = null;

    public string $weekStart = '';

    public string $day = '';

    /** @var array<int|string, int|string> template id => clients per hour */
    public array $perHour = [];

    /** @var array<int|string, array<string, bool>> template id => slot start => selected */
    public array $selected = [];

    public function getTitle(): string
    {
        return 'برنامه‌ی هفتگی';
    }

    public static function getNavigationLabel(): string
    {
        return 'برنامه‌ی هفتگی';
    }

    public function mount(): void
    {
        $member = $this->members()->first();

        $this->memberId = $member?->id;

        if ($member !== null) {
            $this->resetToToday($member);
        }
    }

    public function updatedMemberId(): void
    {
        $member = $this->currentMember();

        if ($member !== null) {
            $this->resetToToday($member);
        }
    }

    public function selectDay(string $date): void
    {
        $member = $this->currentMember();

        if ($member === null || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return;
        }

        if ($this->schedule()->weekStart($date, $member->salon->timezone) !== $this->weekStart) {
            return;
        }

        $this->day = $date;
        $this->perHour = [];
        $this->loadDay();
    }

    public function previousWeek(): void
    {
        $this->moveWeek(-7);
    }

    public function nextWeek(): void
    {
        $this->moveWeek(7);
    }

    public function updatedPerHour($value, $key): void
    {
        // A different density means different windows: start that template with nothing selected.
        $this->selected[(int) $key] = [];
    }

    public function toggle(int $templateId, string $key): void
    {
        if ($this->isLocked($templateId, $key)) {
            return;
        }

        $this->selected[$templateId][$key] = ! ($this->selected[$templateId][$key] ?? false);
    }

    public function selectAllDay(): void
    {
        foreach ($this->grid() as $group) {
            foreach ($group['windows'] as $window) {
                if ($window['locked'] === null) {
                    $this->selected[$group['id']][$window['key']] = true;
                }
            }
        }
    }

    public function clearDay(): void
    {
        foreach ($this->grid() as $group) {
            foreach ($group['windows'] as $window) {
                if ($window['locked'] === null) {
                    $this->selected[$group['id']][$window['key']] = false;
                }
            }
        }
    }

    public function save(): void
    {
        $member = $this->currentMember();

        if ($member === null) {
            return;
        }

        $created = 0;
        $removed = 0;

        foreach ($this->grid() as $group) {
            $template = ShiftTemplate::find($group['id']);
            $keys = collect($this->selected[$group['id']] ?? [])->filter()->keys()->all();

            $result = $this->schedule()->applyTemplateDay($member, $template, $this->day, $group['per_hour'], $keys);

            $created += $result['created'];
            $removed += $result['removed'];
        }

        $this->loadDay();

        Notification::make()
            ->title('برنامه‌ی این روز ذخیره شد.')
            ->body('اضافه‌شده: '.Jalali::digits($created).' | حذف‌شده: '.Jalali::digits($removed))
            ->success()
            ->send();
    }

    public function copyPreviousWeek(): void
    {
        $member = $this->currentMember();

        if ($member === null) {
            return;
        }

        $result = $this->schedule()->copyPreviousWeek($member, $this->weekStart);

        $this->perHour = [];
        $this->loadDay();

        Notification::make()
            ->title('برنامه‌ی هفته‌ی قبل کپی شد.')
            ->body('اضافه‌شده: '.Jalali::digits($result['created']).' | حذف‌شده: '.Jalali::digits($result['removed']))
            ->success()
            ->send();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $members = $this->members();
        $member = $members->firstWhere('id', $this->memberId);

        if ($member === null) {
            return ['members' => $members, 'member' => null, 'days' => [], 'grid' => [], 'weekLabel' => '', 'deadlineHours' => 0];
        }

        $timezone = $member->salon->timezone;
        $days = [];

        for ($i = 0; $i < 7; $i++) {
            $local = CarbonImmutable::parse($this->weekStart, $timezone)->addDays($i);
            $date = $local->format('Y-m-d');

            $days[] = [
                'date' => $date,
                'weekday' => Jalali::weekday($date),
                'label' => Jalali::dayMonth($date),
                'active' => $date === $this->day,
                'count' => AvailabilitySlot::query()
                    ->where('salon_member_id', $member->id)
                    ->where('status', AvailabilitySlot::STATUS_OPEN)
                    ->whereBetween('starts_at', [$local->startOfDay()->utc(), $local->endOfDay()->utc()])
                    ->count(),
            ];
        }

        return [
            'members' => $members,
            'member' => $member,
            'days' => $days,
            'grid' => $this->grid(),
            'weekLabel' => Jalali::dayMonth($days[0]['date']).' تا '.Jalali::dayMonth($days[6]['date']),
            'deadlineHours' => $this->schedule()->deadlineHours(),
        ];
    }

    private function resetToToday(SalonMember $member): void
    {
        $timezone = $member->salon->timezone;

        $this->day = CarbonImmutable::now($timezone)->format('Y-m-d');
        $this->weekStart = $this->schedule()->weekStart($this->day, $timezone);
        $this->perHour = [];
        $this->loadDay();
    }

    private function moveWeek(int $days): void
    {
        $member = $this->currentMember();

        if ($member === null) {
            return;
        }

        $timezone = $member->salon->timezone;

        $this->weekStart = CarbonImmutable::parse($this->weekStart, $timezone)->addDays($days)->format('Y-m-d');
        $this->day = $this->weekStart;
        $this->perHour = [];
        $this->loadDay();
    }

    private function loadDay(): void
    {
        $this->selected = [];

        $member = $this->currentMember();

        if ($member === null) {
            return;
        }

        foreach ($this->schedule()->dayGrid($member, $this->day) as $group) {
            $this->perHour[$group['id']] = $group['per_hour'];

            foreach ($group['windows'] as $window) {
                $this->selected[$group['id']][$window['key']] = $window['selected'];
            }
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function grid(): array
    {
        $member = $this->currentMember();

        if ($member === null) {
            return [];
        }

        $densities = [];

        foreach ($this->perHour as $templateId => $value) {
            $densities[(int) $templateId] = (int) $value;
        }

        return $this->schedule()->dayGrid($member, $this->day, $densities);
    }

    private function isLocked(int $templateId, string $key): bool
    {
        foreach ($this->grid() as $group) {
            if ($group['id'] !== $templateId) {
                continue;
            }

            foreach ($group['windows'] as $window) {
                if ($window['key'] === $key) {
                    return $window['locked'] !== null;
                }
            }
        }

        return true;
    }

    private function schedule(): ScheduleService
    {
        return app(ScheduleService::class);
    }

    /**
     * @return Collection<int, SalonMember>
     */
    private function members(): Collection
    {
        return SalonMember::query()
            ->with('salon')
            ->where('user_id', auth()->id())
            ->where('is_barber', true)
            ->where('status', 'active')
            ->whereNull('left_at')
            ->get();
    }

    private function currentMember(): ?SalonMember
    {
        return $this->members()->firstWhere('id', $this->memberId);
    }
}
