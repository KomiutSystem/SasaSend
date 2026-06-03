<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds live-tracking columns to parcels:
 *   - assigned_rider_id: the rider doing the door delivery (nullable).
 *   - delivery_token: an opaque capability token the rider PWA uses to post
 *     GPS pings without a login. Issued when a rider is assigned.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parcels', function (Blueprint $table) {
            $table->foreignId('assigned_rider_id')
                ->nullable()
                ->after('current_holder_id')
                ->constrained('riders')
                ->nullOnDelete();

            $table->string('delivery_token', 64)
                ->nullable()
                ->unique()
                ->after('assigned_rider_id');
        });
    }

    public function down(): void
    {
        Schema::table('parcels', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_rider_id');
            $table->dropColumn('delivery_token');
        });
    }
};
