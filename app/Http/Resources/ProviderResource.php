<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * API representation of a Provider.
 *
 * sms_apikey is intentionally excluded (hidden on the model / sensitive).
 */
class ProviderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                   => $this->id,
            'name'                 => $this->name,
            'slug'                 => $this->slug,
            'display_name'         => $this->display_name,
            'subdomain'            => $this->subdomain,
            'support_phone'        => $this->support_phone,
            'country'              => $this->country,
            'currency'             => $this->currency,
            'status'               => $this->status,
            'subscription_plan_id' => $this->subscription_plan_id,
            'subscription_plan'    => $this->whenLoaded(
                'subscriptionPlan',
                fn () => new PlanResource($this->subscriptionPlan)
            ),
            'sms_shortcode'        => $this->sms_shortcode,
            'sms_partner_id'       => $this->sms_partner_id,
            'sms_sender'           => $this->sms_sender,
            'created_at'           => $this->created_at?->toIso8601String(),
            'updated_at'           => $this->updated_at?->toIso8601String(),
        ];
    }
}
