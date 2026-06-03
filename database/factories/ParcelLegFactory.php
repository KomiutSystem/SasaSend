<?php

namespace Database\Factories;

use App\Enums\LegStatus;
use App\Enums\LegType;
use App\Models\ParcelLeg;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ParcelLeg>
 */
class ParcelLegFactory extends Factory
{
    protected $model = ParcelLeg::class;

    public function definition(): array
    {
        return [
            // provider_id and parcel_id must be injected by the test via ->for(...) or state
            'sequence'          => fake()->numberBetween(1, 5),
            'leg_type'          => fake()->randomElement(LegType::values()),
            'from_pickup_point_id' => null,
            'to_pickup_point_id'   => null,
            'from_label'        => fake()->city(),
            'to_label'          => fake()->city(),
            'carrier_reference' => null,
            'status'            => LegStatus::Pending->value,
        ];
    }

    /** Convenience state: mark the leg as in_transit. */
    public function inTransit(): static
    {
        return $this->state(['status' => LegStatus::InTransit->value]);
    }

    /** Convenience state: mark the leg as completed. */
    public function completed(): static
    {
        return $this->state(['status' => LegStatus::Completed->value]);
    }
}
