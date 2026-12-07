<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SalonResource;
use App\Models\AvailabilitySlot;
use App\Models\City;
use App\Models\Salon;
use App\Models\SalonMember;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CatalogController extends Controller
{
    public function cities(): JsonResponse
    {
        return response()->json([
            'data' => City::query()->orderBy('name')->get(['name', 'slug']),
        ]);
    }

    public function salons(Request $request): AnonymousResourceCollection
    {
        $query = Salon::query()
            ->where('status', Salon::STATUS_ACTIVE)
            ->with('city');

        if ($request->filled('city')) {
            $city = (string) $request->query('city');
            $query->whereHas('city', fn ($q) => $q->where('slug', $city));
        }

        return SalonResource::collection($query->orderBy('name')->paginate(20));
    }

    public function salon(Salon $salon): SalonResource
    {
        abort_unless($salon->status === Salon::STATUS_ACTIVE, 404);

        $salon->load([
            'city',
            'members' => fn ($q) => $q
                ->where('is_barber', true)
                ->where('status', 'active')
                ->whereNull('left_at')
                ->with('user:id,name'),
        ]);

        return new SalonResource($salon);
    }

    /**
     * Open, future and unbooked slots of one barber on one local date (the salon's timezone).
     */
    public function slots(Request $request, Salon $salon, SalonMember $member): JsonResponse
    {
        abort_unless(
            $salon->status === Salon::STATUS_ACTIVE
                && $member->is_barber
                && $member->status === 'active'
                && $member->left_at === null,
            404,
        );

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $timezone = $salon->timezone;
        $dayStart = Carbon::createFromFormat('Y-m-d', $data['date'], $timezone)->startOfDay();
        $from = $dayStart->copy()->utc();
        $to = $dayStart->copy()->endOfDay()->utc();

        if ($from->lessThan(now())) {
            $from = now();
        }

        $slots = AvailabilitySlot::query()
            ->where('salon_member_id', $member->id)
            ->where('status', AvailabilitySlot::STATUS_OPEN)
            ->where('starts_at', '>=', $from)
            ->where('starts_at', '<=', $to)
            ->whereDoesntHave('bookings', fn ($q) => $q->active())
            ->orderBy('starts_at')
            ->get();

        return response()->json([
            'data' => $slots->map(fn (AvailabilitySlot $slot) => [
                'id' => $slot->id,
                'starts_at' => $slot->starts_at->copy()->setTimezone($timezone)->toIso8601String(),
                'ends_at' => $slot->ends_at->copy()->setTimezone($timezone)->toIso8601String(),
            ])->values(),
        ]);
    }
}
