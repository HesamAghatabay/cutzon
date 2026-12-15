<?php

namespace App\Filament\Salon\Resources\Bookings;

use App\Filament\Salon\Resources\Bookings\Pages\ListBookings;
use App\Filament\Salon\Resources\Bookings\Tables\BookingsTable;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\SalonMember;
use App\Support\Jalali;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Bookings the signed-in user may see: his own bookings as a barber, and every booking of salons he owns.
 */
class BookingResource extends Resource
{
    protected static ?string $model = Booking::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $modelLabel = 'رزرو';

    protected static ?string $pluralModelLabel = 'رزروها';

    protected static ?string $navigationLabel = 'رزروها';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where(function (Builder $query) {
            $query->whereIn('salon_id', self::ownedSalonIds())
                ->orWhereIn('salon_member_id', self::barberMemberIds());
        });
    }

    public static function canViewAny(): bool
    {
        return self::ownedSalonIds() !== [] || self::barberMemberIds() !== [];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return BookingsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBookings::route('/'),
        ];
    }

    /**
     * @return array<int, int>
     */
    public static function ownedSalonIds(): array
    {
        return self::memberships()->where('is_owner', true)->pluck('salon_id')->unique()->values()->all();
    }

    /**
     * Barber memberships of the user.
     *
     * @return array<int, int>
     */
    public static function barberMemberIds(): array
    {
        return self::memberships()->where('is_barber', true)->pluck('id')->values()->all();
    }

    /**
     * Barbers the user may book for: himself, and every barber of the salons he owns.
     *
     * @return array<int, int>
     */
    public static function bookableMemberIds(): array
    {
        $owned = self::ownedSalonIds();

        $ofOwnedSalons = $owned === []
            ? []
            : SalonMember::query()
                ->whereIn('salon_id', $owned)
                ->where('is_barber', true)
                ->where('status', 'active')
                ->whereNull('left_at')
                ->pluck('id')
                ->all();

        return array_values(array_unique([...self::barberMemberIds(), ...$ofOwnedSalons]));
    }

    public static function userCanManage(Booking $booking): bool
    {
        return in_array($booking->salon_id, self::ownedSalonIds(), true)
            || in_array($booking->salon_member_id, self::barberMemberIds(), true);
    }

    /**
     * Open, future and unbooked slots the user may book manually.
     *
     * @return array<int, string>
     */
    public static function slotOptions(): array
    {
        return AvailabilitySlot::query()
            ->with('salonMember.user', 'salonMember.salon')
            ->whereIn('salon_member_id', self::bookableMemberIds())
            ->where('status', AvailabilitySlot::STATUS_OPEN)
            ->where('starts_at', '>', now())
            ->whereDoesntHave('bookings', fn ($bookings) => $bookings->active())
            ->orderBy('starts_at')
            ->limit(300)
            ->get()
            ->mapWithKeys(function (AvailabilitySlot $slot): array {
                $local = $slot->starts_at->copy()->setTimezone($slot->salonMember->salon->timezone);
                $date = $local->format('Y-m-d');
                $barber = $slot->salonMember->user?->name ?: $slot->salonMember->user?->phone;

                return [
                    $slot->id => Jalali::weekday($date).' '.Jalali::dayMonth($date).' - '.Jalali::digits($local->format('H:i')).' | '.$barber,
                ];
            })
            ->all();
    }

    /**
     * @return \Illuminate\Support\Collection<int, SalonMember>
     */
    private static function memberships()
    {
        return SalonMember::query()
            ->where('user_id', auth()->id())
            ->where('status', 'active')
            ->whereNull('left_at')
            ->get();
    }
}
