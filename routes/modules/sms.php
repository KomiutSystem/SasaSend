<?php

use App\Http\Controllers\SmsMessageController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| SMS Module Routes
|--------------------------------------------------------------------------
|
| Provider-scoped SMS log endpoint. The 'tenant' middleware resolves the
| current provider from the authenticated user and binds it into
| CurrentProvider, which the BelongsToProvider global scope reads.
|
| All routes here are under the /api prefix (applied by routes/api.php).
|
*/

Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    // GET /api/sms — paginated SMS log for the current provider.
    Route::get('sms', [SmsMessageController::class, 'index']);
});
