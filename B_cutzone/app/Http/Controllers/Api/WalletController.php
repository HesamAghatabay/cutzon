<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function show(Request $request, WalletService $wallets): JsonResponse
    {
        $wallet = $wallets->walletFor($request->user());

        return response()->json([
            'data' => [
                'currency' => $wallet->currency,
                'balance' => $wallet->balance(),
                'held' => $wallet->heldAmount(),
                'available' => $wallets->available($wallet),
            ],
        ]);
    }
}
