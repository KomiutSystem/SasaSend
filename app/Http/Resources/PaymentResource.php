<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * API representation of a Payment.
 *
 * amount is in integer minor units (currency indicates the ISO-4217 code).
 * The raw gateway payload is intentionally NOT exposed.
 */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'                  => $this->id,
            'provider_id'         => $this->provider_id,
            'invoice_id'          => $this->invoice_id,
            'amount'              => $this->amount,
            'currency'            => $this->currency,
            'phone'               => $this->phone,
            'gateway'             => $this->gateway,
            'status'              => $this->status,
            'gateway_ref'         => $this->gateway_ref,
            'merchant_request_id' => $this->merchant_request_id,
            'mpesa_receipt'       => $this->mpesa_receipt,
            'created_at'          => $this->created_at?->toISOString(),
            'updated_at'          => $this->updated_at?->toISOString(),
        ];
    }
}
