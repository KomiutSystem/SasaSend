<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Usage snapshot — written monthly by GenerateInvoices command.
 *
 * Columns:
 *   provider_id  — tenant FK
 *   period       — YYYY-MM string (e.g. "2026-06")
 *   parcels_count — count of parcels created in that period
 *   sms_count     — count of sms_messages sent in that period
 *
 * A (provider_id, period) unique index prevents double-writing the same period.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usage_meters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->index('provider_id');
            $table->string('period', 7);   // YYYY-MM
            $table->unsignedBigInteger('parcels_count')->default(0);
            $table->unsignedBigInteger('sms_count')->default(0);
            $table->timestamps();

            $table->unique(['provider_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_meters');
    }
};
