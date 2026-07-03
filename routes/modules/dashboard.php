<?php

use App\Http\Controllers\AdminDashboardController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Dashboard module routes
|--------------------------------------------------------------------------
|
| Aggregates for the provider-admin dashboard: tenant-wide revenue,
| parcels, per-branch takings and staff headcount. Managers do NOT get
| this — their world is scoped to their own branch (tills/till-payments).
|
*/

Route::middleware(['auth:sanctum', 'tenant', 'role:provider-admin'])->group(function () {
    Route::get('dashboard/admin', [AdminDashboardController::class, 'summary'])
        ->name('dashboard.admin');
});
