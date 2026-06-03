<?php

use App\Http\Controllers\PickupPointController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Pickup Points module routes
|--------------------------------------------------------------------------
|
| All routes are tenant-scoped: auth:sanctum authenticates the user;
| the `tenant` middleware reads user->provider_id into CurrentProvider so
| the BelongsToProvider global scope auto-filters PickupPoint queries.
|
*/

Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    Route::apiResource('pickup-points', PickupPointController::class);
});
