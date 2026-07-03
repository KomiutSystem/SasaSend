<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payments table — one row per gateway payment attempt (M-Pesa STK push).
 *
 * Tenant-scoped via provider_id (BelongsToProvider). A payment usually settles
 * an invoice (invoice_id), but the column is nullable to allow ad-hoc payments.
 *
 * Money (amount) is in INTEGER MINOR UNITS, matching the Invoice columns.
 * gateway_ref holds the Daraja CheckoutRequestID and is indexed because the
 * (unauthenticated) callback looks payments up by it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();

            // Tenant FK — right after id per conventions.
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->index('provider_id');

            // The invoice this payment settles (nullable for ad-hoc payments).
            $table->foreignId('invoice_id')->nullable()->constrained()->cascadeOnDelete();
            $table->index('invoice_id');

            // Amount in minor units, matching Invoice.
            $table->unsignedBigInteger('amount');

            // ISO-4217 currency code.
            $table->char('currency', 3);

            // Payer MSISDN (2547XXXXXXXX form for M-Pesa).
            $table->string('phone');

            // Gateway machine name, e.g. 'mpesa'.
            $table->string('gateway');

            // pending | success | failed
            $table->string('status')->default('pending');

            // Daraja CheckoutRequestID — the callback correlation key.
            $table->string('gateway_ref')->nullable()->index();

            // Daraja MerchantRequestID.
            $table->string('merchant_request_id')->nullable();

            // M-Pesa receipt number, set from a successful callback.
            $table->string('mpesa_receipt')->nullable();

            // Full decoded gateway / callback payload for audit.
            $table->json('raw')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
