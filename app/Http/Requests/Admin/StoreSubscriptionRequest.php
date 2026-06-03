<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates creating a new subscription for a provider.
 */
class StoreSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('super-admin') ?? false;
    }

    public function rules(): array
    {
        return [
            'provider_id'          => ['required', 'integer', 'exists:providers,id'],
            'subscription_plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'period_start'         => ['required', 'date'],
            'period_end'           => ['required', 'date', 'after:period_start'],
            'status'               => ['sometimes', 'string', 'in:active,cancelled,expired'],
        ];
    }
}
