<?php

use App\Http\Controllers\BranchController;
use App\Http\Controllers\TillController;
use App\Http\Controllers\TillPaymentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Branches / Tills / Till payments module routes
|--------------------------------------------------------------------------
|
| Branches:      provider-admin only — the org structure is HR's job.
| Tills:         provider-admin (any branch) + manager (own branch only;
|                scoping enforced in TillController).
| Till payments: provider-admin (all, filterable) + manager (own branch
|                only; hard-scoped in TillPaymentController).
|
*/

Route::middleware(['auth:sanctum', 'tenant', 'role:provider-admin'])->group(function () {
    Route::apiResource('branches', BranchController::class);
});

Route::middleware(['auth:sanctum', 'tenant', 'role:provider-admin|manager'])->group(function () {
    Route::apiResource('tills', TillController::class)->except(['show']);

    Route::get('till-payments', [TillPaymentController::class, 'index'])
        ->name('till-payments.index');
});
