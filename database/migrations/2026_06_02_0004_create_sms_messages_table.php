<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SMS persistence layer — the sms_messages table.
 *
 * This table is BOTH the send log AND the metering source for SMS usage.
 * Billing counts rows per provider_id + period.
 *
 * Timestamp prefix: 2026_06_02_0004 (runs after foundation tables).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();

            // Tenant FK — must come right after id per conventions.
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->index('provider_id');

            // Recipient phone in E.164 format (e.g. +254712345678).
            $table->string('to');

            // Message body.
            $table->text('body');

            // Gateway-assigned message id returned on a successful send.
            // Null until the gateway responds with one.
            $table->string('gateway_message_id')->nullable()->index();

            // High-level send status: pending | sent | failed
            // Set by SendSmsJob after the gateway call.
            $table->string('status')->default('pending');

            // Advanta-specific network id returned with the send response.
            $table->string('network_id')->nullable();

            // Cost in minor units as reported by the gateway (nullable; not
            // always returned at send time — may come back via DLR).
            $table->unsignedInteger('cost')->nullable();

            // Delivery receipt (DLR) status as returned by getdlr endpoint,
            // e.g. "DeliveredToTerminal", "NotDelivered", etc. Null until polled.
            $table->string('dlr_status')->nullable();

            // Timestamp when the gateway accepted the message (set on success).
            $table->timestamp('sent_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_messages');
    }
};
