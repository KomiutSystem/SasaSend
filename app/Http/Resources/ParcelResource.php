<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ParcelResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                          => $this->id,
            'tracking_code'               => $this->tracking_code,
            'sender_name'                 => $this->sender_name,
            'sender_phone'                => $this->sender_phone,
            'recipient_name'              => $this->recipient_name,
            'recipient_phone'             => $this->recipient_phone,
            'origin_pickup_point_id'      => $this->origin_pickup_point_id,
            'delivery_type'               => $this->delivery_type,
            'destination_pickup_point_id' => $this->destination_pickup_point_id,
            'destination_address'         => $this->destination_address,
            'declared_value'              => $this->declared_value,
            'delivery_fee'                => $this->delivery_fee,
            'payment_status'              => $this->payment_status,
            'payment_method'              => $this->payment_method,
            'payment_ref'                 => $this->payment_ref,
            'paid_at'                     => $this->paid_at?->toIso8601String(),
            'state'                       => $this->state?->value,
            'state_label'                 => $this->state?->label(),
            'current_holder_type'         => $this->current_holder_type,
            'current_holder_id'           => $this->current_holder_id,
            'provider_id'                 => $this->provider_id,
            'created_at'                  => $this->created_at?->toIso8601String(),
            'updated_at'                  => $this->updated_at?->toIso8601String(),
        ];
    }
}
