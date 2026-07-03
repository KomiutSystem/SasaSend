<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Provider;
use App\Models\Till;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Till>
 */
class TillFactory extends Factory
{
    protected $model = Till::class;

    public function definition(): array
    {
        return [
            'provider_id' => Provider::factory(),
            'branch_id'   => Branch::factory(),
            'name'        => fake()->streetName().' till',
            'till_number' => (string) fake()->unique()->numberBetween(3000000, 3999999),
            'status'      => Till::STATUS_ACTIVE,
        ];
    }
}
