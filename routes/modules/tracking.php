<?php

use App\Http\Controllers\RiderTrackingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Real-time rider tracking module routes (spec §11)
|--------------------------------------------------------------------------
|
| The /api prefix is added globally by the framework's api routing.
|
| - assign-rider is tenant-scoped (provider staff).
| - rider/{token}/location and track/{code}/location are PUBLIC: the token /
|   tracking code is itself the capability. They carry no auth/tenant
|   middleware. Privacy is enforced in the controller (only while
|   out_for_delivery; payload carries no rider PII).
|
*/

// Provider staff: assign a rider and mint a delivery token.
Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    Route::post('parcels/{code}/assign-rider', [RiderTrackingController::class, 'assign']);
});

// Rider PWA posts GPS pings using the opaque delivery token (no login).
// Throttled per-token (named limiter) so riders sharing a carrier IP don't
// starve each other's budget.
Route::post('rider/{token}/location', [RiderTrackingController::class, 'pushLocation'])
    ->middleware('throttle:rider-ping');

// Public: latest known position for a tracking code (poll fallback / initial map center).
Route::get('track/{code}/location', [RiderTrackingController::class, 'latestLocation'])
    ->middleware('throttle:public-tracking');
