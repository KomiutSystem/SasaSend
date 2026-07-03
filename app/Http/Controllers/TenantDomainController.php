<?php

namespace App\Http\Controllers;

use App\Http\Requests\Tenant\SetCustomDomainRequest;
use App\Models\Provider;
use App\Services\Dns\DnsChecker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Self-service custom-domain claim + ownership-proof flow for a tenant.
 *
 * All routes live under ['auth:sanctum', 'tenant', 'role:provider-admin'] and
 * operate ONLY on the authenticated user's own provider. The flow:
 *
 *   1. store   — the tenant claims a domain. We store it (unverified) and mint
 *                a fresh verification token. The response tells the tenant the
 *                CNAME target and the TXT record to publish.
 *   2. verify  — we read the TXT records the tenant published and, if the token
 *                is present, mark custom_domain_verified_at = now().
 *   3. show    — current domain + verification status + the records to publish.
 *   4. destroy — drop the domain, token and verification state.
 *
 * Only a VERIFIED custom_domain resolves a tenant in ResolveTenantFromHost, so
 * an unproven claim can never hijack host resolution.
 */
class TenantDomainController extends Controller
{
    /**
     * The DNS label we prefix to the custom domain for the TXT proof record,
     * e.g. "_sasasend-verify.track.acme.co.ke".
     */
    public const VERIFY_LABEL = '_sasasend-verify';

    public function __construct(
        protected DnsChecker $dns,
    ) {
    }

    /**
     * POST /tenant/domain
     *
     * Claim/replace the custom domain. Resets verification and mints a fresh
     * token, so a re-claim always requires re-proving ownership.
     */
    public function store(SetCustomDomainRequest $request): JsonResponse
    {
        $provider = $this->provider($request);

        $provider->forceFill([
            'custom_domain'                    => $request->validated('custom_domain'),
            'custom_domain_verification_token' => Str::random(40),
            'custom_domain_verified_at'        => null,
        ])->save();

        return response()->json($this->payload($provider), 201);
    }

    /**
     * POST /tenant/domain/verify
     *
     * Read the published TXT records and, if the expected token is present,
     * mark the domain verified. Idempotent: an already-verified domain returns
     * verified=true without re-checking DNS.
     */
    public function verify(Request $request): JsonResponse
    {
        $provider = $this->provider($request);

        if ($provider->custom_domain === null) {
            return response()->json([
                'message' => 'No custom domain has been claimed for this tenant.',
            ], 422);
        }

        if ($provider->customDomainVerified()) {
            return response()->json($this->payload($provider));
        }

        $token   = (string) $provider->custom_domain_verification_token;
        $records = $this->dns->txtRecords($this->verificationHost($provider));

        if ($token === '' || ! in_array($token, $records, true)) {
            return response()->json([
                'message' => 'Verification TXT record not found. Publish the record shown below, '
                    .'allow time for DNS to propagate, then try again.',
                'verified' => false,
            ] + $this->payload($provider), 422);
        }

        $provider->forceFill(['custom_domain_verified_at' => now()])->save();

        return response()->json($this->payload($provider));
    }

    /**
     * GET /tenant/domain
     *
     * Current domain, verification status, and the records to publish.
     */
    public function show(Request $request): JsonResponse
    {
        return response()->json($this->payload($this->provider($request)));
    }

    /**
     * DELETE /tenant/domain
     *
     * Remove the custom domain and all verification state.
     */
    public function destroy(Request $request): JsonResponse
    {
        $provider = $this->provider($request);

        $provider->forceFill([
            'custom_domain'                    => null,
            'custom_domain_verification_token' => null,
            'custom_domain_verified_at'        => null,
        ])->save();

        return response()->json(['message' => 'Custom domain removed.']);
    }

    /**
     * The authenticated user's provider (the only tenant these actions touch).
     */
    protected function provider(Request $request): Provider
    {
        /** @var Provider $provider */
        $provider = $request->user()->provider()->firstOrFail();

        return $provider;
    }

    /**
     * The host whose TXT records carry the ownership proof.
     */
    protected function verificationHost(Provider $provider): string
    {
        return self::VERIFY_LABEL.'.'.$provider->custom_domain;
    }

    /**
     * The CNAME target the tenant points their custom domain at — their
     * platform subdomain host, "<subdomain>.<platform_domain>".
     */
    protected function cnameTarget(Provider $provider): string
    {
        return $provider->subdomain.'.'.config('tenancy.platform_domain');
    }

    /**
     * The standard response body describing the domain + the records to publish.
     *
     * @return array<string, mixed>
     */
    protected function payload(Provider $provider): array
    {
        $domain = $provider->custom_domain;

        return [
            'custom_domain' => $domain,
            'verified'      => $provider->customDomainVerified(),
            'verified_at'   => optional($provider->custom_domain_verified_at)->toIso8601String(),
            'dns' => $domain === null ? null : [
                'cname' => [
                    'name'  => $domain,
                    'type'  => 'CNAME',
                    'value' => $this->cnameTarget($provider),
                ],
                'txt' => [
                    'name'  => $this->verificationHost($provider),
                    'type'  => 'TXT',
                    'value' => (string) $provider->custom_domain_verification_token,
                ],
            ],
        ];
    }
}
