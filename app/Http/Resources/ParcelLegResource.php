<?php

namespace App\Http\Resources;

use App\Models\ParcelLeg;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * API resource for ParcelLeg.
 *
 * @mixin ParcelLeg
 */
class ParcelLegResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'                    => $this->id,
            'parcel_id'             => $this->parcel_id,
            'provider_id'           => $this->provider_id,
            'sequence'              => $this->sequence,
            'leg_type'              => $this->leg_type->value,
            'from_pickup_point_id'  => $this->from_pickup_point_id,
            'to_pickup_point_id'    => $this->to_pickup_point_id,
            'from_label'            => $this->from_label,
            'to_label'              => $this->to_label,
            'carrier_reference'     => $this->carrier_reference,
            'status'                => $this->status->value,
            'created_at'            => $this->created_at?->toISOString(),
            'updated_at'            => $this->updated_at?->toISOString(),
        ];
    }
}
