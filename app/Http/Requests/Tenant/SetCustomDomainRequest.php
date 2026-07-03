<?php

namespace App\Http\Requests\Tenant;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates a tenant claiming a custom domain for their branded frontend.
 *
 * The acting user must be the provider-admin of the provider the domain is
 * being attached to (the route group already enforces the role; we re-scope
 * the uniqueness check so a provider may re-submit its own current domain).
 *
 * Rules:
 *   - custom_domain is a bare, lowercase hostname (labels + dots), no scheme,
 *     path, port, userinfo or query — just "track.acme.co.ke".
 *   - it is not already claimed by a DIFFERENT provider.
 *   - it is not a "<label>.<platform_domain>" host: that is a platform
 *     subdomain and is served via the subdomain path, not a custom domain.
 */
class SetCustomDomainRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('provider-admin') ?? false;
    }

    public function rules(): array
    {
        $providerId = $this->user()?->provider_id;

        return [
            'custom_domain' => [
                'required',
                'string',
                'max:253',
                // Lowercase DNS hostname: dot-separated labels, each 1-63 chars
                // of a-z/0-9/hyphen (not leading/trailing hyphen), at least two
                // labels (a TLD is required), no scheme/path/port.
                'regex:/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/',
                Rule::unique('providers', 'custom_domain')->ignore($providerId),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'custom_domain.regex'  => 'The custom domain must be a bare lowercase hostname like "track.acme.co.ke" (no http://, path or port).',
            'custom_domain.unique' => 'That domain is already in use by another tenant.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $domain = strtolower((string) $this->input('custom_domain'));

            $platformDomain = strtolower((string) config('tenancy.platform_domain'));

            // Reject the platform apex itself and any "<label>.<platform_domain>"
            // host — those are served via the subdomain path, not custom domains.
            if ($domain === $platformDomain || str_ends_with($domain, '.'.$platformDomain)) {
                $v->errors()->add(
                    'custom_domain',
                    'A '.$platformDomain.' host is a platform subdomain, not a custom domain. Use your subdomain instead.',
                );
            }
        });
    }

    /**
     * Normalise the submitted domain to lowercase before validation runs.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('custom_domain') && is_string($this->input('custom_domain'))) {
            $this->merge([
                'custom_domain' => strtolower(trim($this->input('custom_domain'))),
            ]);
        }
    }
}
