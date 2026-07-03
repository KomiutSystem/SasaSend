<?php

use App\Models\Branch;
use App\Models\Provider;
use App\Models\SubscriptionPlan;
use App\Models\Till;
use App\Models\TillPayment;
use Database\Seeders\RoleSeeder;

/**
 * Daraja C2B: customers pay a branch till; the public confirmation callback
 * records the money and routes it till → branch → tenant.
 *
 * The confirmation payload's BusinessShortCode is the till the customer
 * actually paid (all tills sit under one registered store shortcode).
 */

/**
 * A realistic Daraja C2B confirmation payload.
 */
function c2bConfirmation(array $overrides = []): array
{
    return array_merge([
        'TransactionType'   => 'Pay Bill',
        'TransID'           => 'THA1B2C3D4',
        'TransTime'         => '20260702101530',
        'TransAmount'       => '250.00',
        'BusinessShortCode' => '3020897',
        'BillRefNumber'     => '',
        'InvoiceNumber'     => '',
        'OrgAccountBalance' => '50000.00',
        'ThirdPartyTransID' => '',
        'MSISDN'            => '254705708643',
        'FirstName'         => 'ANTHONY',
        'MiddleName'        => '',
        'LastName'          => '',
    ], $overrides);
}

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    $plan = SubscriptionPlan::factory()->create();
    $this->provider = Provider::factory()->create(['subscription_plan_id' => $plan->id]);
    $this->branch = Branch::factory()->create(['provider_id' => $this->provider->id, 'name' => 'Ruiru']);
    $this->till = Till::factory()->create([
        'provider_id' => $this->provider->id,
        'branch_id'   => $this->branch->id,
        'till_number' => '3020897',
    ]);
});

test('a confirmation records the payment routed to till, branch and tenant', function () {
    $this->postJson('/api/payments/confirmation', c2bConfirmation())
        ->assertOk()
        ->assertJson(['ResultCode' => 0]);

    $payment = TillPayment::withoutGlobalScopes()->where('trans_id', 'THA1B2C3D4')->first();

    expect($payment)->not->toBeNull();
    expect($payment->provider_id)->toBe($this->provider->id);
    expect($payment->till_id)->toBe($this->till->id);
    expect($payment->branch_id)->toBe($this->branch->id);
    expect($payment->amount)->toBe(25000); // KES 250.00 → minor units
    expect($payment->msisdn)->toBe('254705708643');
    expect($payment->payer_name)->toBe('ANTHONY');
    expect($payment->paid_at)->not->toBeNull();
});

test('a replayed TransID is idempotent — no duplicate row', function () {
    $this->postJson('/api/payments/confirmation', c2bConfirmation())->assertOk();
    $this->postJson('/api/payments/confirmation', c2bConfirmation())->assertOk();

    expect(TillPayment::withoutGlobalScopes()->where('trans_id', 'THA1B2C3D4')->count())->toBe(1);
});

test('a payment to an unregistered till is stored unmatched, never dropped', function () {
    $this->postJson('/api/payments/confirmation', c2bConfirmation([
        'TransID'           => 'THUNKNOWN1',
        'BusinessShortCode' => '9999999',
    ]))->assertOk();

    $payment = TillPayment::withoutGlobalScopes()->where('trans_id', 'THUNKNOWN1')->first();

    expect($payment)->not->toBeNull();
    expect($payment->provider_id)->toBeNull();
    expect($payment->till_id)->toBeNull();
    expect($payment->business_short_code)->toBe('9999999');
});

test('a confirmation without a TransID is acked but not stored', function () {
    $this->postJson('/api/payments/confirmation', c2bConfirmation(['TransID' => '']))
        ->assertOk();

    expect(TillPayment::withoutGlobalScopes()->count())->toBe(0);
});

test('validation accepts payments to registered and unregistered tills', function () {
    $this->postJson('/api/payments/validation', c2bConfirmation())
        ->assertOk()
        ->assertJson(['ResultCode' => 0]);

    $this->postJson('/api/payments/validation', c2bConfirmation([
        'BusinessShortCode' => '9999999',
    ]))
        ->assertOk()
        ->assertJson(['ResultCode' => 0]);
});

test('the full names of the payer are joined when Daraja sends them', function () {
    $this->postJson('/api/payments/confirmation', c2bConfirmation([
        'TransID'    => 'THFULLNAME',
        'FirstName'  => 'JANE',
        'MiddleName' => 'W',
        'LastName'   => 'DOE',
    ]))->assertOk();

    $payment = TillPayment::withoutGlobalScopes()->where('trans_id', 'THFULLNAME')->first();
    expect($payment->payer_name)->toBe('JANE W DOE');
});

test('a malformed TransTime falls back to now instead of failing', function () {
    $this->postJson('/api/payments/confirmation', c2bConfirmation([
        'TransID'   => 'THBADTIME1',
        'TransTime' => 'garbage',
    ]))->assertOk();

    $payment = TillPayment::withoutGlobalScopes()->where('trans_id', 'THBADTIME1')->first();
    expect($payment->paid_at)->not->toBeNull();
});
