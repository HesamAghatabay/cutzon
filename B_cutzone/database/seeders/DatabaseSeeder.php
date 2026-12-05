<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\ShiftTemplate;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Sample development data only. Real shift templates are created in the admin panel.
     */
    public function run(): void
    {
        City::firstOrCreate(['slug' => 'tehran'], ['name' => 'تهران']);

        $templates = [
            ['name' => 'صبح', 'start_time' => '09:00:00', 'end_time' => '12:00:00'],
            ['name' => 'عصر', 'start_time' => '16:00:00', 'end_time' => '19:00:00'],
            ['name' => 'شب', 'start_time' => '20:00:00', 'end_time' => '22:00:00'],
        ];

        foreach ($templates as $template) {
            ShiftTemplate::firstOrCreate(['name' => $template['name']], $template);
        }

        User::firstOrCreate(
            ['phone' => '09120000000'],
            ['name' => 'Test User', 'status' => 'active', 'phone_verified_at' => now()],
        );

        $this->call([
            PlatformSettingSeeder::class,
            SystemWalletSeeder::class,
        ]);
    }
}
