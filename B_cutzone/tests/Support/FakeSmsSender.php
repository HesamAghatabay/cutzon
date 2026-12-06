<?php

namespace Tests\Support;

use App\Services\Sms\SmsSender;

class FakeSmsSender implements SmsSender
{
    /** @var array<int, array{0: string, 1: string}> */
    public array $messages = [];

    public function send(string $phone, string $message): void
    {
        $this->messages[] = [$phone, $message];
    }

    public function lastCode(): string
    {
        preg_match('/\d{6}/', end($this->messages)[1], $matches);

        return $matches[0];
    }
}
