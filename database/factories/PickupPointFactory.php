<?php

namespace Database\Factories;

use App\Models\PickupPoint;
use App\Models\Provider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PickupPoint>
 */
class PickupPointFactory extends Factory
{
    protected $model = PickupPoint::class;

    public function definition(): array
    {
        return [
            'provider_id'     => Provider::factory(),
            'name'            => fake()->company() . ' Hub',
            'country'         => 'KE',
            'region'          => fake()->state(),
            'town'            => fake()->city(),
            'address'         => fake()->streetAddress(),
            'lat'             => fake()->latitude(-4.7, 4.6),   // Kenya approximate bounds
            'lng'             => fake()->longitude(33.9, 41.9),
            'contact_phone'   => '+254' . fake()->numerify('#########'),
            'operating_hours' => '08:00-18:00 Mon-Sat',
            'status'          => 'active',
        ];
    }

    /**
     * Mark the pickup point as inactive.
     */
    public function inactive(): static
    {
        return $this->state(['status' => 'inactive']);
    }
}
