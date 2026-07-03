<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\Provider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    protected $model = Invoice::class;

    /** Monotonic counter so generated periods never collide on the unique index. */
    protected static int $periodSeq = 0;

    public function definition(): array
    {
        $subscriptionAmount = fake()->numberBetween(100000, 5000000); // minor units
        $overageAmount      = fake()->numberBetween(0, 500000);       // minor units

        return [
            'provider_id'         => Provider::factory(),
            // Unique month per generated row so the (provider_id, period) unique
            // constraint never collides when a test makes several invoices.
            'period'              => now()->subMonths(static::$periodSeq++)->format('Y-m'),
            'subscription_amount' => $subscriptionAmount,
            'overage_amount'      => $overageAmount,
            'total'               => $subscriptionAmount + $overageAmount,
            'currency'            => 'KES',
            'status'              => 'draft',
            'paid_at'             => null,
        ];
    }

    /**
     * State: mark the invoice as issued.
     */
    public function issued(): static
    {
        return $this->state(['status' => 'issued']);
    }

    /**
     * State: mark the invoice as paid.
     */
    public function paid(): static
    {
        return $this->state(['status' => 'paid', 'paid_at' => now()]);
    }
}
