<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a Payment (STK push attempt) settle a Parcel's delivery fee instead of
 * an Invoice. Exactly one of invoice_id / parcel_id is set per payment; the
 * Daraja callback routes settlement by whichever is present.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('parcel_id')
                ->nullable()
                ->after('invoice_id')
                ->constrained()
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parcel_id');
        });
    }
};
