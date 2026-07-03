<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Auth + Users module routes
|--------------------------------------------------------------------------
|
| login is public (no auth guard needed).
| logout and /me require auth:sanctum.
| /users/* require auth:sanctum + tenant + role:provider-admin.
|
*/

// Public: login does not require an existing token.
// Throttled per (email, IP) to slow password brute-forcing.
Route::post('/auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:login');

// Authenticated: logout and profile.
Route::middleware(['auth:sanctum'])->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
});

// Provider-scoped user management (tenant middleware resolves the provider from the authed user).
Route::middleware(['auth:sanctum', 'tenant', 'role:provider-admin'])->group(function () {
    Route::apiResource('users', UserController::class);
});
