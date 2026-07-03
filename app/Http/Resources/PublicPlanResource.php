<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public (unauthenticated) representation of a SubscriptionPlan, shown on the
 * self-service signup page.
 *
 * Only brand-safe pricing fields are exposed. Money fields are integer minor
 * units of the plan's currency.
 */
class PublicPlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                 => $this->id,
            'name'               => $this->name,
            'monthly_price'      => $this->monthly_price,
            'currency'           => $this->currency,
            'parcel_quota'       => $this->parcel_quota,
            'overage_unit_price' => $this->overage_unit_price,
            'trial_days'         => $this->trial_days,
        ];
    }
}
