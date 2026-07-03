<?php

use App\Http\Controllers\PublicPlanController;
use App\Http\Controllers\PublicTrackingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public module routes — no authentication required
|--------------------------------------------------------------------------
|
| These routes are intentionally left without auth:sanctum or tenant
| middleware. They are safe for unauthenticated callers (tracking lookups).
| All responses are scrubbed of PII by their respective API Resources.
|
*/

Route::get('track/{code}', [PublicTrackingController::class, 'show'])
    ->middleware('throttle:public-tracking');

// Public subscription-plan listing (read-only). Consumed by the platform
// console's customer-onboarding form; IP-throttled to guard against scraping.
Route::get('plans', [PublicPlanController::class, 'index'])
    ->middleware('throttle:public-tracking');
