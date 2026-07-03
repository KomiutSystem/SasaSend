<?php

namespace Database\Factories;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionPlan>
 */
class SubscriptionPlanFactory extends Factory
{
    protected $model = SubscriptionPlan::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->word(),
            'monthly_price' => fake()->numberBetween(100000, 5000000), // minor units
            'currency' => 'KES',
            'parcel_quota' => fake()->numberBetween(100, 10000),
            'overage_unit_price' => fake()->numberBetween(1000, 10000),  // minor units
            'trial_days' => 14,
            'is_public' => true,
        ];
    }
}
