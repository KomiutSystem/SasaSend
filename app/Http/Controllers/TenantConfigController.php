<?php

namespace App\Http\Controllers;

use App\Http\Resources\TenantConfigResource;
use App\Models\Provider;
use Illuminate\Http\Request;

/**
 * Public tenant branding configuration — no authentication required.
 *
 * The provider is resolved from the request Host header by the 'tenant.host'
 * middleware (ResolveTenantFromHost) and stashed on the request. This endpoint
 * lets the white-label frontend resolve "which brand am I?" before any user
 * logs in. Only brand-safe fields are returned (see TenantConfigResource).
 */
class TenantConfigController extends Controller
{
    /**
     * GET /tenant/config
     *
     * Returns the public branding for the provider resolved from the Host.
     *
     * @return TenantConfigResource
     */
    public function show(Request $request): TenantConfigResource
    {
        /** @var Provider $provider */
        $provider = $request->attributes->get('tenant');

        return new TenantConfigResource($provider);
    }
}
