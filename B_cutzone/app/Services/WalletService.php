<?php

namespace App\Services;

use App\Exceptions\InsufficientFundsException;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletHold;
use App\Models\WalletTransaction;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

class WalletService
{
    public const PLATFORM_PHONE = 'system-platform';
    public const CLEARING_PHONE = 'system-gateway';

    public function walletFor(User $user): Wallet
    {
        return Wallet::firstOrCreate(
            ['user_id' => $user->id],
            ['currency' => Wallet::DEFAULT_CURRENCY],
        );
    }

    public function platformWallet(): Wallet
    {
        return $this->systemWallet(self::PLATFORM_PHONE);
    }

    public function clearingWallet(): Wallet
    {
        return $this->systemWallet(self::CLEARING_PHONE);
    }

    /**
     * Amount that can still be spent from one bucket of a wallet.
     * Active holds reduce the topup bucket.
     */
    public function available(Wallet $wallet, string $bucket = WalletTransaction::BUCKET_TOPUP): int
    {
        $balance = (int) $wallet->transactions()->where('bucket', $bucket)->sum('amount');

        if ($bucket === WalletTransaction::BUCKET_TOPUP) {
            $balance -= $wallet->heldAmount();
        }

        return $balance;
    }

    /**
     * Credit a paid gateway payment to the user's wallet. Safe to call twice for the same payment.
     */
    public function topUp(Payment $payment): string
    {
        if ($payment->status !== Payment::STATUS_PAID) {
            throw new LogicException('Only paid payments can top up a wallet.');
        }

        return $this->transfer(
            $this->clearingWallet(),
            $this->walletFor($payment->user),
            $payment->amount,
            WalletTransaction::TYPE_TOPUP,
            'payment:' . $payment->id,
            payment: $payment,
            allowOverdraft: true,
        );
    }

    /**
     * Move money between two wallets. Writes two ledger rows with the same group_id that sum to zero.
     * Calling it again with the same idempotency key does nothing and returns the original group_id.
     */
    public function transfer(
        Wallet $from,
        Wallet $to,
        int $amount,
        string $type,
        string $idempotencyKey,
        string $fromBucket = WalletTransaction::BUCKET_TOPUP,
        string $toBucket = WalletTransaction::BUCKET_TOPUP,
        ?Booking $booking = null,
        ?Payment $payment = null,
        bool $allowOverdraft = false,
    ): string {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Amount must be greater than zero.');
        }

        if ($from->is($to)) {
            throw new InvalidArgumentException('Source and destination wallets must differ.');
        }

        if ($from->currency !== $to->currency) {
            throw new InvalidArgumentException('Wallets must use the same currency.');
        }

        try {
            return DB::transaction(function () use (
                $from,
                $to,
                $amount,
                $type,
                $idempotencyKey,
                $fromBucket,
                $toBucket,
                $booking,
                $payment,
                $allowOverdraft
            ) {
                $ids = [$from->id, $to->id];
                sort($ids);
                Wallet::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();

                $existing = WalletTransaction::query()
                    ->where('idempotency_key', $idempotencyKey . ':debit')
                    ->first();

                if ($existing !== null) {
                    return $existing->group_id;
                }

                if (! $allowOverdraft && $this->available($from, $fromBucket) < $amount) {
                    throw new InsufficientFundsException('Insufficient funds in wallet #' . $from->id . '.');
                }

                $group = (string) Str::ulid();

                WalletTransaction::create([
                    'wallet_id' => $from->id,
                    'group_id' => $group,
                    'type' => $type,
                    'bucket' => $fromBucket,
                    'amount' => -$amount,
                    'booking_id' => $booking?->id,
                    'payment_id' => $payment?->id,
                    'idempotency_key' => $idempotencyKey . ':debit',
                ]);

                WalletTransaction::create([
                    'wallet_id' => $to->id,
                    'group_id' => $group,
                    'type' => $type,
                    'bucket' => $toBucket,
                    'amount' => $amount,
                    'booking_id' => $booking?->id,
                    'payment_id' => $payment?->id,
                    'idempotency_key' => $idempotencyKey . ':credit',
                ]);

                return $group;
            });
        } catch (UniqueConstraintViolationException $e) {
            $existing = WalletTransaction::query()
                ->where('idempotency_key', $idempotencyKey . ':debit')
                ->first();

            if ($existing !== null) {
                return $existing->group_id;
            }

            throw $e;
        }
    }

    /**
     * Reserve part of a wallet's topup balance for a booking (for example the no-show penalty).
     * Returns the existing active hold if this booking already has one.
     */
    public function hold(Wallet $wallet, Booking $booking, int $amount, ?CarbonInterface $expiresAt = null): WalletHold
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Hold amount must be greater than zero.');
        }

        return DB::transaction(function () use ($wallet, $booking, $amount, $expiresAt) {
            Wallet::query()->whereKey($wallet->id)->lockForUpdate()->first();

            $existing = WalletHold::query()
                ->where('wallet_id', $wallet->id)
                ->where('booking_id', $booking->id)
                ->active()
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            if ($this->available($wallet, WalletTransaction::BUCKET_TOPUP) < $amount) {
                throw new InsufficientFundsException('Insufficient funds to hold in wallet #' . $wallet->id . '.');
            }

            return WalletHold::create([
                'wallet_id' => $wallet->id,
                'booking_id' => $booking->id,
                'amount' => $amount,
                'status' => WalletHold::STATUS_ACTIVE,
                'expires_at' => $expiresAt,
            ]);
        });
    }

    public function releaseHold(WalletHold $hold): void
    {
        DB::transaction(function () use ($hold) {
            $locked = WalletHold::query()->whereKey($hold->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === WalletHold::STATUS_ACTIVE) {
                $locked->update(['status' => WalletHold::STATUS_RELEASED]);
            }
        });
    }

    /**
     * Turn an active hold into a real transfer (for example a no-show penalty paid to the barber).
     * Calling it again for an already captured hold returns the original group_id.
     */
    public function captureHold(
        WalletHold $hold,
        Wallet $to,
        string $type,
        string $idempotencyKey,
        string $toBucket = WalletTransaction::BUCKET_EARNINGS,
    ): string {
        return DB::transaction(function () use ($hold, $to, $type, $idempotencyKey, $toBucket) {
            $locked = WalletHold::query()->whereKey($hold->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === WalletHold::STATUS_CAPTURED) {
                $existing = WalletTransaction::query()
                    ->where('idempotency_key', $idempotencyKey . ':debit')
                    ->first();

                if ($existing !== null) {
                    return $existing->group_id;
                }
            }

            if ($locked->status !== WalletHold::STATUS_ACTIVE) {
                throw new LogicException('Only an active hold can be captured.');
            }

            $from = Wallet::query()->findOrFail($locked->wallet_id);

            $locked->update(['status' => WalletHold::STATUS_CAPTURED]);

            return $this->transfer(
                $from,
                $to,
                $locked->amount,
                $type,
                $idempotencyKey,
                fromBucket: WalletTransaction::BUCKET_TOPUP,
                toBucket: $toBucket,
                booking: $locked->booking,
            );
        });
    }

    private function systemWallet(string $phone): Wallet
    {
        return Wallet::query()
            ->whereHas('user', fn($query) => $query->where('phone', $phone))
            ->first()
            ?? throw new \RuntimeException('System wallet "' . $phone . '" is missing. Run: php artisan db:seed --class=SystemWalletSeeder');
    }
}
