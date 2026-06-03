<?php

namespace Database\Factories;

use App\Models\Provider;
use App\Models\SmsMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SmsMessage>
 */
class SmsMessageFactory extends Factory
{
    protected $model = SmsMessage::class;

    public function definition(): array
    {
        return [
            'provider_id'        => Provider::factory(),
            'to'                 => '+254' . fake()->numerify('7########'),
            'body'               => fake()->sentence(),
            'gateway_message_id' => null,
            'status'             => 'pending',
            'network_id'         => null,
            'cost'               => null,
            'dlr_status'         => null,
            'sent_at'            => null,
        ];
    }

    /**
     * Mark this message as successfully sent.
     */
    public function sent(): static
    {
        return $this->state([
            'status'             => 'sent',
            'gateway_message_id' => 'MSG-' . fake()->numerify('######'),
            'sent_at'            => now(),
        ]);
    }

    /**
     * Mark this message as failed.
     */
    public function failed(): static
    {
        return $this->state([
            'status' => 'failed',
        ]);
    }

    /**
     * Sent message with a DLR status already populated.
     */
    public function delivered(): static
    {
        return $this->sent()->state([
            'dlr_status' => 'DeliveredToTerminal',
        ]);
    }
}
