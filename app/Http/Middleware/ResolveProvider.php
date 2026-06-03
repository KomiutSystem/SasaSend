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
 * A user with a null provider_id (platform super-admin) leaves CurrentProvider
 * unset, so the global scope is bypassed and they can operate across tenants.
 */
class ResolveProvider
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null) {
            app(CurrentProvider::class)->set($user->provider_id);
        }

        return $next($request);
    }
}
