<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\TillPayment
 */
class TillPaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'till_id'     => $this->till_id,
            'branch_id'   => $this->branch_id,
            'till'        => $this->whenLoaded('till', fn () => $this->till === null ? null : [
                'id'          => $this->till->id,
                'name'        => $this->till->name,
                'till_number' => $this->till->till_number,
            ]),
            'branch'      => $this->whenLoaded('branch', fn () => $this->branch === null ? null : [
                'id'   => $this->branch->id,
                'name' => $this->branch->name,
            ]),
            // Present on platform-console listings (cross-tenant view).
            'provider'    => $this->whenLoaded('provider', fn () => $this->provider === null ? null : [
                'id'   => $this->provider->id,
                'name' => $this->provider->display_name ?: $this->provider->name,
            ]),
            'trans_id'    => $this->trans_id,
            'amount'      => $this->amount,
            'msisdn'      => $this->msisdn,
            'payer_name'  => $this->payer_name,
            'bill_ref'    => $this->bill_ref,
            'paid_at'     => $this->paid_at?->toISOString(),
            'created_at'  => $this->created_at?->toISOString(),
        ];
    }
}
