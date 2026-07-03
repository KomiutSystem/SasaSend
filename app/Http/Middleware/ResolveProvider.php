<?php

namespace App\Http\Middleware;

use App\Support\CurrentProvider;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the active tenant from the authenticated user and binds it into the
 * CurrentProvider singleton, which the BelongsToProvider global scope reads.
 *
 * Registered as the 'tenant' middleware alias. Place it AFTER 'auth:sanctum':
 *
 *     Route::middleware(['auth:sanctum', 'tenant'])->group(...)
 *
 * Tenant binding is driven by provider_id, but the cross-tenant BYPASS requires
 * the 'super-admin' role — not merely a null provider_id. A user with a non-null
 * provider_id is bound to that tenant. A super-admin (null provider_id + role)
 * leaves CurrentProvider unset, so the global scope is bypassed and they can
 * operate across tenants. Any other user with a null provider_id is treated as
 * an orphaned/invalid account and rejected, so a former tenant user can never
 * silently gain an unscoped, cross-tenant view.
 */
class ResolveProvider
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null) {
            if ($user->provider_id !== null) {
                // Tenant context: scope all queries to this provider.
                app(CurrentProvider::class)->set($user->provider_id);
            } elseif (! $user->hasRole('super-admin')) {
                // Null provider_id without the super-admin role is an orphaned
                // account (e.g. a former tenant user). Never let it fall through
                // as an unscoped, cross-tenant bypass.
                abort(403, 'Account is not associated with a provider.');
            }
            // else: legitimate super-admin — leave CurrentProvider unset (bypass).
        }

        return $next($request);
    }
}
