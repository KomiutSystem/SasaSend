<?php

use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\PlatformOverviewController;
use App\Http\Controllers\Admin\PlatformTransactionsController;
use App\Http\Controllers\Admin\ProviderController;
use App\Http\Controllers\Admin\SubscriptionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Onboarding / Admin routes (super-admin only)
|--------------------------------------------------------------------------
|
| All routes here are under /api (added by withRouting api:) and protected
| by auth:sanctum + role:super-admin middleware. Super-admins have null
| provider_id so the tenant scope is bypassed — they see all tenants.
|
*/

Route::middleware(['auth:sanctum', 'role:super-admin'])
    ->prefix('admin')
    ->group(function () {

        // Platform console: whole-platform KPIs, alerts and money flow.
        Route::get('overview', [PlatformOverviewController::class, 'show'])
            ->name('admin.overview');
        Route::get('transactions', [PlatformTransactionsController::class, 'index'])
            ->name('admin.transactions');

        // Providers CRUD — creating a provider also creates its initial provider-admin user.
        Route::apiResource('providers', ProviderController::class);

        // Subscription plans CRUD (global; not tenant-scoped).
        Route::apiResource('plans', PlanController::class);

        // Subscriptions — create/list/update (no delete; subscriptions are audit trail).
        Route::apiResource('subscriptions', SubscriptionController::class)->except(['destroy']);
    });
