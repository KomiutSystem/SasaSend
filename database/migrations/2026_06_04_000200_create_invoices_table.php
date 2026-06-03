<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly invoice SasaSend raises against each provider.
 *
 * All monetary amounts (subscription_amount, overage_amount, total) are in
 * INTEGER MINOR UNITS matching the provider's plan currency (e.g. cents).
 *
 * status: draft | issued | paid | void
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->index('provider_id');
            $table->string('period', 7);         // YYYY-MM
            $table->unsignedBigInteger('subscription_amount')->default(0); // minor units
            $table->unsignedBigInteger('overage_amount')->default(0);      // minor units
            $table->unsignedBigInteger('total')->default(0);               // minor units
            $table->string('currency', 3);        // ISO-4217
            $table->string('status', 20)->default('draft'); // draft|issued|paid|void
            $table->timestamps();

            $table->unique(['provider_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
