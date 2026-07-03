<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Staff management fields on users:
 *
 * - branch_id: managers (and optionally agents/riders) are pinned to a
 *   branch; a manager only sees their branch's till payments.
 * - phone:     staff contact, shown on the admin staff roster.
 * - status:    active | suspended. SACCOs hire and fire fast — suspending
 *   is the instant "fired" switch; suspended users cannot log in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->after('provider_id')
                ->constrained()->nullOnDelete();
            $table->string('phone')->nullable()->after('email');
            $table->string('status')->default('active')->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
            $table->dropColumn(['phone', 'status']);
        });
    }
};
