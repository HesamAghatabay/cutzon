<?php

namespace App\Services;

use App\Exceptions\OtpException;
use App\Exceptions\SmsException;
use App\Models\User;
use App\Services\Sms\SmsSender;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

class OtpService
{
    public const CODE_LENGTH = 6;
    public const TTL_SECONDS = 120;
    public const MAX_ATTEMPTS = 5;
    public const RESEND_SECONDS = 60;
    public const MAX_SENDS_PER_HOUR = 5;

    public function __construct(
        private SmsSender $sms,
        private WalletService $wallets,
    ) {
    }

    /**
     * Send a login code by SMS. One code per minute and five per hour for each phone number.
     */
    public function request(string $phone): void
    {
        $phone = $this->normalize($phone);

        if (RateLimiter::tooManyAttempts($this->resendKey($phone), 1)) {
            throw new OtpException('Please wait a minute before requesting another code.', 429);
        }

        if (RateLimiter::tooManyAttempts($this->hourKey($phone), self::MAX_SENDS_PER_HOUR)) {
            throw new OtpException('Too many codes requested. Try again later.', 429);
        }

        $code = str_pad(
            (string) random_int(0, (10 ** self::CODE_LENGTH) - 1),
            self::CODE_LENGTH,
            '0',
            STR_PAD_LEFT,
        );

        Cache::put(
            $this->cacheKey($phone),
            ['hash' => $this->hash($phone, $code), 'attempts' => 0],
            now()->addSeconds(self::TTL_SECONDS),
        );

        $this->sms->sendTemplate($phone, 'otp', ['code' => $code]);

        RateLimiter::hit($this->resendKey($phone), self::RESEND_SECONDS);
        RateLimiter::hit($this->hourKey($phone), 3600);
    }

    /**
     * Check the code and return the user. A new user is created on first login unless registration is turned off.
     */
    public function verify(string $phone, string $code, bool $register = true): User
    {
        $phone = $this->normalize($phone);
        $key = $this->cacheKey($phone);
        $entry = Cache::get($key);

        if ($entry === null) {
            throw new OtpException('The code has expired or was not requested.', 422);
        }

        if ($entry['attempts'] >= self::MAX_ATTEMPTS) {
            Cache::forget($key);

            throw new OtpException('Too many wrong attempts. Request a new code.', 429);
        }

        $code = PhoneNumber::toAsciiDigits(trim($code));

        if (! hash_equals($entry['hash'], $this->hash($phone, $code))) {
            $entry['attempts']++;
            Cache::put($key, $entry, now()->addSeconds(self::TTL_SECONDS));

            throw new OtpException('The code is incorrect.', 422);
        }

        Cache::forget($key);

        return $this->loginOrRegister($phone, $register);
    }

    private function loginOrRegister(string $phone, bool $register): User
    {
        $user = User::withTrashed()->where('phone', $phone)->first();

        if ($user !== null && ($user->trashed() || $user->status !== User::STATUS_ACTIVE)) {
            throw new OtpException('This account is disabled.', 403);
        }

        if ($user === null && ! $register) {
            throw new OtpException('This account is not allowed.', 403);
        }

        $isNew = $user === null;

        if ($isNew) {
            $user = User::create([
                'phone' => $phone,
                'status' => User::STATUS_ACTIVE,
                'phone_verified_at' => now(),
            ]);
        } elseif ($user->phone_verified_at === null) {
            $user->update(['phone_verified_at' => now()]);
        }

        $this->wallets->walletFor($user);

        if ($isNew) {
            try {
                $this->sms->sendTemplate($phone, 'welcome', ['name' => $user->name ?: 'کاربر']);
            } catch (SmsException $e) {
                report($e);
            }
        }

        return $user;
    }

    private function normalize(string $phone): string
    {
        return PhoneNumber::normalize($phone) ?? throw new OtpException('The phone number is invalid.', 422);
    }

    private function hash(string $phone, string $code): string
    {
        return hash_hmac('sha256', $phone.'|'.$code, (string) config('app.key'));
    }

    private function cacheKey(string $phone): string
    {
        return 'otp:'.$phone;
    }

    private function resendKey(string $phone): string
    {
        return 'otp-resend:'.$phone;
    }

    private function hourKey(string $phone): string
    {
        return 'otp-hour:'.$phone;
    }
}
