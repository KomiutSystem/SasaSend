<?php

namespace App\Providers;

use App\Support\CurrentProvider;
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
        //
    }
}
