<?php

use App\Http\Controllers\RiderTrackingController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Minimal rider PWA: opened via the delivery_token link (e.g. sent by SMS).
// Uses the browser Geolocation API to stream GPS to the public ping endpoint.
Route::get('/rider/{token}', [RiderTrackingController::class, 'riderPage']);
