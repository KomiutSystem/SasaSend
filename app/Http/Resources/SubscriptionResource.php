<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * API representation of a Subscription.
 */
class SubscriptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                   => $this->id,
            'provider_id'          => $this->provider_id,
            'subscription_plan_id' => $this->subscription_plan_id,
            'plan'                 => $this->whenLoaded(
                'subscriptionPlan',
                fn () => new PlanResource($this->subscriptionPlan)
            ),
            'period_start'         => $this->period_start?->toDateString(),
            'period_end'           => $this->period_end?->toDateString(),
            'status'               => $this->status,
            'created_at'           => $this->created_at?->toIso8601String(),
            'updated_at'           => $this->updated_at?->toIso8601String(),
        ];
    }
}
