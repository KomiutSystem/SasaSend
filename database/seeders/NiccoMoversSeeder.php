<?php

namespace Database\Seeders;

use App\Models\PickupPoint;
use App\Models\Provider;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\CurrentProvider;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Onboards SasaSend's first real tenant — Nicco Movers Ltd, a Nairobi matatu
 * SACCO (Githurai 45 / Thika Road). Sets up their white-label brand (the
 * red + royal-blue livery reimagined as a digital theme), a provider-admin,
 * a subscription and a starting pickup point.
 *
 * Idempotent. Run standalone:  php artisan db:seed --class=NiccoMoversSeeder
 */
class NiccoMoversSeeder extends Seeder
{
    public function run(): void
    {
        // Roles must exist before we assign provider-admin (safe to re-run).
        $this->call(RoleSeeder::class);

        $plan = SubscriptionPlan::firstOrCreate(
            ['name' => 'SACCO Starter'],
            [
                'monthly_price'      => 1500000, // KES 15,000.00 (minor units)
                'currency'           => 'KES',
                'parcel_quota'       => 3000,
                'overage_unit_price' => 800,     // KES 8.00 per overage parcel
                'is_public'          => true,
            ],
        );

        $provider = Provider::firstOrCreate(
            ['slug' => 'nicco-movers'],
            [
                'name'                 => 'Nicco Movers Ltd',
                'display_name'         => 'Nicco Movers',
                'country'              => 'KE',
                'currency'             => 'KES',
                'status'               => Provider::STATUS_ACTIVE,
                'subscription_plan_id' => $plan->id,
                'subdomain'            => 'nicco',
                // Their own domain (bought): DNS must point it at the
                // white-label frontend; locally we mark it verified.
                'custom_domain'        => 'niccomoversparcels.co.ke',
                'custom_domain_verified_at' => now(),
                'support_phone'        => '+254794853574',
                // Brand sampled from the fleet livery (Figma image picker): red
                // cab #D71632, steel-blue bumper #4E6EA1, pale sky #ECF5FC.
                // #34507E is a deeper blue for legible text/headers on white.
                'brand_color'          => '#D71632',
                'theme'                => [
                    'colors' => [
                        'primary'       => '#D71632', // Nicco Red — brand + primary CTA
                        'primaryDark'   => '#B01228', // hover / pressed
                        'secondary'     => '#4E6EA1', // Nicco Blue — accents, fills, "in transit"
                        'secondaryDark' => '#34507E', // deep blue — text/links/headers (legible)
                        'ink'           => '#0B1220', // primary text
                        'muted'         => '#64748B', // secondary text
                        'surface'       => '#FFFFFF',
                        'surfaceMuted'  => '#ECF5FC', // pale sky tint — page background
                        'line'          => '#E2E8F0',
                        'success'       => '#16A34A',
                        'warning'       => '#F59E0B',
                        'danger'        => '#DC2626',
                    ],
                    'radius'   => '14px',
                    'font'     => 'Inter, system-ui, sans-serif',
                    'wordmark' => 'NICCO MOVERS',
                ],
            ],
        );

        $admin = User::firstOrCreate(
            ['email' => 'admin@niccomovers.co.ke'],
            [
                'name'        => 'Nicco Movers Admin',
                'password'    => Hash::make('password'),
                'provider_id' => $provider->id,
            ],
        );
        $admin->syncRoles(['provider-admin']);

        // Tenant-scoped rows auto-fill provider_id from the bound context.
        app(CurrentProvider::class)->set($provider->id);

        Subscription::firstOrCreate(
            ['provider_id' => $provider->id],
            [
                'subscription_plan_id' => $plan->id,
                'period_start'         => now()->toDateString(),
                'period_end'           => now()->addMonthNoOverflow()->toDateString(),
                'status'               => 'active',
            ],
        );

        PickupPoint::firstOrCreate(
            ['provider_id' => $provider->id, 'name' => 'Githurai 45 Terminus'],
            [
                'country'         => 'KE',
                'region'          => 'Nairobi',
                'town'            => 'Githurai',
                'address'         => 'Githurai 45 Stage, Thika Road',
                'lat'             => -1.196389,
                'lng'             => 36.923611,
                'contact_phone'   => '+254709000001',
                'operating_hours' => 'Mon-Sun 05:00-22:00',
                'status'          => 'active',
            ],
        );

        app(CurrentProvider::class)->set(null);
    }
}
