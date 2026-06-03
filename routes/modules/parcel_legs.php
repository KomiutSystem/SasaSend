<?php

use App\Http\Controllers\ParcelLegController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Parcel Legs module routes
|--------------------------------------------------------------------------
|
| Nested under a parcel (identified by tracking_code).
| All routes require Sanctum auth + tenant middleware (provider isolation).
|
| Prefix:  /api  (added globally by withRouting api:)
| Pattern: /parcels/{code}/legs[/{leg}]
|
*/

Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    Route::get(
        'parcels/{code}/legs',
        [ParcelLegController::class, 'index']
    )->name('parcels.legs.index');

    Route::post(
        'parcels/{code}/legs',
        [ParcelLegController::class, 'store']
    )->name('parcels.legs.store');

    Route::get(
        'parcels/{code}/legs/{leg}',
        [ParcelLegController::class, 'show']
    )->name('parcels.legs.show');

    Route::patch(
        'parcels/{code}/legs/{leg}',
        [ParcelLegController::class, 'update']
    )->name('parcels.legs.update');

    Route::delete(
        'parcels/{code}/legs/{leg}',
        [ParcelLegController::class, 'destroy']
    )->name('parcels.legs.destroy');
});
