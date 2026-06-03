<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\SmsMessage
 */
class SmsMessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                 => $this->id,
            'provider_id'        => $this->provider_id,
            'to'                 => $this->to,
            'body'               => $this->body,
            'gateway_message_id' => $this->gateway_message_id,
            'status'             => $this->status,
            'network_id'         => $this->network_id,
            'cost'               => $this->cost,
            'dlr_status'         => $this->dlr_status,
            'sent_at'            => $this->sent_at?->toISOString(),
            'created_at'         => $this->created_at?->toISOString(),
            'updated_at'         => $this->updated_at?->toISOString(),
        ];
    }
}
