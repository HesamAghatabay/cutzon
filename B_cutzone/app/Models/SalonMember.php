<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalonMember extends Model
{
    protected $fillable = [
        'salon_id',
        'user_id',
        'is_owner',
        'is_barber',
        'free_cancel_hours',
        'status',
        'left_at',
    ];

    protected function casts(): array
    {
        return [
            'is_owner' => 'boolean',
            'is_barber' => 'boolean',
            'left_at' => 'datetime',
        ];
    }

    public function salon(): BelongsTo
    {
        return $this->belongsTo(Salon::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
