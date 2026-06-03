<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public-safe parcel tracking resource.
 *
 * Intentionally omits sender/recipient phones and any internal IDs that
 * would leak PII. Names are masked (first initial + asterisks).
 */
class TrackingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'tracking_code'  => $this->tracking_code,
            'state'          => $this->state?->value,
            'state_label'    => $this->state?->label(),
            'delivery_type'  => $this->delivery_type,

            // Masked names — first character + asterisks; no phones.
            'sender_name'    => $this->maskName($this->sender_name),
            'recipient_name' => $this->maskName($this->recipient_name),

            'created_at'     => $this->created_at?->toIso8601String(),
            'updated_at'     => $this->updated_at?->toIso8601String(),

            // Timeline of tracking events (append-only chain of custody).
            'events'         => PublicTrackingEventResource::collection(
                $this->whenLoaded('trackingEvents')
            ),
        ];
    }

    /**
     * Mask a name to its first character followed by asterisks.
     *
     * Examples:
     *   "John Doe"   -> "J*** D**"
     *   "Alice"      -> "A****"
     *   null         -> null
     */
    private function maskName(?string $name): ?string
    {
        if ($name === null || $name === '') {
            return $name;
        }

        return implode(' ', array_map(
            static fn (string $word): string =>
                mb_strlen($word) <= 1
                    ? $word
                    : mb_substr($word, 0, 1) . str_repeat('*', mb_strlen($word) - 1),
            explode(' ', $name)
        ));
    }
}
