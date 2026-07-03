<?php

namespace Database\Factories;

use App\Models\Provider;
use App\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Provider>
 */
class ProviderFactory extends Factory
{
    protected $model = Provider::class;

    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 99999),
            'country' => 'KE',   // ISO-3166 alpha-2
            'currency' => 'KES', // ISO-4217
            'status' => 'active',
            'subscription_plan_id' => SubscriptionPlan::factory(),
            'sms_shortcode' => (string) fake()->numberBetween(10000, 99999),
            'sms_partner_id' => (string) fake()->numberBetween(100, 999),
            'sms_apikey' => Str::random(32),
            'sms_sender' => Str::upper(fake()->lexify('?????')),
            'subdomain' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 99999),
            'display_name' => $name,
            'brand_color' => fake()->hexColor(),
            'custom_domain' => null,
            'logo_url' => null,
            'theme' => null,
            'support_phone' => null,
            'custom_domain_verified_at' => null,
            'custom_domain_verification_token' => null,
            'billing_phone' => null,
        ];
    }
}
