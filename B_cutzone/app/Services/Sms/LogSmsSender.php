<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Development sender: writes messages (including OTP codes) to the log.
 * Replace it with the real SMS panel sender before production.
 */
class LogSmsSender implements SmsSender
{
    public function __construct()
    {
        if (app()->isProduction()) {
            throw new RuntimeException('LogSmsSender must not be used in production.');
        }
    }

    public function send(string $phone, string $message): void
    {
        Log::info('SMS to '.$phone.': '.$message);
    }
}
