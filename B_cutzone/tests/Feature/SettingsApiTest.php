<?php

namespace Tests\Feature;

use App\Models\PlatformSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_settings_show_the_amounts_and_the_required_balance(): void
    {
        foreach ([
            'booking_commission_amount' => 20000,
            'no_show_penalty_amount' => 250000,
            'min_wallet_balance' => 300000,
        ] as $key => $value) {
            PlatformSetting::updateOrCreate(['key' => $key], ['value' => (string) $value, 'type' => 'int']);
        }

        $this->getJson('/api/settings')
            ->assertOk()
            ->assertJsonPath('data.currency', 'IRT')
            ->assertJsonPath('data.commission', 20000)
            ->assertJsonPath('data.no_show_penalty', 250000)
            ->assertJsonPath('data.required_balance', 300000);
    }

    public function test_required_balance_is_at_least_commission_plus_penalty(): void
    {
        foreach ([
            'booking_commission_amount' => 20000,
            'no_show_penalty_amount' => 250000,
            'min_wallet_balance' => 100000,
        ] as $key => $value) {
            PlatformSetting::updateOrCreate(['key' => $key], ['value' => (string) $value, 'type' => 'int']);
        }

        $this->getJson('/api/settings')->assertJsonPath('data.required_balance', 270000);
    }
}
