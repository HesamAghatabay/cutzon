<?php

namespace App\Services\Sms;

use App\Exceptions\SmsException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends pattern SMS through the IPPanel Edge API: POST {base_url}/api/send.
 */
class IppanelSmsSender implements SmsSender
{
    /**
     * @param  array<string, string|null>  $patterns  template name => IPPanel pattern code
     */
    public function __construct(
        private string $baseUrl,
        private string $apiKey,
        private string $fromNumber,
        private array $patterns,
    ) {
    }

    public function sendTemplate(string $phone, string $template, array $params = []): void
    {
        $patternCode = $this->patterns[$template] ?? null;

        if (empty($patternCode)) {
            throw new SmsException('No IPPanel pattern is configured for "'.$template.'".');
        }

        $response = Http::withHeaders(['Authorization' => $this->apiKey])
            ->acceptJson()
            ->asJson()
            ->timeout(10)
            ->post(rtrim($this->baseUrl, '/').'/api/send', [
                'sending_type' => 'pattern',
                'from_number' => $this->fromNumber,
                'code' => $patternCode,
                'recipients' => [$this->toE164($phone)],
                'params' => array_map('strval', $params),
            ]);

        if (! $response->successful() || $response->json('meta.status') !== true) {
            Log::warning('IPPanel SMS failed', [
                'template' => $template,
                'http_status' => $response->status(),
                'message_code' => $response->json('meta.message_code'),
                'body' => \Illuminate\Support\Str::limit($response->body(), 500),
            ]);

            throw new SmsException('The SMS could not be sent.');
        }
    }

    private function toE164(string $phone): string
    {
        return '+98'.substr($phone, 1);
    }
}
