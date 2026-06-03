<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates updating an existing subscription.
 */
class UpdateSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('super-admin') ?? false;
    }

    public function rules(): array
    {
        return [
            'subscription_plan_id' => ['sometimes', 'integer', 'exists:subscription_plans,id'],
            'period_start'         => ['sometimes', 'date'],
            'period_end'           => ['sometimes', 'date', 'after:period_start'],
            'status'               => ['sometimes', 'string', 'in:active,cancelled,expired'],
        ];
    }
}
