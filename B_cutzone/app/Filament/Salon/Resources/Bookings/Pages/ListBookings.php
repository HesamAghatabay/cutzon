<?php

namespace App\Filament\Salon\Resources\Bookings\Pages;

use App\Exceptions\InsufficientFundsException;
use App\Exceptions\SlotNotAvailableException;
use App\Filament\Salon\Resources\Bookings\BookingResource;
use App\Models\AvailabilitySlot;
use App\Models\User;
use App\Services\BookingService;
use App\Support\PhoneNumber;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use InvalidArgumentException;

class ListBookings extends ListRecords
{
    protected static string $resource = BookingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('manualBooking')
                ->label('رزرو دستی')
                ->icon(Heroicon::OutlinedPlus)
                ->modalHeading('رزرو دستی (مشتری حضوری یا تلفنی)')
                ->modalDescription('کمیسیون این رزرو از کیف پول شما کم می‌شود.')
                ->schema([
                    Select::make('slot_id')
                        ->label('تایم')
                        ->options(fn (): array => BookingResource::slotOptions())
                        ->searchable()
                        ->required(),
                    Select::make('customer_user_id')
                        ->label('مشتری ثبت‌نام‌شده (اختیاری)')
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => User::query()
                            ->where('status', User::STATUS_ACTIVE)
                            ->where(fn ($query) => $query->where('phone', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                            ->limit(20)
                            ->get()
                            ->mapWithKeys(fn (User $user): array => [$user->id => trim(($user->name ?: '').' '.$user->phone)])
                            ->all())
                        ->getOptionLabelUsing(fn ($value): ?string => ($user = User::find($value)) ? trim(($user->name ?: '').' '.$user->phone) : null),
                    TextInput::make('guest_name')
                        ->label('نام مهمان (اگر ثبت‌نام نکرده)')
                        ->maxLength(100),
                    TextInput::make('guest_phone')
                        ->label('شماره‌ی مهمان (اختیاری)')
                        ->maxLength(20),
                ])
                ->action(function (array $data): void {
                    $slot = AvailabilitySlot::query()->with('salonMember')->find($data['slot_id']);

                    if ($slot === null || ! in_array($slot->salon_member_id, BookingResource::bookableMemberIds(), true)) {
                        Notification::make()->title('این تایم برای شما قابل رزرو نیست.')->danger()->send();

                        return;
                    }

                    $customer = filled($data['customer_user_id'] ?? null) ? User::find($data['customer_user_id']) : null;
                    $guestName = filled($data['guest_name'] ?? null) ? trim($data['guest_name']) : null;
                    $guestPhone = filled($data['guest_phone'] ?? null)
                        ? (PhoneNumber::normalize((string) $data['guest_phone']) ?? trim($data['guest_phone']))
                        : null;

                    try {
                        app(BookingService::class)->createManualBooking(auth()->user(), $slot, $customer, $guestName, $guestPhone);
                    } catch (InvalidArgumentException) {
                        Notification::make()->title('مشتری یا نام و شماره‌ی مهمان را وارد کنید.')->danger()->send();

                        return;
                    } catch (InsufficientFundsException) {
                        Notification::make()->title('موجودی کیف پول شما برای پرداخت کمیسیون کافی نیست.')->danger()->send();

                        return;
                    } catch (SlotNotAvailableException) {
                        Notification::make()->title('این تایم همین الان رزرو شد.')->danger()->send();

                        return;
                    }

                    Notification::make()->title('رزرو ثبت شد.')->success()->send();
                }),
        ];
    }
}
