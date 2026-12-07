<?php

namespace App\Services\Sms;

interface SmsSender
{
    /**
     * Send a message built from a named template (for example "otp" or "welcome").
     * The template name is mapped to a provider pattern in config/sms.php.
     *
     * @param  array<string, string|int>  $params
     *
     * @throws \App\Exceptions\SmsException
     */
    public function sendTemplate(string $phone, string $template, array $params = []): void;
}
