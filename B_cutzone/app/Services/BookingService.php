<?php

namespace App\Services;

use App\Exceptions\InsufficientFundsException;
use App\Exceptions\SlotNotAvailableException;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\WalletHold;
use App\Models\WalletTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

class BookingService
{
    public const CANCELLED_BY_CUSTOMER = 'customer';
    public const CANCELLED_BY_BARBER = 'barber';

    public const DEFAULT_NO_SHOW_WINDOW_HOURS = 24;

    public function __construct(private WalletService $wallets)
    {
    }

    /**
     * Online booking by a customer: charges the commission from the wallet and holds the no-show penalty.
     * Required available balance = max(commission + penalty, min_wallet_balance).
     */
    public function createOnlineBooking(User $customer, AvailabilitySlot $slot): Booking
    {
        try {
            return DB::transaction(function () use ($customer, $slot) {
                $slot = $this->lockBookableSlot($slot);

                $commission = (int) PlatformSetting::get('booking_commission_amount', 0);
                $penalty = (int) PlatformSetting::get('no_show_penalty_amount', 0);
                $minBalance = (int) PlatformSetting::get('min_wallet_balance', 0);

                $wallet = $this->wallets->walletFor($customer);
                $required = max($commission + $penalty, $minBalance);

                if ($this->wallets->available($wallet) < $required) {
                    throw new InsufficientFundsException('Wallet balance is too low to book this slot.');
                }

                $booking = $this->createBooking($slot, [
                    'customer_user_id' => $customer->id,
                    'created_by_user_id' => $customer->id,
                    'source' => Booking::SOURCE_ONLINE,
                    'commission_amount' => $commission,
                    'penalty_amount' => $penalty,
                ]);

                $this->chargeCommission($wallet, $booking, $commission);

                if ($penalty > 0) {
                    $this->wallets->hold($wallet, $booking, $penalty);
                }

                return $booking;
            });
        } catch (UniqueConstraintViolationException) {
            throw new SlotNotAvailableException('This slot was just booked.');
        }
    }

    /**
     * Manual booking by an owner or barber (walk-in, phone, or for himself).
     * The commission is charged from the actor's wallet. No penalty hold.
     */
    public function createManualBooking(
        User $actor,
        AvailabilitySlot $slot,
        ?User $customer = null,
        ?string $guestName = null,
        ?string $guestPhone = null,
    ): Booking {
        if ($customer === null && $guestName === null && $guestPhone === null) {
            throw new InvalidArgumentException('A manual booking needs a customer or guest details.');
        }

        try {
            return DB::transaction(function () use ($actor, $slot, $customer, $guestName, $guestPhone) {
                $slot = $this->lockBookableSlot($slot);

                $commission = (int) PlatformSetting::get('booking_commission_amount', 0);
                $wallet = $this->wallets->walletFor($actor);

                if ($this->wallets->available($wallet) < $commission) {
                    throw new InsufficientFundsException('Wallet balance is too low to pay the commission.');
                }

                $booking = $this->createBooking($slot, [
                    'customer_user_id' => $customer?->id,
                    'created_by_user_id' => $actor->id,
                    'guest_name' => $guestName,
                    'guest_phone' => $guestPhone,
                    'source' => Booking::SOURCE_MANUAL,
                    'commission_amount' => $commission,
                    'penalty_amount' => 0,
                    'free_cancel_until' => null,
                ]);

                $this->chargeCommission($wallet, $booking, $commission);

                return $booking;
            });
        } catch (UniqueConstraintViolationException) {
            throw new SlotNotAvailableException('This slot was just booked.');
        }
    }

    /**
     * Cancel a booking.
     * Free (commission refunded) when the barber cancels, for manual bookings, or before free_cancel_until.
     * A late cancellation by the customer keeps the commission, releases the hold and has no penalty.
     */
    public function cancel(Booking $booking, string $cancelledBy): Booking
    {
        return DB::transaction(function () use ($booking, $cancelledBy) {
            $locked = $this->lockBooking($booking);

            if (! in_array($locked->status, [Booking::STATUS_PENDING, Booking::STATUS_CONFIRMED], true)) {
                throw new LogicException('This booking cannot be cancelled.');
            }

            $free = $cancelledBy === self::CANCELLED_BY_BARBER
                || $locked->source === Booking::SOURCE_MANUAL
                || $locked->free_cancel_until === null
                || now()->lessThanOrEqualTo($locked->free_cancel_until);

            $this->releaseActiveHolds($locked);

            if ($free && $locked->commission_amount > 0) {
                $this->refundCommission($locked);
            }

            $locked->update([
                'status' => $cancelledBy === self::CANCELLED_BY_BARBER
                    ? Booking::STATUS_CANCELLED_BY_BARBER
                    : Booking::STATUS_CANCELLED_BY_CUSTOMER,
            ]);

            return $locked;
        });
    }

    /**
     * The customer did not show up: the held penalty is paid to the barber.
     * Allowed only after the appointment starts and until the no-show window (default 24 hours after it ends) closes.
     * After that the booking is completed automatically. No customer dispute window yet.
     */
    public function markNoShow(Booking $booking): Booking
    {
        return DB::transaction(function () use ($booking) {
            $locked = $this->lockBooking($booking);

            if ($locked->status !== Booking::STATUS_CONFIRMED) {
                throw new LogicException('Only a confirmed booking can be marked as no-show.');
            }

            if ($locked->starts_at->isFuture()) {
                throw new LogicException('A future booking cannot be marked as no-show.');
            }

            $windowHours = (int) PlatformSetting::get('no_show_window_hours', self::DEFAULT_NO_SHOW_WINDOW_HOURS);

            if (now()->greaterThan($locked->ends_at->copy()->addHours($windowHours))) {
                throw new LogicException('The no-show window for this booking has closed.');
            }

            $hold = WalletHold::query()->where('booking_id', $locked->id)->active()->first();

            if ($hold !== null) {
                $barberWallet = $this->wallets->walletFor($locked->salonMember->user);

                $this->wallets->captureHold(
                    $hold,
                    $barberWallet,
                    WalletTransaction::TYPE_PENALTY_PAYOUT,
                    'booking:'.$locked->id.':penalty',
                );
            }

            $locked->update(['status' => Booking::STATUS_NO_SHOW]);

            return $locked;
        });
    }

    public function markCompleted(Booking $booking): Booking
    {
        return DB::transaction(function () use ($booking) {
            $locked = $this->lockBooking($booking);

            if ($locked->status !== Booking::STATUS_CONFIRMED) {
                throw new LogicException('Only a confirmed booking can be completed.');
            }

            $this->releaseActiveHolds($locked);

            $locked->update(['status' => Booking::STATUS_COMPLETED]);

            return $locked;
        });
    }

    /**
     * Complete confirmed bookings whose no-show window has closed. Returns how many were completed.
     * Meant to run from the scheduler (see bookings:auto-complete).
     */
    public function autoCompleteOverdue(): int
    {
        $windowHours = (int) PlatformSetting::get('no_show_window_hours', self::DEFAULT_NO_SHOW_WINDOW_HOURS);
        $cutoff = now()->subHours($windowHours);
        $completed = 0;

        Booking::query()
            ->where('status', Booking::STATUS_CONFIRMED)
            ->where('ends_at', '<', $cutoff)
            ->orderBy('id')
            ->chunkById(100, function ($bookings) use (&$completed) {
                foreach ($bookings as $booking) {
                    try {
                        $this->markCompleted($booking);
                        $completed++;
                    } catch (LogicException) {
                        // The status changed in the meantime (for example a no-show was just marked). Skip it.
                    }
                }
            });

        return $completed;
    }

    private function lockBookableSlot(AvailabilitySlot $slot): AvailabilitySlot
    {
        $locked = AvailabilitySlot::query()->whereKey($slot->id)->lockForUpdate()->firstOrFail();

        if ($locked->status !== AvailabilitySlot::STATUS_OPEN) {
            throw new SlotNotAvailableException('This slot is not open.');
        }

        if (! $locked->starts_at->isFuture()) {
            throw new SlotNotAvailableException('This slot is in the past.');
        }

        $taken = Booking::query()->active()->where('availability_slot_id', $locked->id)->exists();

        if ($taken) {
            throw new SlotNotAvailableException('This slot is already booked.');
        }

        return $locked;
    }

    private function createBooking(AvailabilitySlot $slot, array $attributes): Booking
    {
        $member = $slot->salonMember;

        $freeCancelUntil = array_key_exists('free_cancel_until', $attributes)
            ? $attributes['free_cancel_until']
            : $slot->starts_at->copy()->subHours(
                $member->free_cancel_hours ?? (int) PlatformSetting::get('default_free_cancel_hours', 0),
            );

        unset($attributes['free_cancel_until']);

        return Booking::create($attributes + [
            'salon_id' => $member->salon_id,
            'salon_member_id' => $member->id,
            'availability_slot_id' => $slot->id,
            'starts_at' => $slot->starts_at,
            'ends_at' => $slot->ends_at,
            'status' => Booking::STATUS_CONFIRMED,
            'free_cancel_until' => $freeCancelUntil,
        ]);
    }

    private function chargeCommission($wallet, Booking $booking, int $commission): void
    {
        if ($commission <= 0) {
            return;
        }

        $this->wallets->transfer(
            $wallet,
            $this->wallets->platformWallet(),
            $commission,
            WalletTransaction::TYPE_COMMISSION,
            'booking:'.$booking->id.':commission',
            fromBucket: WalletTransaction::BUCKET_TOPUP,
            toBucket: WalletTransaction::BUCKET_EARNINGS,
            booking: $booking,
        );
    }

    private function refundCommission(Booking $booking): void
    {
        $payerId = $booking->source === Booking::SOURCE_MANUAL
            ? $booking->created_by_user_id
            : $booking->customer_user_id;

        $wallet = $this->wallets->walletFor(User::query()->findOrFail($payerId));

        $this->wallets->transfer(
            $this->wallets->platformWallet(),
            $wallet,
            $booking->commission_amount,
            WalletTransaction::TYPE_REFUND,
            'booking:'.$booking->id.':refund',
            fromBucket: WalletTransaction::BUCKET_EARNINGS,
            toBucket: WalletTransaction::BUCKET_TOPUP,
            booking: $booking,
            allowOverdraft: true,
        );
    }

    private function releaseActiveHolds(Booking $booking): void
    {
        WalletHold::query()
            ->where('booking_id', $booking->id)
            ->active()
            ->get()
            ->each(fn (WalletHold $hold) => $this->wallets->releaseHold($hold));
    }

    private function lockBooking(Booking $booking): Booking
    {
        return Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
    }
}
