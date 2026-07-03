<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'email'       => $this->email,
            'phone'       => $this->phone,
            'provider_id' => $this->provider_id,
            'branch_id'   => $this->branch_id,
            'branch'      => $this->whenLoaded('branch', fn () => [
                'id'   => $this->branch->id,
                'name' => $this->branch->name,
                'code' => $this->branch->code,
            ]),
            'status'      => $this->status,
            // The tenant's brand, so the frontend can dress itself for
            // whoever is signed in (white-label identity survives refresh).
            'provider'    => $this->whenLoaded('provider', fn () => $this->provider === null ? null : [
                'id'           => $this->provider->id,
                'display_name' => $this->provider->brandName(),
                'subdomain'    => $this->provider->subdomain,
                'logo_url'     => $this->provider->logo_url,
                'brand_color'  => $this->provider->brand_color,
                'theme'        => $this->provider->theme,
            ]),
            'roles'       => $this->getRoleNames(),
            'created_at'  => $this->created_at?->toISOString(),
            'updated_at'  => $this->updated_at?->toISOString(),
        ];
    }
}
