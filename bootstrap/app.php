<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Live rider-location channel auth. /broadcasting/auth is guarded by
    // auth:sanctum so only an authenticated, same-tenant user can subscribe
    // to a parcel's private GPS channel (see routes/channels.php).
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['middleware' => ['auth:sanctum']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            // Resolves the authenticated user's provider_id into CurrentProvider.
            'tenant' => \App\Http\Middleware\ResolveProvider::class,
            // Resolves the tenant from the request Host header (pre-auth branding).
            'tenant.host' => \App\Http\Middleware\ResolveTenantFromHost::class,
            // spatie/laravel-permission role gate, e.g. 'role:provider-admin'.
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
        ]);

        // Tenant resolution MUST run before route-model binding so the
        // BelongsToProvider global scope is active while bindings resolve
        // (otherwise cross-tenant ids resolve and leak as 403 instead of 404).
        $middleware->priority([
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            \Illuminate\Auth\Middleware\Authenticate::class,
            \Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
            \Laravel\Sanctum\Http\Middleware\CheckForAnyAbility::class,
            \App\Http\Middleware\ResolveProvider::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \Illuminate\Auth\Middleware\Authorize::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
