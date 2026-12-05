<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Seeder;

class SystemWalletSeeder extends Seeder
{
    /**
     * The platform wallet (commissions) belongs to a system user.
     * The phone is not a real number, so nobody can receive an OTP for it.
     * Login code must reject every user whose status is not "active".
     */
    public function run(): void
    {
        $user = User::firstOrCreate(
            ['phone' => 'system-platform'],
            ['name' => 'CUTZONE Platform', 'status' => 'system'],
        );

        Wallet::firstOrCreate(
            ['user_id' => $user->id],
            ['currency' => Wallet::DEFAULT_CURRENCY],
        );
    }
}
