<?php

namespace Tests\Support;

use App\Exceptions\SmsException;
use App\Services\Sms\SmsSender;

class FakeSmsSender implements SmsSender
{
    /** @var array<int, array{phone: string, template: string, params: array}> */
    public array $messages = [];

    /** @var array<int, string> */
    public array $failTemplates = [];

    public function sendTemplate(string $phone, string $template, array $params = []): void
    {
        if (in_array($template, $this->failTemplates, true)) {
            throw new SmsException('Fake SMS failure.');
        }

        $this->messages[] = ['phone' => $phone, 'template' => $template, 'params' => $params];
    }

    public function lastCode(): string
    {
        $last = end($this->messages);

        return (string) $last['params']['code'];
    }
}
