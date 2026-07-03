<?php

use App\Http\Controllers\ParcelController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Parcels module routes
|--------------------------------------------------------------------------
|
| All routes here are tenant-scoped (auth:sanctum + tenant middleware).
| The /api prefix is added globally by the framework's withRouting api: setup.
|
*/

Route::middleware(['auth:sanctum', 'tenant'])->group(function () {

    // Standard CRUD (keyed by tracking_code instead of numeric id).
    Route::get('parcels', [ParcelController::class, 'index']);
    Route::post('parcels', [ParcelController::class, 'store']);
    Route::get('parcels/{code}', [ParcelController::class, 'show']);
    Route::put('parcels/{code}', [ParcelController::class, 'update']);
    Route::patch('parcels/{code}', [ParcelController::class, 'update']);
    Route::delete('parcels/{code}', [ParcelController::class, 'destroy']);

    // State-transition action endpoints.
    Route::post('parcels/{code}/receive',  [ParcelController::class, 'receive']);
    Route::post('parcels/{code}/handover', [ParcelController::class, 'handover']);
    Route::post('parcels/{code}/arrive',   [ParcelController::class, 'arrive']);
    Route::post('parcels/{code}/ready',    [ParcelController::class, 'ready']);
    Route::post('parcels/{code}/dispatch', [ParcelController::class, 'dispatch']);

    // Tracking event timeline.
    Route::get('parcels/{code}/events', [ParcelController::class, 'events']);

    // Delivery-fee payment: STK push, or staff recording a till/cash payment.
    Route::post('parcels/{code}/pay/stk', [\App\Http\Controllers\ParcelPaymentController::class, 'stk']);
    Route::post('parcels/{code}/pay/record', [\App\Http\Controllers\ParcelPaymentController::class, 'record']);
});
