<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Console\Command;

class MakeAdmin extends Command
{
    protected $signature = 'cutzone:make-admin {phone}';

    protected $description = 'Create (or check) a user that can sign in to the admin panel.';

    public function handle(): int
    {
        $phone = PhoneNumber::normalize((string) $this->argument('phone'));

        if ($phone === null) {
            $this->error('Invalid phone number.');

            return self::FAILURE;
        }

        $user = User::firstOrCreate(
            ['phone' => $phone],
            ['status' => User::STATUS_ACTIVE, 'phone_verified_at' => now()],
        );

        if ($user->status !== User::STATUS_ACTIVE) {
            $this->error('This user is not active.');

            return self::FAILURE;
        }

        if (! in_array($phone, config('cutzone.admin_phones', []), true)) {
            $this->warn('Now add '.$phone.' to ADMIN_PHONES in .env, then run: php artisan config:clear');

            return self::SUCCESS;
        }

        $this->info('Ready: '.$phone.' can sign in to the admin panel.');

        return self::SUCCESS;
    }
}
