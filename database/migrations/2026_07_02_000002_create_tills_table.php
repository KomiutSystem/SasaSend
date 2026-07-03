<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tills — an M-Pesa till number attached to a branch. All of a courier's
 * tills sit under one Daraja store shortcode; the C2B confirmation carries
 * the till the customer actually paid (BusinessShortCode), which is how a
 * payment is routed to its branch.
 *
 * till_number is GLOBALLY unique (not per-tenant): the unauthenticated C2B
 * confirmation resolves the tenant from the till number alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tills', function (Blueprint $table) {
            $table->id();

            // Tenant FK — right after id per conventions.
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->index('provider_id');

            // The branch this till collects for.
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->index('branch_id');

            // Display label, e.g. "Ruiru stage till".
            $table->string('name');

            // The M-Pesa till number customers pay to. Globally unique — it is
            // the correlation key for unauthenticated C2B confirmations.
            $table->string('till_number')->unique();

            // active | inactive
            $table->string('status')->default('active');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tills');
    }
};
