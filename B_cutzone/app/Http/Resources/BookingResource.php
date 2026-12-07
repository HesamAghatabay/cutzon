<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Booking
 */
class BookingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $timezone = $this->salon->timezone;

        return [
            'public_id' => $this->public_id,
            'status' => $this->status,
            'source' => $this->source,
            'starts_at' => $this->starts_at->copy()->setTimezone($timezone)->toIso8601String(),
            'ends_at' => $this->ends_at->copy()->setTimezone($timezone)->toIso8601String(),
            'free_cancel_until' => $this->free_cancel_until?->copy()->setTimezone($timezone)->toIso8601String(),
            'commission_amount' => $this->commission_amount,
            'penalty_amount' => $this->penalty_amount,
            'salon' => [
                'name' => $this->salon->name,
                'slug' => $this->salon->slug,
            ],
            'barber' => [
                'name' => $this->salonMember->user?->name,
            ],
        ];
    }
}
