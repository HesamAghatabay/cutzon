<?php

namespace Tests\Feature;

use App\Services\Sms\SmsSender;
use Database\Seeders\SystemWalletSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeSmsSender;
use Tests\TestCase;

class AuthEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private FakeSmsSender $sms;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sms = new FakeSmsSender();
        $this->app->instance(SmsSender::class, $this->sms);
        $this->seed(SystemWalletSeeder::class);

        config(['cutzone.otp_login_enabled' => true]);
    }

    public function test_otp_endpoints_are_disabled_by_default(): void
    {
        config(['cutzone.otp_login_enabled' => false]);

        $this->postJson('/api/auth/otp/request', ['phone' => '09120000001'])->assertNotFound();
        $this->postJson('/api/auth/otp/verify', ['phone' => '09120000001', 'code' => '123456'])->assertNotFound();
    }

    public function test_request_endpoint_sends_a_code_and_throttles_the_second_call(): void
    {
        $this->postJson('/api/auth/otp/request', ['phone' => '09120000001'])
            ->assertOk()
            ->assertJson(['message' => 'Code sent.']);

        $this->postJson('/api/auth/otp/request', ['phone' => '09120000001'])
            ->assertStatus(429);
    }

    public function test_request_endpoint_rejects_an_invalid_phone(): void
    {
        $this->postJson('/api/auth/otp/request', ['phone' => '12345'])
            ->assertStatus(422);
    }

    public function test_verify_endpoint_rejects_a_wrong_code(): void
    {
        $this->postJson('/api/auth/otp/request', ['phone' => '09120000001'])->assertOk();

        $this->postJson('/api/auth/otp/verify', ['phone' => '09120000001', 'code' => '000000'])
            ->assertStatus(422);
    }

    public function test_me_endpoint_requires_a_token(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }
}
