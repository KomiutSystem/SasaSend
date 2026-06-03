<?php

namespace Database\Factories;

use App\Models\Provider;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subscription>
 */
class SubscriptionFactory extends Factory
{
    protected $model = Subscription::class;

    public function definition(): array
    {
        $start = fake()->dateTimeBetween('-1 year', 'now');

        return [
            'provider_id'          => Provider::factory(),
            'subscription_plan_id' => SubscriptionPlan::factory(),
            'period_start'         => $start->format('Y-m-d'),
            'period_end'           => (clone $start)->modify('+1 month')->format('Y-m-d'),
            'status'               => 'active',
        ];
    }
}
