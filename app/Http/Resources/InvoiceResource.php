<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * API representation of a provider Invoice.
 *
 * All monetary amounts are returned in integer minor units (e.g. cents) so
 * the client is responsible for display formatting. The currency field
 * indicates the ISO-4217 code.
 */
class InvoiceResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'                  => $this->id,
            'provider_id'         => $this->provider_id,
            'period'              => $this->period,
            'subscription_amount' => $this->subscription_amount,
            'overage_amount'      => $this->overage_amount,
            'total'               => $this->total,
            'currency'            => $this->currency,
            'status'              => $this->status,
            'created_at'          => $this->created_at?->toISOString(),
            'updated_at'          => $this->updated_at?->toISOString(),
        ];
    }
}
