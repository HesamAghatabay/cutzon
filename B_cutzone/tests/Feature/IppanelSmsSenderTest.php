<?php

namespace Tests\Feature;

use App\Exceptions\SmsException;
use App\Services\Sms\IppanelSmsSender;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IppanelSmsSenderTest extends TestCase
{
    public function test_sends_a_pattern_request_in_the_documented_format(): void
    {
        Http::fake([
            'edge.ippanel.com/*' => Http::response([
                'data' => ['message_outbox_ids' => [1]],
                'meta' => ['status' => true],
            ], 200),
        ]);

        $this->sender()->sendTemplate('09120000001', 'otp', ['code' => '123456']);

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://edge.ippanel.com/v1/api/send'
                && $request->hasHeader('Authorization', 'test-key')
                && $request['sending_type'] === 'pattern'
                && $request['from_number'] === '+983000505'
                && $request['code'] === 'pattern-otp'
                && $request['recipients'] === ['+989120000001']
                && $request['params'] === ['code' => '123456'];
        });
    }

    public function test_throws_when_the_provider_reports_a_failure(): void
    {
        Http::fake([
            'edge.ippanel.com/*' => Http::response([
                'data' => null,
                'meta' => ['status' => false, 'message_code' => '400-1'],
            ], 200),
        ]);

        $this->expectException(SmsException::class);

        $this->sender()->sendTemplate('09120000001', 'otp', ['code' => '123456']);
    }

    public function test_throws_on_an_http_error(): void
    {
        Http::fake(['edge.ippanel.com/*' => Http::response([], 500)]);

        $this->expectException(SmsException::class);

        $this->sender()->sendTemplate('09120000001', 'otp', ['code' => '123456']);
    }

    public function test_throws_when_no_pattern_is_configured_for_the_template(): void
    {
        Http::fake();

        $this->expectException(SmsException::class);

        $this->sender()->sendTemplate('09120000001', 'welcome', ['name' => 'Ali']);
    }

    private function sender(): IppanelSmsSender
    {
        return new IppanelSmsSender(
            'https://edge.ippanel.com/v1',
            'test-key',
            '+983000505',
            ['otp' => 'pattern-otp'],
        );
    }
}
