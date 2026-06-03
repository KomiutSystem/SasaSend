<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Creates the parcel_legs table — stores each routing leg of a parcel journey.
     *
     * Columns:
     *  - provider_id: tenant FK (required by BelongsToProvider)
     *  - parcel_id: the parcel this leg belongs to (cross-module FK; parcels table built by module 5)
     *  - sequence: ordering of legs within a parcel journey (1, 2, 3 …)
     *  - leg_type: rider | matatu | bus
     *  - from_pickup_point_id: nullable FK to pickup_points (origin hub, null = door/address)
     *  - to_pickup_point_id: nullable FK to pickup_points (destination hub, null = door/address)
     *  - from_label: human-readable origin label (always set; mirrors point name or custom address)
     *  - to_label: human-readable destination label
     *  - carrier_reference: external reference (waybill, bus ticket, etc.), nullable
     *  - status: pending | in_transit | completed | cancelled
     */
    public function up(): void
    {
        Schema::create('parcel_legs', function (Blueprint $table) {
            $table->id();

            // Tenant FK — required by BelongsToProvider trait
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->index('provider_id');

            // Cross-module FK: parcels table created by module 5
            $table->foreignId('parcel_id')->constrained()->cascadeOnDelete();
            $table->index('parcel_id');

            $table->unsignedSmallInteger('sequence')->default(1);

            $table->string('leg_type'); // rider | matatu | bus

            // Nullable pickup-point FKs (null means address-based origin/destination)
            $table->foreignId('from_pickup_point_id')
                ->nullable()
                ->constrained('pickup_points')
                ->nullOnDelete();

            $table->foreignId('to_pickup_point_id')
                ->nullable()
                ->constrained('pickup_points')
                ->nullOnDelete();

            // Human-readable labels (always present; set from pickup-point name or address)
            $table->string('from_label');
            $table->string('to_label');

            // External carrier reference (bus ticket number, waybill, etc.)
            $table->string('carrier_reference')->nullable();

            // Leg lifecycle status
            $table->string('status')->default('pending'); // pending | in_transit | completed | cancelled

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('parcel_legs');
    }
};
