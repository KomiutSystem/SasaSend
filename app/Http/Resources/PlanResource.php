<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * API representation of a SubscriptionPlan.
 *
 * All money fields are integer minor units of the plan's currency.
 */
class PlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                  => $this->id,
            'name'                => $this->name,
            'monthly_price'       => $this->monthly_price,
            'currency'            => $this->currency,
            'parcel_quota'        => $this->parcel_quota,
            'overage_unit_price'  => $this->overage_unit_price,
            'created_at'          => $this->created_at?->toIso8601String(),
            'updated_at'          => $this->updated_at?->toIso8601String(),
        ];
    }
}
