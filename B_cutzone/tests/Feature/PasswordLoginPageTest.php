<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\PasswordLogin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PasswordLoginPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['cutzone.admin_phones' => ['09120000001']]);
    }

    public function test_an_admin_signs_in_with_phone_and_password(): void
    {
        $user = User::factory()->create(['phone' => '09120000001', 'password' => 'secret-pass-1']);

        Livewire::test(PasswordLogin::class)
            ->set('data.phone', '۰۹۱۲۰۰۰۰۰۰۱')
            ->set('data.password', 'secret-pass-1')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_wrong_password_is_rejected(): void
    {
        User::factory()->create(['phone' => '09120000001', 'password' => 'secret-pass-1']);

        Livewire::test(PasswordLogin::class)
            ->set('data.phone', '09120000001')
            ->set('data.password', 'wrong-pass-1')
            ->call('authenticate')
            ->assertHasErrors(['data.phone']);

        $this->assertGuest();
    }

    public function test_a_customer_who_is_not_an_admin_is_rejected(): void
    {
        User::factory()->create(['phone' => '09125555555', 'password' => 'secret-pass-1']);

        Livewire::test(PasswordLogin::class)
            ->set('data.phone', '09125555555')
            ->set('data.password', 'secret-pass-1')
            ->call('authenticate')
            ->assertHasErrors(['data.phone']);

        $this->assertGuest();
    }
}
