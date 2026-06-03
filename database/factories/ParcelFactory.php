<?php

namespace Database\Factories;

use App\Enums\ParcelState;
use App\Models\Parcel;
use App\Models\Provider;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Parcel>
 */
class ParcelFactory extends Factory
{
    protected $model = Parcel::class;

    public function definition(): array
    {
        return [
            'provider_id'                 => Provider::factory(),
            'tracking_code'               => 'SS-' . strtoupper(Str::random(8)),
            'sender_name'                 => fake()->name(),
            'sender_phone'                => '+254' . fake()->numerify('7########'),
            'recipient_name'              => fake()->name(),
            'recipient_phone'             => '+254' . fake()->numerify('7########'),
            'origin_pickup_point_id'      => null,
            'delivery_type'               => 'pickup',
            'destination_pickup_point_id' => null,
            'destination_address'         => null,
            'declared_value'              => fake()->numberBetween(0, 100000),
            'state'                       => ParcelState::Created,
            'current_holder_type'         => null,
            'current_holder_id'           => null,
        ];
    }

    public function inState(ParcelState $state): static
    {
        return $this->state(fn () => ['state' => $state]);
    }

    public function doorDelivery(): static
    {
        return $this->state(fn () => [
            'delivery_type'   => 'door',
            'destination_address' => fake()->address(),
        ]);
    }
}
