<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Wallet;
use App\Services\WalletService;
use Illuminate\Database\Seeder;

class SystemWalletSeeder extends Seeder
{
    /**
     * Two system wallets, each owned by a system user:
     * - platform: receives commissions
     * - gateway clearing: counterpart of top-ups, so the whole ledger always sums to zero
     * The phones are not real numbers, so nobody can receive an OTP for them.
     * Login code must reject every user whose status is not "active".
     */
    public function run(): void
    {
        $system = [
            WalletService::PLATFORM_PHONE => 'CUTZONE Platform',
            WalletService::CLEARING_PHONE => 'CUTZONE Gateway Clearing',
        ];

        foreach ($system as $phone => $name) {
            $user = User::firstOrCreate(
                ['phone' => $phone],
                ['name' => $name, 'status' => 'system'],
            );

            Wallet::firstOrCreate(
                ['user_id' => $user->id],
                ['currency' => Wallet::DEFAULT_CURRENCY],
            );
        }
    }
}
