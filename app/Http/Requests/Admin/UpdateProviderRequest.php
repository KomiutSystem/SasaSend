<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates updating an existing provider.
 */
class UpdateProviderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('super-admin') ?? false;
    }

    public function rules(): array
    {
        $providerId = $this->route('provider')?->id;

        return [
            'name'                 => ['sometimes', 'string', 'max:255'],
            'slug'                 => ['sometimes', 'string', 'max:255', 'alpha_dash', Rule::unique('providers', 'slug')->ignore($providerId)],
            'country'              => ['sometimes', 'string', 'size:2'],
            'currency'             => ['sometimes', 'string', 'size:3'],
            'status'               => ['sometimes', 'string', 'in:active,inactive,suspended'],
            'subscription_plan_id' => ['sometimes', 'nullable', 'integer', 'exists:subscription_plans,id'],
            'sms_shortcode'        => ['sometimes', 'nullable', 'string', 'max:20'],
            'sms_partner_id'       => ['sometimes', 'nullable', 'string', 'max:100'],
            'sms_apikey'           => ['sometimes', 'nullable', 'string', 'max:500'],
            'sms_sender'           => ['sometimes', 'nullable', 'string', 'max:11'],
        ];
    }
}
