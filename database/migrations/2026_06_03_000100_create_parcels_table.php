<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parcels', function (Blueprint $table) {
            $table->id();

            // Tenant FK (BelongsToProvider requirement — must be right after id)
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->index('provider_id');

            // Immutable identity
            $table->string('tracking_code')->unique();

            // Sender
            $table->string('sender_name');
            $table->string('sender_phone');   // E.164

            // Recipient
            $table->string('recipient_name');
            $table->string('recipient_phone'); // E.164

            // Routing
            $table->foreignId('origin_pickup_point_id')
                ->nullable()
                ->constrained('pickup_points')
                ->nullOnDelete();

            $table->string('delivery_type')->default('pickup'); // pickup | door

            $table->foreignId('destination_pickup_point_id')
                ->nullable()
                ->constrained('pickup_points')
                ->nullOnDelete();

            $table->string('destination_address')->nullable();

            // Value (integer minor units; currency from provider)
            $table->unsignedBigInteger('declared_value')->default(0);

            // State machine
            $table->string('state')->default('created');

            // Current physical holder (polymorphic: User, Rider, PickupPoint, …)
            $table->nullableMorphs('current_holder');

            $table->timestamps();
            $table->softDeletes();

            $table->index('state');
            $table->index('tracking_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parcels');
    }
};
