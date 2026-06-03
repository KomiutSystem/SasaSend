<?php

use App\Http\Controllers\BillingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Billing module routes
|--------------------------------------------------------------------------
|
| Provider-scoped billing endpoints. Only provider-admin (and super-admin
| via policy bypass) can access these. All routes require authentication
| and tenant resolution.
|
*/

Route::middleware(['auth:sanctum', 'tenant'])->prefix('billing')->group(function () {
    // GET /api/billing/usage     — list usage meter snapshots
    Route::get('usage', [BillingController::class, 'usage'])->name('billing.usage');

    // GET /api/billing/invoices  — list invoices
    Route::get('invoices', [BillingController::class, 'invoices'])->name('billing.invoices');
});
