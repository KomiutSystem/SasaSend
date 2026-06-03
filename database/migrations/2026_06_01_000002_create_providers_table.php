<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('providers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->char('country', 2);   // ISO-3166 alpha-2
            $table->char('currency', 3);  // ISO-4217
            $table->string('status')->default('active');
            $table->foreignId('subscription_plan_id')->nullable()
                ->constrained('subscription_plans')->nullOnDelete();
            // Per-provider Advanta / QuickSMS credentials.
            $table->string('sms_shortcode')->nullable();
            $table->string('sms_partner_id')->nullable();
            $table->text('sms_apikey')->nullable(); // encrypted cast on the model
            $table->string('sms_sender')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('providers');
    }
};
