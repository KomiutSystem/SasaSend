<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public, brand-safe representation of a Provider for the white-label frontend.
 *
 * Exposes ONLY branding/presentation fields a not-yet-authenticated visitor may
 * see. It intentionally omits SMS credentials, internal ids, status, billing,
 * and anything else sensitive.
 *
 * @mixin \App\Models\Provider
 */
class TenantConfigResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            // Brand display name, falling back to the legal/provider name.
            'display_name' => $this->display_name ?? $this->name,
            'logo_url'     => $this->logo_url,
            'brand_color'  => $this->brand_color,
            'theme'        => $this->theme,
            'country'      => $this->country,
            'currency'     => $this->currency,
            'support_phone' => $this->support_phone,
            'subdomain'    => $this->subdomain,
        ];
    }
}
