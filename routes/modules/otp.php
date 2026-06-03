<?php

use App\Http\Controllers\OtpController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| OTP + Delivery Confirmation module routes
|--------------------------------------------------------------------------
|
| POST /api/parcels/{code}/otp     — issue a new OTP and SMS the recipient
| POST /api/parcels/{code}/confirm — verify the OTP and confirm delivery
|
| Both routes are tenant-scoped:
|   auth:sanctum  authenticates the caller (agent, rider, provider-admin)
|   tenant        resolves user->provider_id into CurrentProvider so the
|                 BelongsToProvider global scope auto-filters Parcel queries
|
| Authorization is checked inside the controller via DeliveryOtpPolicy.
|
*/

Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    Route::post('parcels/{code}/otp', [OtpController::class, 'issue'])
        ->name('parcels.otp.issue');

    Route::post('parcels/{code}/confirm', [OtpController::class, 'confirm'])
        ->name('parcels.otp.confirm');
});
