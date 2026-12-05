<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class City extends Model
{
    protected $fillable = [
        'name',
        'slug',
    ];

    public function salons(): HasMany
    {
        return $this->hasMany(Salon::class);
    }
}
