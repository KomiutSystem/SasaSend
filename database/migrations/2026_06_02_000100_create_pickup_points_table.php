<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Schema:
     *   - provider_id       tenant FK (BelongsToProvider convention)
     *   - name              display name
     *   - country           ISO-3166 alpha-2 (may differ from the provider's country
     *                       for cross-border networks)
     *   - region            county / region / state
     *   - town              city / town
     *   - address           human-readable street address
     *   - lat / lng         GPS decimal degrees (nullable — not every point is geocoded)
     *   - contact_phone     E.164 contact number (nullable)
     *   - operating_hours   free-text or structured string (e.g. JSON) (nullable)
     *   - status            active | inactive
     */
    public function up(): void
    {
        Schema::create('pickup_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->index('provider_id');

            $table->string('name');
            $table->string('country', 2);     // ISO-3166 alpha-2
            $table->string('region')->nullable();
            $table->string('town');
            $table->string('address');
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('contact_phone')->nullable();   // stored E.164
            $table->text('operating_hours')->nullable();
            $table->string('status', 20)->default('active');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pickup_points');
    }
};
