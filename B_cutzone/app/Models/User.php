<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasName, OAuthenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_BLOCKED = 'blocked';
    public const STATUS_SYSTEM = 'system';

    /**
     * All roles and permissions use the "web" guard (also used by the Filament panels).
     */
    protected $guard_name = 'web';

    protected $fillable = [
        'phone',
        'name',
        'password',
        'status',
        'phone_verified_at',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Panel "admin": phones listed in ADMIN_PHONES. Panel "salon": active members of a salon.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if ($this->status !== self::STATUS_ACTIVE) {
            return false;
        }

        return match ($panel->getId()) {
            'admin' => in_array($this->phone, config('cutzone.admin_phones', []), true),
            'salon' => $this->salonMembers()->where('status', 'active')->whereNull('left_at')->exists(),
            default => false,
        };
    }

    public function getFilamentName(): string
    {
        return $this->name ?: $this->phone;
    }

    public function salonMembers(): HasMany
    {
        return $this->hasMany(SalonMember::class);
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class);
    }
    protected static function booted(): void
    {
        static::created(function (User $user) {
            Wallet::firstOrCreate(['user_id' => $user->id], ['currency' => Wallet::DEFAULT_CURRENCY]);
        });
    }
}
