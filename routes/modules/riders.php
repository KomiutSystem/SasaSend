<?php

use App\Http\Controllers\RiderController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Riders module routes
|--------------------------------------------------------------------------
|
| All routes are tenant-scoped: auth:sanctum authenticates via Sanctum
| tokens, and the `tenant` middleware resolves the authenticated user's
| provider_id into CurrentProvider for BelongsToProvider scope.
|
*/

Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    Route::apiResource('riders', RiderController::class);
});
