<?php

namespace App\Filament\Salon\Resources\Bookings\Tables;

use App\Filament\Salon\Resources\Bookings\BookingResource;
use App\Models\Booking;
use App\Models\PlatformSetting;
use App\Services\BookingService;
use App\Support\Jalali;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

class BookingsTable
{
    /**
     * @return array<string, string>
     */
    public static function statuses(): array
    {
        return [
            Booking::STATUS_PENDING => 'در انتظار',
            Booking::STATUS_CONFIRMED => 'تأییدشده',
            Booking::STATUS_COMPLETED => 'انجام‌شده',
            Booking::STATUS_NO_SHOW => 'عدم حضور',
            Booking::STATUS_CANCELLED_BY_CUSTOMER => 'لغو توسط مشتری',
            Booking::STATUS_CANCELLED_BY_BARBER => 'لغو توسط آرایشگر',
        ];
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['salon', 'salonMember.user', 'customer']))
            ->columns([
                TextColumn::make('when')
                    ->label('زمان')
                    ->state(function (Booking $record): string {
                        $local = $record->starts_at->copy()->setTimezone($record->salon->timezone);
                        $date = $local->format('Y-m-d');

                        return Jalali::weekday($date).' '.Jalali::dayMonth($date).' - '.Jalali::digits($local->format('H:i'));
                    })
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('starts_at', $direction)),
                TextColumn::make('customer_info')
                    ->label('مشتری')
                    ->state(function (Booking $record): string {
                        if ($record->customer !== null) {
                            return trim(($record->customer->name ?: '').' '.$record->customer->phone);
                        }

                        return trim(($record->guest_name ?: '').' '.($record->guest_phone ?: '')) ?: '-';
                    }),
                TextColumn::make('barber')
                    ->label('آرایشگر')
                    ->state(fn (Booking $record): string => $record->salonMember->user?->name ?: (string) $record->salonMember->user?->phone),
                TextColumn::make('salon.name')
                    ->label('سالن'),
                TextColumn::make('status')
                    ->label('وضعیت')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::statuses()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        Booking::STATUS_CONFIRMED => 'info',
                        Booking::STATUS_COMPLETED => 'success',
                        Booking::STATUS_NO_SHOW => 'danger',
                        Booking::STATUS_PENDING => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('source')
                    ->label('نوع')
                    ->formatStateUsing(fn (string $state): string => $state === Booking::SOURCE_MANUAL ? 'دستی' : 'آنلاین')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('commission_amount')
                    ->label('کمیسیون (تومان)')
                    ->formatStateUsing(fn ($state): string => Jalali::digits(number_format((int) $state)))
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('starts_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label('وضعیت')
                    ->options(self::statuses()),
                Filter::make('upcoming')
                    ->label('فقط نوبت‌های آینده')
                    ->query(fn (Builder $query) => $query->where('starts_at', '>=', now())),
            ])
            ->recordActions([
                Action::make('complete')
                    ->label('انجام شد')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (Booking $record): bool => $record->status === Booking::STATUS_CONFIRMED && $record->starts_at->isPast())
                    ->action(fn (Booking $record) => self::run($record, fn () => app(BookingService::class)->markCompleted($record), 'نوبت «انجام‌شده» ثبت شد.')),
                Action::make('noShow')
                    ->label('عدم حضور')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('جریمه‌ی بلوکه‌شده‌ی مشتری به کیف پول شما منتقل می‌شود.')
                    ->visible(function (Booking $record): bool {
                        $window = (int) PlatformSetting::get('no_show_window_hours', BookingService::DEFAULT_NO_SHOW_WINDOW_HOURS);

                        return $record->status === Booking::STATUS_CONFIRMED
                            && $record->starts_at->isPast()
                            && now()->lessThanOrEqualTo($record->ends_at->copy()->addHours($window));
                    })
                    ->action(fn (Booking $record) => self::run($record, fn () => app(BookingService::class)->markNoShow($record), 'عدم حضور ثبت شد و جریمه به کیف پول شما رفت.')),
                Action::make('cancel')
                    ->label('لغو نوبت')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalDescription('مبلغ کمیسیون و بلوکه‌ی مشتری کامل برمی‌گردد.')
                    ->visible(fn (Booking $record): bool => $record->status === Booking::STATUS_CONFIRMED && $record->starts_at->isFuture())
                    ->action(fn (Booking $record) => self::run($record, fn () => app(BookingService::class)->cancel($record, BookingService::CANCELLED_BY_BARBER), 'نوبت لغو شد.')),
            ]);
    }

    private static function run(Booking $record, callable $operation, string $successMessage): void
    {
        if (! BookingResource::userCanManage($record)) {
            Notification::make()->title('شما اجازه‌ی این کار را ندارید.')->danger()->send();

            return;
        }

        try {
            $operation();
        } catch (LogicException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        Notification::make()->title($successMessage)->success()->send();
    }
}
