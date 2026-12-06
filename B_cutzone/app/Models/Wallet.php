<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Wallet extends Model
{
    /**
     * Money unit used everywhere: IRT (Toman). Convert to Rial only at the payment gateway.
     */
    public const DEFAULT_CURRENCY = 'IRT';

    protected $fillable = [
        'user_id',
        'currency',
        'status',
    ];

    protected static function booted(): void
    {
        static::creating(function (Wallet $wallet) {
            $wallet->currency ??= self::DEFAULT_CURRENCY;
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    public function holds(): HasMany
    {
        return $this->hasMany(WalletHold::class);
    }

    /**
     * Total of all ledger rows.
     */
    public function balance(): int
    {
        return (int) $this->transactions()->sum('amount');
    }

    /**
     * Sum of active holds.
     */
    public function heldAmount(): int
    {
        return (int) $this->holds()->where('status', WalletHold::STATUS_ACTIVE)->sum('amount');
    }

    /**
     * Balance that can be spent: ledger total minus active holds.
     */
    public function availableBalance(): int
    {
        return $this->balance() - $this->heldAmount();
    }
}
