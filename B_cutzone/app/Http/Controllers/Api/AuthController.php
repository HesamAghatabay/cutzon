<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\OtpException;
use App\Exceptions\SmsException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\OtpService;
use App\Services\WalletService;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function __construct(private OtpService $otp)
    {
    }

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', Password::min(8)],
            'name' => ['nullable', 'string', 'max:100'],
        ]);

        $phone = PhoneNumber::normalize($data['phone']);

        if ($phone === null) {
            return response()->json(['message' => 'The phone number is invalid.'], 422);
        }

        if (User::withTrashed()->where('phone', $phone)->exists()) {
            return response()->json(['message' => 'This phone number is already registered.'], 422);
        }

        $user = User::create([
            'phone' => $phone,
            'name' => $data['name'] ?? null,
            'password' => $data['password'],
            'status' => User::STATUS_ACTIVE,
        ]);

        app(WalletService::class)->walletFor($user);

        return response()->json([
            'token' => $this->issueToken($user),
            'user' => $this->userPayload($user),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $phone = PhoneNumber::normalize($data['phone']) ?? $data['phone'];
        $limiterKey = 'login:'.$phone.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($limiterKey, 5)) {
            return response()->json(['message' => 'Too many attempts. Try again later.'], 429);
        }

        $user = User::withTrashed()->where('phone', $phone)->first();

        // A hash is always checked so the response time does not reveal whether the phone exists.
        $passwordOk = Hash::check($data['password'], $user?->password ?? Hash::make(Str::random(16)));

        $allowed = $user !== null
            && $passwordOk
            && ! $user->trashed()
            && $user->status === User::STATUS_ACTIVE;

        if (! $allowed) {
            RateLimiter::hit($limiterKey, 300);

            return response()->json(['message' => 'The phone number or password is incorrect.'], 401);
        }

        RateLimiter::clear($limiterKey);

        return response()->json([
            'token' => $this->issueToken($user),
            'user' => $this->userPayload($user),
        ]);
    }

    public function requestOtp(Request $request): JsonResponse
    {
        abort_unless(config('cutzone.otp_login_enabled'), 404);

        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
        ]);

        try {
            $this->otp->request($data['phone']);
        } catch (OtpException $e) {
            return response()->json(['message' => $e->getMessage()], $e->httpStatus);
        } catch (SmsException) {
            return response()->json(['message' => 'The SMS service is unavailable. Try again shortly.'], 503);
        }

        return response()->json(['message' => 'Code sent.']);
    }

    public function verifyOtp(Request $request): JsonResponse
    {
        abort_unless(config('cutzone.otp_login_enabled'), 404);

        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'code' => ['required', 'string', 'max:10'],
        ]);

        try {
            $user = $this->otp->verify($data['phone'], $data['code']);
        } catch (OtpException $e) {
            return response()->json(['message' => $e->getMessage()], $e->httpStatus);
        }

        return response()->json([
            'token' => $this->issueToken($user),
            'user' => $this->userPayload($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->userPayload($request->user())]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->token()->revoke();

        return response()->json(['message' => 'Logged out.']);
    }

    /**
     * Token creation lives in one place, so switching from Passport to Sanctum later is a small change.
     */
    protected function issueToken(User $user): string
    {
        return $user->createToken('pwa')->accessToken;
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'phone' => $user->phone,
        ];
    }
}
