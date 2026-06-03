<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates creating a new provider plus its initial provider-admin user.
 *
 * The admin_* fields are used to create the initial provider-admin user.
 */
class StoreProviderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('super-admin') ?? false;
    }

    public function rules(): array
    {
        return [
            'name'                 => ['required', 'string', 'max:255'],
            'slug'                 => ['required', 'string', 'max:255', 'unique:providers,slug', 'alpha_dash'],
            'country'              => ['required', 'string', 'size:2'],
            'currency'             => ['required', 'string', 'size:3'],
            'status'               => ['sometimes', 'string', 'in:active,inactive,suspended'],
            'subscription_plan_id' => ['nullable', 'integer', 'exists:subscription_plans,id'],
            'sms_shortcode'        => ['nullable', 'string', 'max:20'],
            'sms_partner_id'       => ['nullable', 'string', 'max:100'],
            'sms_apikey'           => ['nullable', 'string', 'max:500'],
            'sms_sender'           => ['nullable', 'string', 'max:11'],
            // Initial provider-admin user
            'admin_name'           => ['required', 'string', 'max:255'],
            'admin_email'          => ['required', 'email', 'unique:users,email'],
            'admin_password'       => ['required', 'string', 'min:8'],
        ];
    }
}
