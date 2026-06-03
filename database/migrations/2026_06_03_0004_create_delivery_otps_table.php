<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_otps', function (Blueprint $table) {
            $table->id();

            // Multi-tenancy
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->index('provider_id');

            // The parcel this OTP is for (one active OTP per parcel at a time)
            $table->foreignId('parcel_id')->constrained()->cascadeOnDelete();
            $table->index('parcel_id');

            // Recipient phone in E.164 (copied from parcel at issue time for audit)
            $table->string('recipient_phone');

            // BCrypt / argon2 hash of the numeric OTP code
            $table->string('code_hash');

            // When this OTP expires (e.g. 30 minutes from issue)
            $table->timestamp('expires_at');

            // When the code was successfully verified (null = not yet confirmed)
            $table->timestamp('confirmed_at')->nullable();

            // Number of failed verification attempts (capped at OtpService::MAX_ATTEMPTS)
            $table->unsignedSmallInteger('attempts')->default(0);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_otps');
    }
};
