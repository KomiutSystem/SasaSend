<?php

use App\Http\Controllers\TenantConfigController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Tenant module routes — public, host-resolved branding
|--------------------------------------------------------------------------
|
| Resolves the provider from the request Host header (the 'tenant.host'
| middleware) and returns its public branding so the white-label frontend
| can render the right brand BEFORE any user authenticates. No auth:sanctum.
| An unknown host / apex / unknown subdomain yields a 404 from the middleware.
|
*/

Route::middleware(['tenant.host', 'throttle:60,1'])
    ->get('/tenant/config', [TenantConfigController::class, 'show']);
