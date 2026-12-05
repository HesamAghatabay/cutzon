<?php

namespace App\Models;

use LogicException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletTransaction extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_TOPUP = 'topup';
    public const TYPE_COMMISSION = 'commission';
    public const TYPE_PENALTY_CHARGE = 'penalty_charge';
    public const TYPE_PENALTY_PAYOUT = 'penalty_payout';
    public const TYPE_REFUND = 'refund';
    public const TYPE_WITHDRAWAL = 'withdrawal';
    public const TYPE_ADJUSTMENT = 'adjustment';

    public const BUCKET_TOPUP = 'topup';
    public const BUCKET_EARNINGS = 'earnings';

    protected $fillable = [
        'wallet_id',
        'group_id',
        'type',
        'bucket',
        'amount',
        'booking_id',
        'payment_id',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Wallet transactions are immutable.');
        });

        static::deleting(function () {
            throw new LogicException('Wallet transactions cannot be deleted.');
        });
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
