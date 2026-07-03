<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Security fix (A): never persist the rider delivery token in plaintext.
 *
 * Replaces the plaintext `delivery_token` column with `delivery_token_hash`
 * (sha256 of the token). The plaintext is returned only once, at assignment.
 *
 * Pre-launch, no production data — the old column is simply dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parcels', function (Blueprint $table) {
            $table->string('delivery_token_hash', 64)
                ->nullable()
                ->index()
                ->after('assigned_rider_id');
        });

        Schema::table('parcels', function (Blueprint $table) {
            // Drop the UNIQUE index first — SQLite cannot drop a column that is
            // still referenced by an index (parcels_delivery_token_unique).
            $table->dropUnique(['delivery_token']);
            $table->dropColumn('delivery_token');
        });
    }

    public function down(): void
    {
        Schema::table('parcels', function (Blueprint $table) {
            $table->string('delivery_token', 64)
                ->nullable()
                ->unique()
                ->after('assigned_rider_id');
        });

        Schema::table('parcels', function (Blueprint $table) {
            $table->dropColumn('delivery_token_hash');
        });
    }
};
