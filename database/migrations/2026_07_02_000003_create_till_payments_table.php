<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Till payments — money RECEIVED by the courier from its customers via
 * M-Pesa C2B (distinct from `payments`, which is the courier paying
 * SasaSend for its subscription).
 *
 * Rows are created by the public Daraja C2B confirmation callback. A C2B
 * confirmation is an already-settled transaction, so there is no pending
 * lifecycle here.
 *
 * provider_id / till_id / branch_id are NULLABLE: if a confirmation arrives
 * for a till number nobody registered, the money is still recorded (never
 * dropped) and can be reconciled later by a super-admin.
 *
 * trans_id (M-Pesa TransID) is unique — Daraja retries callbacks, so this
 * is the idempotency key. Amount is INTEGER MINOR UNITS like everywhere else.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('till_payments', function (Blueprint $table) {
            $table->id();

            // Tenant FK — nullable so unmatched confirmations are never lost.
            $table->foreignId('provider_id')->nullable()->constrained()->nullOnDelete();
            $table->index('provider_id');

            $table->foreignId('till_id')->nullable()->constrained()->nullOnDelete();
            $table->index('till_id');

            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->index('branch_id');

            // M-Pesa TransID — the idempotency key for callback retries.
            $table->string('trans_id')->unique();

            // The till/shortcode the customer paid to, verbatim from Daraja.
            $table->string('business_short_code')->index();

            // Amount in minor units (Daraja sends whole KES; we store *100).
            $table->unsignedBigInteger('amount');

            // Payer MSISDN — Daraja masks this in production; store verbatim.
            $table->string('msisdn')->nullable();

            // Payer first name (Daraja sends only FirstName since 2022).
            $table->string('payer_name')->nullable();

            // BillRefNumber — paybill account; can carry a tracking code.
            $table->string('bill_ref')->nullable();

            // When M-Pesa settled it (parsed from TransTime).
            $table->timestamp('paid_at')->nullable();

            // Full decoded confirmation payload for audit.
            $table->json('raw')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('till_payments');
    }
};
