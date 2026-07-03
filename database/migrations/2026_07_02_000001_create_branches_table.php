<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Branches — a courier's operational unit: a route, station, or office
 * (e.g. "Githurai 45", "Nairobi–Ruiru"). Managers are assigned to a branch;
 * M-Pesa tills belong to a branch. Tenant-scoped via provider_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();

            // Tenant FK — right after id per conventions.
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->index('provider_id');

            // Human name, e.g. "Githurai 45" or "Nairobi–Ruiru route".
            $table->string('name');

            // Short machine code, unique within the tenant (e.g. "GIT45").
            $table->string('code');

            // active | inactive
            $table->string('status')->default('active');

            $table->timestamps();

            $table->unique(['provider_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
