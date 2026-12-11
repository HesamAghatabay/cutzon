<x-filament-panels::page>
    @if ($member === null)
        <p>شما در هیچ سالنی به‌عنوان آرایشگر فعال ثبت نشده‌اید. از مدیر بخواهید شما را به‌عنوان آرایشگر اضافه کند و قالب‌های زمانی را برایتان فعال کند.</p>
    @else
        <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;">
            <div>
                @if ($members->count() > 1)
                    <select wire:model.live="memberId" style="padding:6px 10px;border-radius:8px;border:1px solid rgba(128,128,128,.4);background:transparent;">
                        @foreach ($members as $option)
                            <option value="{{ $option->id }}">{{ $option->salon->name }}</option>
                        @endforeach
                    </select>
                @else
                    <strong>{{ $member->salon->name }}</strong>
                @endif
            </div>

            <div style="display:flex;gap:8px;align-items:center;">
                <x-filament::button color="gray" wire:click="previousWeek">هفته‌ی قبل</x-filament::button>
                <strong>{{ $weekLabel }}</strong>
                <x-filament::button color="gray" wire:click="nextWeek">هفته‌ی بعد</x-filament::button>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:8px;margin-top:12px;">
            @foreach ($days as $item)
                <button
                    type="button"
                    wire:click="selectDay('{{ $item['date'] }}')"
                    style="padding:8px 4px;border-radius:10px;border:{{ $item['active'] ? '2px solid #d97706' : '1px solid rgba(128,128,128,.4)' }};background:{{ $item['active'] ? 'rgba(217,119,6,.12)' : 'transparent' }};text-align:center;cursor:pointer;"
                >
                    <div style="font-weight:600;">{{ $item['weekday'] }}</div>
                    <div style="font-size:13px;">{{ $item['label'] }}</div>
                    <div style="font-size:12px;opacity:.7;">{{ $item['count'] ? \App\Support\Jalali::digits($item['count']).' نوبت' : 'بدون تایم' }}</div>
                </button>
            @endforeach
        </div>

        @forelse ($grid as $group)
            <section style="margin-top:16px;padding:12px;border:1px solid rgba(128,128,128,.3);border-radius:12px;">
                <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between;margin-bottom:10px;">
                    <div>
                        <strong>{{ $group['name'] }}</strong>
                        <span style="opacity:.7;margin-right:8px;" dir="ltr">{{ \App\Support\Jalali::digits($group['range']) }}</span>
                    </div>
                    <label style="display:flex;gap:6px;align-items:center;font-size:14px;">
                        تعداد نوبت در ساعت:
                        <select wire:model.live="perHour.{{ $group['id'] }}" style="padding:4px 8px;border-radius:8px;border:1px solid rgba(128,128,128,.4);background:transparent;">
                            @foreach ([1, 2, 3, 4] as $number)
                                <option value="{{ $number }}">{{ \App\Support\Jalali::digits($number) }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>

                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(76px,1fr));gap:8px;">
                    @foreach ($group['windows'] as $window)
                        @php($on = $selected[$group['id']][$window['key']] ?? false)
                        <button
                            type="button"
                            wire:click="toggle({{ $group['id'] }}, '{{ $window['key'] }}')"
                            @if ($window['locked']) disabled @endif
                            style="padding:8px 0;border-radius:8px;font-size:14px;cursor:{{ $window['locked'] ? 'not-allowed' : 'pointer' }};border:1px solid {{ $on ? '#16a34a' : 'rgba(128,128,128,.4)' }};background:{{ $on ? '#16a34a' : 'transparent' }};color:{{ $on ? '#ffffff' : 'inherit' }};opacity:{{ $window['locked'] && ! $on ? '.45' : '1' }};"
                        >
                            @if ($window['locked']) 🔒 @endif
                            <span dir="ltr">{{ \App\Support\Jalali::digits($window['label']) }}</span>
                        </button>
                    @endforeach
                </div>
            </section>
        @empty
            <p style="margin-top:16px;">هنوز هیچ قالب زمانی فعالی برای شما تعریف نشده است. از مدیر بخواهید قالب‌های زمانی را به شما اختصاص دهد.</p>
        @endforelse

        @if (count($grid) > 0)
            <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:16px;">
                <x-filament::button color="gray" wire:click="selectAllDay">انتخاب همه‌ی تایم‌های روز</x-filament::button>
                <x-filament::button color="gray" wire:click="clearDay">پاک‌کردن روز</x-filament::button>
                <x-filament::button
                    color="gray"
                    wire:click="copyPreviousWeek"
                    wire:confirm="تایم‌های این هفته مطابق هفته‌ی قبل تنظیم می‌شود. ادامه می‌دهید؟"
                >کپی از هفته‌ی قبل</x-filament::button>
                <x-filament::button wire:click="save">ذخیره‌ی روز</x-filament::button>
            </div>

            <p style="margin-top:8px;font-size:13px;opacity:.7;">
                🔒 یعنی نوبت رزرو شده یا کمتر از {{ \App\Support\Jalali::digits($deadlineHours) }} ساعت به شروعش مانده و دیگر قابل تغییر نیست.
                تیک‌نخورده یعنی در سالن نیستید. بعد از تیک‌زدن حتماً «ذخیره‌ی روز» را بزنید.
            </p>
        @endif
    @endif
</x-filament-panels::page>
