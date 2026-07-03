<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Records which branch till an STK parcel payment was pushed to.
 *
 * The Daraja callback runs without a tenant context, so it needs the till on
 * the Payment row to mirror the settlement into the till_payments ledger
 * (which powers the Payments page + the branch manager's takings view).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('till_id')
                ->nullable()
                ->after('parcel_id')
                ->constrained()
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('till_id');
        });
    }
};
