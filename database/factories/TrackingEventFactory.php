<?php

namespace Database\Factories;

use App\Models\Parcel;
use App\Models\TrackingEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TrackingEvent>
 */
class TrackingEventFactory extends Factory
{
    protected $model = TrackingEvent::class;

    public function definition(): array
    {
        $parcel = Parcel::factory()->create();

        return [
            'provider_id' => $parcel->provider_id,
            'parcel_id'   => $parcel->id,
            'type'        => 'state_changed',
            'actor_type'  => null,
            'actor_id'    => null,
            'location'    => fake()->optional()->city(),
            'note'        => fake()->optional()->sentence(),
            'occurred_at' => now(),
        ];
    }
}
