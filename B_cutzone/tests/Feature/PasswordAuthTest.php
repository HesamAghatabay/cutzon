<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\AuthController;
use App\Models\User;
use App\Services\OtpService;
use Database\Seeders\SystemWalletSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PasswordAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SystemWalletSeeder::class);

        // Token issuing needs Passport's personal access client, which is checked manually.
        $this->app->bind(AuthController::class, fn ($app) => new class($app->make(OtpService::class)) extends AuthController {
            protected function issueToken(User $user): string
            {
                return 'test-token';
            }
        });
    }

    public function test_register_creates_a_user_with_a_wallet(): void
    {
        $this->postJson('/api/auth/register', [
            'phone' => '۰۹۱۲۰۰۰۰۰۰۱',
            'password' => 'secret-pass-1',
            'name' => 'Ali',
        ])
            ->assertCreated()
            ->assertJsonPath('token', 'test-token')
            ->assertJsonPath('user.phone', '09120000001');

        $user = User::where('phone', '09120000001')->first();

        $this->assertNotNull($user);
        $this->assertNotSame('secret-pass-1', $user->password);
        $this->assertNotNull($user->wallet);
    }

    public function test_register_rejects_a_duplicate_phone(): void
    {
        User::factory()->create(['phone' => '09120000001']);

        $this->postJson('/api/auth/register', ['phone' => '09120000001', 'password' => 'secret-pass-1'])
            ->assertStatus(422);
    }

    public function test_register_rejects_a_short_password(): void
    {
        $this->postJson('/api/auth/register', ['phone' => '09120000001', 'password' => 'short'])
            ->assertStatus(422);
    }

    public function test_login_with_the_correct_password(): void
    {
        User::factory()->create(['phone' => '09120000001', 'password' => 'secret-pass-1']);

        $this->postJson('/api/auth/login', ['phone' => '09120000001', 'password' => 'secret-pass-1'])
            ->assertOk()
            ->assertJsonPath('token', 'test-token');
    }

    public function test_login_with_a_wrong_password_is_rejected(): void
    {
        User::factory()->create(['phone' => '09120000001', 'password' => 'secret-pass-1']);

        $this->postJson('/api/auth/login', ['phone' => '09120000001', 'password' => 'wrong-pass-1'])
            ->assertUnauthorized();
    }

    public function test_login_for_an_unknown_phone_is_rejected(): void
    {
        $this->postJson('/api/auth/login', ['phone' => '09129999999', 'password' => 'secret-pass-1'])
            ->assertUnauthorized();
    }

    public function test_a_blocked_user_cannot_log_in(): void
    {
        User::factory()->create([
            'phone' => '09120000001',
            'password' => 'secret-pass-1',
            'status' => User::STATUS_BLOCKED,
        ]);

        $this->postJson('/api/auth/login', ['phone' => '09120000001', 'password' => 'secret-pass-1'])
            ->assertUnauthorized();
    }

    public function test_five_failures_lock_the_login_even_for_the_correct_password(): void
    {
        User::factory()->create(['phone' => '09120000001', 'password' => 'secret-pass-1']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', ['phone' => '09120000001', 'password' => 'wrong-pass-1'])
                ->assertUnauthorized();
        }

        $this->postJson('/api/auth/login', ['phone' => '09120000001', 'password' => 'secret-pass-1'])
            ->assertStatus(429);
    }
}
