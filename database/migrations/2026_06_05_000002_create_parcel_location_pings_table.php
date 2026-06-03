<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Breadcrumb trail of rider GPS pings during an active (out-for-delivery)
 * parcel. provider_id is carried for tenant scoping (BelongsToProvider).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parcel_location_pings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parcel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rider_id')->nullable()->constrained('riders')->nullOnDelete();
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->float('accuracy')->nullable();
            $table->timestamp('recorded_at')->index();
            $table->timestamps();

            $table->index('provider_id');
            $table->index(['parcel_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parcel_location_pings');
    }
};
