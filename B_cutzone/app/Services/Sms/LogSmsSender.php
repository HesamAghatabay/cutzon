<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Development sender: writes messages (including OTP codes) to the log.
 */
class LogSmsSender implements SmsSender
{
    public function __construct()
    {
        if (app()->isProduction()) {
            throw new RuntimeException('LogSmsSender must not be used in production.');
        }
    }

    public function sendTemplate(string $phone, string $template, array $params = []): void
    {
        $text = (string) config('sms.log_templates.'.$template, $template);

        foreach ($params as $key => $value) {
            $text = str_replace('{'.$key.'}', (string) $value, $text);
        }

        Log::info('SMS ['.$template.'] to '.$phone.': '.$text);
    }
}
