<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates creating a new provider plus its initial provider-admin user.
 *
 * This is THE onboarding path: customers never self-register — platform
 * staff create each courier here (from the console), including its
 * white-label identity (display_name + subdomain) and its first admin.
 *
 * The admin_* fields are used to create the initial provider-admin user.
 */
class StoreProviderRequest extends FormRequest
{
    /**
     * Subdomains reserved for platform infrastructure / marketing — these may
     * never be claimed by a tenant.
     *
     * @var list<string>
     */
    public const RESERVED_SUBDOMAINS = [
        'www', 'api', 'app', 'admin', 'mail', 'ftp', 'dashboard',
        'static', 'cdn', 'assets', 'support', 'help', 'billing', 'status',
    ];

    public function authorize(): bool
    {
        return $this->user()?->hasRole('super-admin') ?? false;
    }

    public function rules(): array
    {
        return [
            'name'                 => ['required', 'string', 'max:255'],
            // slug may be omitted when a subdomain is given (defaults to it).
            'slug'                 => ['required_without:subdomain', 'string', 'max:255', 'unique:providers,slug', 'alpha_dash'],
            // White-label identity.
            'display_name'         => ['nullable', 'string', 'max:255'],
            'subdomain'            => [
                'nullable', 'string', 'min:3', 'max:40',
                'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/',
                'unique:providers,subdomain',
                Rule::notIn(self::RESERVED_SUBDOMAINS),
            ],
            'support_phone'        => ['nullable', 'string', 'max:30'],
            'brand_color'          => ['nullable', 'string', 'max:9'],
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

    public function messages(): array
    {
        return [
            'subdomain.regex'  => 'The subdomain may only contain lowercase letters, numbers and hyphens.',
            'subdomain.not_in' => 'That subdomain is reserved and cannot be used.',
        ];
    }
}
