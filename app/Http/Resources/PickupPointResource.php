<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * API representation of a PickupPoint.
 */
class PickupPointResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'provider_id'     => $this->provider_id,
            'name'            => $this->name,
            'country'         => $this->country,
            'region'          => $this->region,
            'town'            => $this->town,
            'address'         => $this->address,
            'lat'             => $this->lat,
            'lng'             => $this->lng,
            'contact_phone'   => $this->contact_phone,
            'operating_hours' => $this->operating_hours,
            'status'          => $this->status,
            'created_at'      => $this->created_at?->toISOString(),
            'updated_at'      => $this->updated_at?->toISOString(),
        ];
    }
}
