<?php

namespace App\Providers;

use App\Support\CurrentProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The active tenant for the current request/console context.
        // Populated by the ResolveProvider ('tenant') middleware; read by the
        // BelongsToProvider global scope.
        $this->app->singleton(CurrentProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Login: throttle password guessing per (email, IP) pair so a single
        // attacker IP cannot brute-force, and a distributed attack still can't
        // hammer one account. 6 attempts/minute.
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(6)
                ->by(strtolower((string) $request->input('email')).'|'.$request->ip());
        });

        // Public (unauthenticated) tracking lookups: cap enumeration of
        // tracking codes / locations per IP. 30 requests/minute.
        RateLimiter::for('public-tracking', function (Request $request) {
            return Limit::perMinute(30)->by($request->ip());
        });

        // Rider GPS pings: key by the opaque delivery token so each rider has
        // their own budget (riders behind one carrier NAT/IP don't starve each
        // other). Falls back to IP if no token is present. 60 pings/minute.
        RateLimiter::for('rider-ping', function (Request $request) {
            return Limit::perMinute(60)->by($request->route('token') ?? $request->ip());
        });
    }
}
