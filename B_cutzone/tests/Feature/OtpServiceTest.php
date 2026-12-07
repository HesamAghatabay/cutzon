<?php

namespace Tests\Feature;

use App\Exceptions\OtpException;
use App\Models\User;
use App\Services\OtpService;
use App\Services\Sms\SmsSender;
use Database\Seeders\SystemWalletSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeSmsSender;
use Tests\TestCase;

class OtpServiceTest extends TestCase
{
    use RefreshDatabase;

    private FakeSmsSender $sms;

    private OtpService $otp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sms = new FakeSmsSender();
        $this->app->instance(SmsSender::class, $this->sms);
        $this->seed(SystemWalletSeeder::class);
        $this->otp = $this->app->make(OtpService::class);
    }

    public function test_request_sends_a_six_digit_code_to_the_normalized_number(): void
    {
        $this->otp->request('۰۹۱۲۰۰۰۰۰۰۱');

        $this->assertCount(1, $this->sms->messages);
        $this->assertSame('09120000001', $this->sms->messages[0]['phone']);
        $this->assertSame('otp', $this->sms->messages[0]['template']);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $this->sms->messages[0]['params']['code']);
    }

    public function test_correct_code_creates_the_user_with_a_wallet_and_sends_a_welcome_sms(): void
    {
        $this->otp->request('09120000001');
        $user = $this->otp->verify('09120000001', $this->sms->lastCode());

        $this->assertSame('09120000001', $user->phone);
        $this->assertSame(User::STATUS_ACTIVE, $user->status);
        $this->assertNotNull($user->phone_verified_at);
        $this->assertNotNull($user->wallet);
        $this->assertCount(2, $this->sms->messages);
    }

    public function test_login_succeeds_even_if_the_welcome_sms_fails(): void
    {
        $this->sms->failTemplates = ['welcome'];

        $this->otp->request('09120000001');
        $user = $this->otp->verify('09120000001', $this->sms->lastCode());

        $this->assertSame('09120000001', $user->phone);
    }

    public function test_second_login_does_not_send_a_welcome_sms(): void
    {
        User::factory()->create(['phone' => '09120000001', 'phone_verified_at' => null]);

        $this->otp->request('09120000001');
        $user = $this->otp->verify('09120000001', $this->sms->lastCode());

        $this->assertNotNull($user->fresh()->phone_verified_at);
        $this->assertCount(1, $this->sms->messages);
    }

    public function test_code_cannot_be_used_twice(): void
    {
        $this->otp->request('09120000001');
        $code = $this->sms->lastCode();

        $this->otp->verify('09120000001', $code);

        $this->expectException(OtpException::class);

        $this->otp->verify('09120000001', $code);
    }

    public function test_wrong_code_is_rejected_and_five_misses_lock_the_code(): void
    {
        $this->otp->request('09120000001');
        $correct = $this->sms->lastCode();
        $wrong = $correct === '000000' ? '111111' : '000000';

        for ($i = 0; $i < OtpService::MAX_ATTEMPTS; $i++) {
            try {
                $this->otp->verify('09120000001', $wrong);
                $this->fail('A wrong code must be rejected.');
            } catch (OtpException $e) {
                $this->assertSame(422, $e->httpStatus);
            }
        }

        try {
            $this->otp->verify('09120000001', $correct);
            $this->fail('The code must be locked after too many attempts.');
        } catch (OtpException $e) {
            $this->assertSame(429, $e->httpStatus);
        }
    }

    public function test_resend_within_a_minute_is_throttled(): void
    {
        $this->otp->request('09120000001');

        try {
            $this->otp->request('09120000001');
            $this->fail('A second request within a minute must be throttled.');
        } catch (OtpException $e) {
            $this->assertSame(429, $e->httpStatus);
        }
    }

    public function test_blocked_user_cannot_log_in(): void
    {
        User::factory()->create(['phone' => '09120000001', 'status' => User::STATUS_BLOCKED]);

        $this->otp->request('09120000001');

        try {
            $this->otp->verify('09120000001', $this->sms->lastCode());
            $this->fail('A blocked user must not log in.');
        } catch (OtpException $e) {
            $this->assertSame(403, $e->httpStatus);
        }
    }

    public function test_verify_without_registration_does_not_create_a_user(): void
    {
        $this->otp->request('09120000001');

        try {
            $this->otp->verify('09120000001', $this->sms->lastCode(), register: false);
            $this->fail('An unknown phone must not be registered.');
        } catch (OtpException $e) {
            $this->assertSame(403, $e->httpStatus);
        }

        $this->assertNull(User::where('phone', '09120000001')->first());
    }

    public function test_invalid_phone_number_is_rejected(): void
    {
        $this->expectException(OtpException::class);

        $this->otp->request('12345');
    }
}
