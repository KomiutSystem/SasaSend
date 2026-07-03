<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Links an operational Rider to the staff User it belongs to.
 *
 * Riders are hired through the Staff (HR) flow, which creates a User with the
 * 'rider' role. That user needs a matching Rider row to be listed on the Riders
 * page, assigned to parcels and GPS-tracked. user_id ties the two together;
 * it stays nullable so standalone riders (no login account) remain valid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('riders', function (Blueprint $table) {
            $table->foreignId('user_id')
                ->nullable()
                ->after('provider_id')
                ->constrained()
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('riders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
