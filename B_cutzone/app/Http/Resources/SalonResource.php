<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Salon
 */
class SalonResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'timezone' => $this->timezone,
            'city' => $this->whenLoaded('city', fn () => [
                'name' => $this->city->name,
                'slug' => $this->city->slug,
            ]),
            'barbers' => $this->whenLoaded('members', fn () => $this->members->map(fn ($member) => [
                'id' => $member->id,
                'name' => $member->user?->name,
                'free_cancel_hours' => $member->free_cancel_hours,
            ])->values()),
        ];
    }
}
