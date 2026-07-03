<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Provider;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    protected $model = Branch::class;

    public function definition(): array
    {
        $name = fake()->unique()->city();

        return [
            'provider_id' => Provider::factory(),
            'name'        => $name,
            'code'        => Str::upper(Str::slug($name, '')).fake()->unique()->numberBetween(1, 999),
            'status'      => Branch::STATUS_ACTIVE,
        ];
    }
}
