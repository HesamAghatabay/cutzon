<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Booking extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_NO_SHOW = 'no_show';
    public const STATUS_CANCELLED_BY_CUSTOMER = 'cancelled_by_customer';
    public const STATUS_CANCELLED_BY_BARBER = 'cancelled_by_barber';

    /**
     * Statuses that occupy a slot. Must match the generated column in the bookings migration.
     */
    public const ACTIVE_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_CONFIRMED,
        self::STATUS_COMPLETED,
        self::STATUS_NO_SHOW,
    ];

    public const SOURCE_ONLINE = 'online';
    public const SOURCE_MANUAL = 'manual';

    protected $fillable = [
        'salon_id',
        'salon_member_id',
        'availability_slot_id',
        'customer_user_id',
        'created_by_user_id',
        'guest_name',
        'guest_phone',
        'starts_at',
        'ends_at',
        'status',
        'source',
        'commission_amount',
        'penalty_amount',
        'free_cancel_until',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'free_cancel_until' => 'datetime',
            'commission_amount' => 'integer',
            'penalty_amount' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected static function booted(): void
    {
        static::creating(function (Booking $booking) {
            $booking->public_id ??= (string) Str::ulid();
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', self::ACTIVE_STATUSES);
    }

    public function salon(): BelongsTo
    {
        return $this->belongsTo(Salon::class);
    }

    public function salonMember(): BelongsTo
    {
        return $this->belongsTo(SalonMember::class);
    }

    public function availabilitySlot(): BelongsTo
    {
        return $this->belongsTo(AvailabilitySlot::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_user_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
