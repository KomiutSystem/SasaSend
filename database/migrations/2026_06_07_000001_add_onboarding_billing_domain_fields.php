<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shared foundation for self-service onboarding (trial-first), M-Pesa billing,
 * and custom-domain verification. Additive columns only.
 *
 *   providers:
 *     trial_ends_at                    — when the free trial lapses (null = not on trial)
 *     custom_domain_verified_at        — set once DNS ownership of custom_domain is proven
 *     custom_domain_verification_token — the value the tenant must publish as a DNS TXT record
 *     billing_phone                    — default E.164 MSISDN to STK-push for renewals
 *
 *   subscription_plans:
 *     trial_days  — length of the free trial granted on signup to this plan
 *     is_public   — whether the plan is listed on the public signup page
 *
 *   invoices:
 *     paid_at — timestamp the invoice was settled (e.g. via M-Pesa callback)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('providers', function (Blueprint $table) {
            $table->timestamp('trial_ends_at')->nullable()->after('status');
            $table->timestamp('custom_domain_verified_at')->nullable()->after('custom_domain');
            $table->string('custom_domain_verification_token')->nullable()->after('custom_domain_verified_at');
            $table->string('billing_phone')->nullable()->after('support_phone');
        });

        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->unsignedInteger('trial_days')->default(14)->after('overage_unit_price');
            $table->boolean('is_public')->default(true)->after('trial_days');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->timestamp('paid_at')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('providers', function (Blueprint $table) {
            $table->dropColumn([
                'trial_ends_at',
                'custom_domain_verified_at',
                'custom_domain_verification_token',
                'billing_phone',
            ]);
        });

        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->dropColumn(['trial_days', 'is_public']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('paid_at');
        });
    }
};
