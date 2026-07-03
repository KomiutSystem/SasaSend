<?php

use App\Http\Controllers\TenantDomainController;
use App\Services\Dns\DnsChecker;
use App\Services\Dns\SystemDnsChecker;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Custom-domain module routes
|--------------------------------------------------------------------------
|
| Self-service flow for a tenant to claim a custom domain and prove ownership
| via a DNS TXT record. All routes are provider-admin only and act solely on
| the authenticated user's own provider.
|
| The DnsChecker default is registered with bindIf() so a test may bind a fake
| BEFORE this file loads and keep it; in production this falls through to the
| real system resolver.
|
*/

app()->bindIf(DnsChecker::class, SystemDnsChecker::class);

Route::middleware(['auth:sanctum', 'tenant', 'role:provider-admin'])
    ->prefix('tenant/domain')
    ->group(function () {
        // POST   /api/tenant/domain        — claim/replace the custom domain
        Route::post('/', [TenantDomainController::class, 'store'])->name('tenant.domain.store');

        // POST   /api/tenant/domain/verify — perform the DNS TXT ownership check
        Route::post('verify', [TenantDomainController::class, 'verify'])->name('tenant.domain.verify');

        // GET    /api/tenant/domain        — current domain + status + records
        Route::get('/', [TenantDomainController::class, 'show'])->name('tenant.domain.show');

        // DELETE /api/tenant/domain        — remove the custom domain
        Route::delete('/', [TenantDomainController::class, 'destroy'])->name('tenant.domain.destroy');
    });
