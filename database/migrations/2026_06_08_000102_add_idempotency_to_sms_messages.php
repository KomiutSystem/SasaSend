<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Security/reliability fix (B): make the SMS send path idempotent and stop
 * re-polling stuck DLRs forever.
 *
 *   - idempotency_key: stable per queued job across retries (unique). The send
 *     row is firstOrCreate'd by this key so a retry never double-sends.
 *   - dlr_attempts: how many times we've polled this message's DLR; the
 *     pendingDlr scope stops once it crosses a ceiling.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_messages', function (Blueprint $table) {
            $table->string('idempotency_key')
                ->nullable()
                ->unique()
                ->after('gateway_message_id');

            $table->unsignedInteger('dlr_attempts')
                ->default(0)
                ->after('dlr_status');
        });
    }

    public function down(): void
    {
        Schema::table('sms_messages', function (Blueprint $table) {
            $table->dropUnique(['idempotency_key']);
            $table->dropColumn(['idempotency_key', 'dlr_attempts']);
        });
    }
};
