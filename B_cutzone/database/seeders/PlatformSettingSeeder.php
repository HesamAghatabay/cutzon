<?php

namespace Database\Seeders;

use App\Models\PlatformSetting;
use Illuminate\Database\Seeder;

class PlatformSettingSeeder extends Seeder
{
    /**
     * Placeholder values (0). Set the real amounts later in the admin panel.
     * firstOrCreate never overwrites a value that was already changed.
     */
    public function run(): void
    {
        $settings = [
            ['key' => 'booking_commission_amount', 'value' => '0', 'type' => 'int'],
            ['key' => 'min_wallet_balance', 'value' => '0', 'type' => 'int'],
            ['key' => 'no_show_penalty_amount', 'value' => '0', 'type' => 'int'],
        ];

        foreach ($settings as $setting) {
            PlatformSetting::firstOrCreate(['key' => $setting['key']], $setting);
        }
    }
}
