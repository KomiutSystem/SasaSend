<?php

namespace Database\Factories;

use App\Models\Provider;
use App\Models\Rider;
use App\Support\CurrentProvider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Rider>
 */
class RiderFactory extends Factory
{
    protected $model = Rider::class;

    public function definition(): array
    {
        return [
            // Defer to the active tenant (CurrentProvider) when one is bound so
            // riders created in a tenant context belong to that provider; fall
            // back to a fresh provider for standalone factory usage.
            'provider_id' => app(CurrentProvider::class)->id() ?? Provider::factory(),
            'name' => fake()->name(),
            // E.164 format — Kenya numbers for a realistic default, but the
            // model is country-agnostic; tests may override with any E.164 value.
            'phone' => '+254' . fake()->numerify('7########'),
            'status' => 'active',
        ];
    }

    public function inactive(): static
    {
        return $this->state(['status' => 'inactive']);
    }
}
