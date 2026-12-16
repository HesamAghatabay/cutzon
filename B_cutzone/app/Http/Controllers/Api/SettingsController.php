<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Models\Wallet;
use Illuminate\Http\JsonResponse;

class SettingsController extends Controller
{
    /**
     * Public amounts the app shows before a customer books.
     */
    public function show(): JsonResponse
    {
        $commission = (int) PlatformSetting::get('booking_commission_amount', 0);
        $penalty = (int) PlatformSetting::get('no_show_penalty_amount', 0);
        $minimum = (int) PlatformSetting::get('min_wallet_balance', 0);

        return response()->json([
            'data' => [
                'currency' => Wallet::DEFAULT_CURRENCY,
                'commission' => $commission,
                'no_show_penalty' => $penalty,
                'required_balance' => max($commission + $penalty, $minimum),
            ],
        ]);
    }
}
