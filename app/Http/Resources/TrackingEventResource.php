<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrackingEventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'parcel_id'   => $this->parcel_id,
            'type'        => $this->type,
            'actor_type'  => $this->actor_type,
            'actor_id'    => $this->actor_id,
            'location'    => $this->location,
            'note'        => $this->note,
            'occurred_at' => $this->occurred_at?->toIso8601String(),
            'created_at'  => $this->created_at?->toIso8601String(),
        ];
    }
}
