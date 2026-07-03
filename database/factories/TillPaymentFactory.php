<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Provider;
use App\Models\Till;
use App\Models\TillPayment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<TillPayment>
 */
class TillPaymentFactory extends Factory
{
    protected $model = TillPayment::class;

    public function definition(): array
    {
        return [
            'provider_id'         => Provider::factory(),
            'till_id'             => Till::factory(),
            'branch_id'           => Branch::factory(),
            'trans_id'            => Str::upper(Str::random(10)),
            'business_short_code' => (string) fake()->numberBetween(3000000, 3999999),
            'amount'              => fake()->numberBetween(50, 500) * 100, // whole KES in minor units
            'msisdn'              => '2547'.fake()->numberBetween(10000000, 99999999),
            'payer_name'          => fake()->firstName(),
            'bill_ref'            => null,
            'paid_at'             => now(),
            'raw'                 => null,
        ];
    }
}
