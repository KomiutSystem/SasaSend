<?php

use App\Http\Controllers\StaffController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Staff module routes (HR)
|--------------------------------------------------------------------------
|
| Provider-admin only: the hire/fire surface for branch managers, agents
| and riders. Tenant-scoped — an admin only ever sees their own roster.
|
*/

Route::middleware(['auth:sanctum', 'tenant', 'role:provider-admin'])->group(function () {
    Route::get('staff', [StaffController::class, 'index'])->name('staff.index');
    Route::post('staff', [StaffController::class, 'store'])->name('staff.store');
    Route::patch('staff/{id}', [StaffController::class, 'update'])->name('staff.update');
    Route::delete('staff/{id}', [StaffController::class, 'destroy'])->name('staff.destroy');
});
