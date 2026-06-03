<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // Integer minor units (e.g. cents) of `currency`.
            $table->unsignedBigInteger('monthly_price')->default(0);
            $table->char('currency', 3); // ISO-4217
            $table->unsignedInteger('parcel_quota')->default(0);
            // Integer minor units charged per parcel beyond the quota.
            $table->unsignedBigInteger('overage_unit_price')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_plans');
    }
};
