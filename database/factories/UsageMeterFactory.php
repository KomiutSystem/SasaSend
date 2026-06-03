<?php

namespace Database\Factories;

use App\Models\Provider;
use App\Models\UsageMeter;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UsageMeter>
 */
class UsageMeterFactory extends Factory
{
    protected $model = UsageMeter::class;

    /** Monotonic counter so generated periods never collide on the unique index. */
    protected static int $periodSeq = 0;

    public function definition(): array
    {
        return [
            'provider_id'   => Provider::factory(),
            // Unique month per generated row so the (provider_id, period) unique
            // constraint never collides when a test makes several meters.
            'period'        => now()->subMonths(static::$periodSeq++)->format('Y-m'),
            'parcels_count' => fake()->numberBetween(0, 5000),
            'sms_count'     => fake()->numberBetween(0, 10000),
        ];
    }
}
