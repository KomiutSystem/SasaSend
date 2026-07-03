<?php

namespace Database\Seeders;

use App\Models\PickupPoint;
use App\Models\Provider;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\CurrentProvider;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeds a runnable demo tenant so the API can be exercised end-to-end:
 *
 *   - One subscription plan.
 *   - One provider on that plan (with demo SMS credentials).
 *   - A provider-admin and an agent for that provider.
 *   - One active pickup point.
 *
 * Credentials (password for both users): "password".
 *   admin@demo.test  (provider-admin)
 *   agent@demo.test  (agent)
 *
 * Idempotent: re-running updates/reuses the demo rows rather than duplicating.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $plan = SubscriptionPlan::firstOrCreate(
            ['name' => 'Demo Starter'],
            [
                'monthly_price'      => 500000,  // 5,000.00 in minor units
                'currency'           => 'KES',
                'parcel_quota'       => 1000,
                'overage_unit_price' => 1000,    // 10.00 per overage parcel
            ],
        );

        $provider = Provider::firstOrCreate(
            ['slug' => 'demo-courier'],
            [
                'name'                 => 'Demo Courier Co',
                'display_name'         => 'Demo Courier',
                'country'              => 'KE',
                'currency'             => 'KES',
                'status'               => 'active',
                'subscription_plan_id' => $plan->id,
                'subdomain'            => 'demo-courier',
                'brand_color'          => '#16a34a',
                // Per-provider SMS gateway credentials. Real credentials (e.g. a
                // live Advanta/TenaSMS sub-account) are supplied via local .env
                // so secrets never land in the repo; falls back to demo values.
                'sms_shortcode'        => env('DEMO_SMS_SHORTCODE', 'DEMO'),
                'sms_partner_id'       => env('DEMO_SMS_PARTNER_ID', '0000'),
                'sms_apikey'           => env('DEMO_SMS_API_KEY', 'demo-api-key'),
                'sms_sender'           => env('DEMO_SMS_SENDER', 'DEMO'),
            ],
        );

        $admin = User::firstOrCreate(
            ['email' => 'admin@demo.test'],
            [
                'name'        => 'Demo Admin',
                'password'    => Hash::make('password'),
                'provider_id' => $provider->id,
            ],
        );
        $admin->syncRoles(['provider-admin']);

        $agent = User::firstOrCreate(
            ['email' => 'agent@demo.test'],
            [
                'name'        => 'Demo Agent',
                'password'    => Hash::make('password'),
                'provider_id' => $provider->id,
            ],
        );
        $agent->syncRoles(['agent']);

        // Bind tenant context so the pickup point auto-scopes to this provider.
        app(CurrentProvider::class)->set($provider->id);

        PickupPoint::firstOrCreate(
            ['provider_id' => $provider->id, 'name' => 'Demo CBD Hub'],
            [
                'country'         => 'KE',
                'region'          => 'Nairobi',
                'town'            => 'Nairobi',
                'address'         => 'Demo Plaza, CBD',
                'lat'             => -1.286389,
                'lng'             => 36.817223,
                'contact_phone'   => '+254700000000',
                'operating_hours' => 'Mon-Sat 08:00-18:00',
                'status'          => 'active',
            ],
        );

        app(CurrentProvider::class)->set(null);
    }
}
