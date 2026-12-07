<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\InsufficientFundsException;
use App\Exceptions\SlotNotAvailableException;
use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\Salon;
use App\Services\BookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use LogicException;

class BookingController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $bookings = Booking::query()
            ->where('customer_user_id', $request->user()->id)
            ->with(['salon', 'salonMember.user'])
            ->orderByDesc('starts_at')
            ->paginate(20);

        return BookingResource::collection($bookings);
    }

    public function store(Request $request, BookingService $bookings): JsonResponse
    {
        $data = $request->validate([
            'slot_id' => ['required', 'integer'],
        ]);

        $slot = AvailabilitySlot::query()->with('salonMember.salon')->find($data['slot_id']);

        abort_if($slot === null || $slot->salonMember->salon->status !== Salon::STATUS_ACTIVE, 404);

        try {
            $booking = $bookings->createOnlineBooking($request->user(), $slot);
        } catch (SlotNotAvailableException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => 'slot_unavailable'], 409);
        } catch (InsufficientFundsException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => 'insufficient_funds'], 422);
        }

        $booking->load(['salon', 'salonMember.user']);

        return (new BookingResource($booking))->response()->setStatusCode(201);
    }

    public function cancel(Booking $booking, BookingService $bookings): JsonResponse
    {
        Gate::authorize('cancel', $booking);

        try {
            $booking = $bookings->cancel($booking, BookingService::CANCELLED_BY_CUSTOMER);
        } catch (LogicException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $booking->load(['salon', 'salonMember.user']);

        return (new BookingResource($booking))->response();
    }
}
