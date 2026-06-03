<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public-safe tracking event resource.
 *
 * Intentionally omits actor_type/actor_id (internal actor identity) and
 * any fields that would expose PII or internal structure.
 */
class PublicTrackingEventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'type'        => $this->type,
            'location'    => $this->location,
            'note'        => $this->note,
            'occurred_at' => $this->occurred_at?->toIso8601String(),
        ];
    }
}
