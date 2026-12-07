<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\OtpLogin;
use App\Models\User;
use App\Services\Sms\SmsSender;
use Database\Seeders\SystemWalletSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\FakeSmsSender;
use Tests\TestCase;

class OtpLoginPageTest extends TestCase
{
    use RefreshDatabase;

    private FakeSmsSender $sms;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sms = new FakeSmsSender();
        $this->app->instance(SmsSender::class, $this->sms);
        $this->seed(SystemWalletSeeder::class);

        config(['cutzone.admin_phones' => ['09120000001']]);
    }

    public function test_an_allowed_number_receives_a_code(): void
    {
        User::factory()->create(['phone' => '09120000001']);

        Livewire::test(OtpLogin::class)
            ->set('data.phone', '09120000001')
            ->call('authenticate')
            ->assertSet('codeSent', true);

        $this->assertCount(1, $this->sms->messages);
        $this->assertSame('otp', $this->sms->messages[0]['template']);
    }

    public function test_an_unknown_number_gets_the_same_screen_but_no_sms(): void
    {
        Livewire::test(OtpLogin::class)
            ->set('data.phone', '09129999999')
            ->call('authenticate')
            ->assertSet('codeSent', true);

        $this->assertCount(0, $this->sms->messages);
    }

    public function test_a_customer_who_is_not_an_admin_gets_no_sms(): void
    {
        User::factory()->create(['phone' => '09125555555']);

        Livewire::test(OtpLogin::class)
            ->set('data.phone', '09125555555')
            ->call('authenticate')
            ->assertSet('codeSent', true);

        $this->assertCount(0, $this->sms->messages);
    }

    public function test_the_correct_code_signs_the_admin_in(): void
    {
        $user = User::factory()->create(['phone' => '09120000001']);

        Livewire::test(OtpLogin::class)
            ->set('data.phone', '09120000001')
            ->call('authenticate')
            ->set('data.code', $this->sms->lastCode())
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_wrong_code_is_rejected(): void
    {
        User::factory()->create(['phone' => '09120000001']);

        $component = Livewire::test(OtpLogin::class)
            ->set('data.phone', '09120000001')
            ->call('authenticate');

        $correct = $this->sms->lastCode();

        $component
            ->set('data.code', $correct === '000000' ? '111111' : '000000')
            ->call('authenticate')
            ->assertHasErrors(['data.code']);

        $this->assertGuest();
    }
}
