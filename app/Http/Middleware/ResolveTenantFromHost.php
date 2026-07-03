<?php

namespace App\Http\Middleware;

use App\Models\Provider;
use App\Support\CurrentProvider;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the active tenant (provider) from the request Host header, BEFORE
 * any authentication, so a public/unauthenticated caller can be told which
 * brand it is talking to (e.g. the white-label frontend's brand bootstrap).
 *
 * Registered as the 'tenant.host' middleware alias.
 *
 * Resolution order, given the Host (port stripped):
 *   (a) a provider whose custom_domain exactly equals the host AND whose
 *       custom_domain has been VERIFIED (custom_domain_verified_at is set) — a
 *       merely-claimed but unproven domain must not resolve a tenant;
 *   (b) else, if the host is "<label>.<platform_domain>" where <label> is a
 *       single segment (not the apex and not "www"/"api"), a provider whose
 *       subdomain equals <label>;
 *   (c) else, no tenant — abort 404.
 *
 * On success the provider is stashed on the request (attributes 'tenant') and
 * bound into the CurrentProvider singleton, mirroring ResolveProvider, so the
 * BelongsToProvider global scope is active for the rest of the request.
 *
 * Provider is NOT BelongsToProvider-scoped, so a plain Eloquent query is safe.
 */
class ResolveTenantFromHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = $this->stripPort($request->getHost());

        $provider = $this->resolve($host);

        // Explicit ?tenant= fallback. The white-label frontend and the API run
        // on DIFFERENT hosts (nicco.sasasend.app / niccomoversparcels.co.ke vs
        // the API origin), so the browser's fetch never carries the tenant's
        // Host header — the frontend names its tenant explicitly instead.
        // Matches a subdomain label or a VERIFIED custom domain. This resolves
        // public branding only; parcel lookups remain capability-guarded by
        // their unguessable tracking codes.
        if ($provider === null && $request->query('tenant')) {
            $needle = strtolower((string) $request->query('tenant'));

            $provider = Provider::query()
                ->where('subdomain', $needle)
                ->orWhere(fn ($q) => $q
                    ->where('custom_domain', $needle)
                    ->whereNotNull('custom_domain_verified_at'))
                ->first();
        }

        if ($provider === null) {
            abort(404, 'Unknown tenant for host: '.$host);
        }

        $request->attributes->set('tenant', $provider);
        app(CurrentProvider::class)->set($provider->id);

        return $next($request);
    }

    /**
     * Resolve the provider for a bare host name, or null when none matches.
     */
    protected function resolve(string $host): ?Provider
    {
        // (a) Exact custom domain match — but ONLY for a verified domain. An
        // unverified (claimed-but-unproven) custom_domain must not resolve a
        // tenant, so an attacker cannot claim a domain they don't control and
        // have it serve another brand's frontend before proving ownership.
        $provider = Provider::query()
            ->where('custom_domain', $host)
            ->whereNotNull('custom_domain_verified_at')
            ->first();

        if ($provider !== null) {
            return $provider;
        }

        // (b) "<label>.<platform_domain>" subdomain match.
        $label = $this->subdomainLabel($host);

        if ($label !== null) {
            return Provider::query()
                ->where('subdomain', $label)
                ->first();
        }

        // (c) No tenant.
        return null;
    }

    /**
     * Extract the tenant subdomain label from a host of the form
     * "<label>.<platform_domain>", or null when the host is not a single-label
     * subdomain of the platform domain (apex, deeper nesting, or reserved
     * "www"/"api" labels all return null).
     */
    protected function subdomainLabel(string $host): ?string
    {
        $platformDomain = config('tenancy.platform_domain');

        $suffix = '.'.$platformDomain;

        if (! str_ends_with($host, $suffix)) {
            return null;
        }

        $label = substr($host, 0, -strlen($suffix));

        // Must be a single, non-empty segment (no further dots).
        if ($label === '' || str_contains($label, '.')) {
            return null;
        }

        // Reserved labels are not tenants.
        if (in_array($label, ['www', 'api'], true)) {
            return null;
        }

        return $label;
    }

    /**
     * Strip a trailing ":port" from a host, if present.
     */
    protected function stripPort(string $host): string
    {
        $colon = strpos($host, ':');

        return $colon === false ? $host : substr($host, 0, $colon);
    }
}
