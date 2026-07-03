<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Null for platform super-admins; set for all tenant users.
            // Cascade on delete (consistent with all other tenant tables, e.g.
            // parcels): deleting a provider removes its users rather than
            // orphaning them with a null provider_id, which would otherwise
            // turn a former tenant user into an unscoped cross-tenant account.
            $table->foreignId('provider_id')->nullable()->after('id')
                ->constrained('providers')->cascadeOnDelete();
            $table->index('provider_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['provider_id']);
            $table->dropIndex(['provider_id']);
            $table->dropColumn('provider_id');
        });
    }
};
