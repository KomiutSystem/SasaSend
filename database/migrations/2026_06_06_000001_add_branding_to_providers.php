<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('providers', function (Blueprint $table) {
            // White-label routing.
            $table->string('subdomain')->nullable()->unique();     // e.g. "acme" -> acme.sasasend.app
            $table->string('custom_domain')->nullable()->unique(); // e.g. "track.acme.co.ke"
            // Branding.
            $table->string('display_name')->nullable(); // falls back to name if null
            $table->string('logo_url')->nullable();
            $table->string('brand_color')->nullable();  // hex like "#16a34a"
            $table->json('theme')->nullable();          // open-ended extra theme tokens
            $table->string('support_phone')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('providers', function (Blueprint $table) {
            $table->dropUnique('providers_subdomain_unique');
            $table->dropUnique('providers_custom_domain_unique');
            $table->dropColumn([
                'subdomain',
                'custom_domain',
                'display_name',
                'logo_url',
                'brand_color',
                'theme',
                'support_phone',
            ]);
        });
    }
};
