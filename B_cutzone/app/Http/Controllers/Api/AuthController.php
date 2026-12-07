<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\OtpException;
use App\Exceptions\SmsException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(private OtpService $otp)
    {
    }

    public function requestOtp(Request $request): JsonResponse
    {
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
    private function issueToken(User $user): string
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
