<?php

use App\Http\Controllers\MpesaC2bController;
use App\Http\Controllers\MpesaCallbackController;
use App\Http\Controllers\PaymentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Payments module routes
|--------------------------------------------------------------------------
|
| Two surfaces:
|   1. Provider-admin initiates an M-Pesa STK push to settle an invoice.
|      Authed + tenant-scoped (provider-admin gated via the Invoice policy
|      inside the controller).
|   2. Public Daraja callback that settles the payment. No auth, no CSRF
|      (it is an /api route); throttled to blunt callback-URL abuse.
|
*/

Route::middleware(['auth:sanctum', 'tenant'])->prefix('billing')->group(function () {
    // POST /api/billing/invoices/{invoice}/pay — start an M-Pesa STK push.
    Route::post('invoices/{invoice}/pay', [PaymentController::class, 'pay'])
        ->name('billing.invoices.pay');
});

// PUBLIC — Daraja posts the STK push outcome here. Always acks HTTP 200.
// NOTE: Safaricom production rejects callback URLs containing keywords like
// "mpesa"/"safaricom", so these paths stay deliberately generic.
Route::post('payments/callback', [MpesaCallbackController::class, 'handle'])
    ->middleware('throttle:60,1')
    ->name('payments.callback');

// PUBLIC — Daraja C2B (customers paying branch tills). Validation asks
// whether to complete; confirmation delivers the settled transaction.
// Both always ack HTTP 200; confirmation is idempotent on TransID.
Route::post('payments/validation', [MpesaC2bController::class, 'validation'])
    ->middleware('throttle:120,1')
    ->name('payments.c2b.validation');

Route::post('payments/confirmation', [MpesaC2bController::class, 'confirmation'])
    ->middleware('throttle:120,1')
    ->name('payments.c2b.confirmation');
