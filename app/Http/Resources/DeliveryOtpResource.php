<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * API Resource for a DeliveryOtp record.
 *
 * We intentionally NEVER expose code_hash.
 * confirmed_at and attempts are included so callers (e.g. agent UI) can
 * show confirmation status and remaining attempts.
 */
class DeliveryOtpResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'parcel_id'       => $this->parcel_id,
            'recipient_phone' => $this->recipient_phone,
            'expires_at'      => $this->expires_at?->toIso8601String(),
            'confirmed_at'    => $this->confirmed_at?->toIso8601String(),
            'attempts'        => $this->attempts,
            'is_expired'      => $this->isExpired(),
            'is_confirmed'    => $this->isConfirmed(),
        ];
    }
}
