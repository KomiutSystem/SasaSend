<?php

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Provider;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\CurrentProvider;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Http;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

/**
 * A provider + provider-admin user + an unpaid KES invoice, with the
 * CurrentProvider singleton bound for the request.
 *
 * @return array{provider: Provider, user: User, invoice: Invoice}
 */
function makePayingProvider(array $invoiceAttributes = [], array $providerAttributes = []): array
{
    $plan = SubscriptionPlan::factory()->create(['currency' => 'KES']);

    $provider = Provider::factory()->create(array_merge([
        'subscription_plan_id' => $plan->id,
        'currency'             => 'KES',
        'status'               => Provider::STATUS_PAST_DUE,
        'billing_phone'        => '+254712345678',
    ], $providerAttributes));

    $user = User::factory()->create(['provider_id' => $provider->id]);
    $user->assignRole('provider-admin');

    app(CurrentProvider::class)->set($provider->id);

    $invoice = Invoice::factory()->create(array_merge([
        'provider_id' => $provider->id,
        'currency'    => 'KES',
        'total'       => 310000, // 3100.00 KES => 3100 whole shillings
        'status'      => Invoice::STATUS_ISSUED,
    ], $invoiceAttributes));

    return compact('provider', 'user', 'invoice');
}

/** Fake the Daraja OAuth + STK push endpoints with an accepted push. */
function fakeDarajaAccepted(string $checkoutId = 'ws_CO_TEST_123'): void
{
    Http::fake([
        '*/oauth/v1/generate*' => Http::response([
            'access_token' => 'fake-token',
            'expires_in'   => '3599',
        ], 200),
        '*/mpesa/stkpush/v1/processrequest' => Http::response([
            'MerchantRequestID'   => 'mr-1',
            'CheckoutRequestID'   => $checkoutId,
            'ResponseCode'        => '0',
            'ResponseDescription' => 'Success. Request accepted for processing',
            'CustomerMessage'     => 'Success. Request accepted for processing',
        ], 200),
    ]);
}

/** Build a Daraja stkCallback body. */
function stkCallback(string $checkoutId, int $resultCode, array $metadata = []): array
{
    $stk = [
        'MerchantRequestID' => 'mr-1',
        'CheckoutRequestID' => $checkoutId,
        'ResultCode'        => $resultCode,
        'ResultDesc'        => $resultCode === 0 ? 'The service request is processed successfully.' : 'Request cancelled by user',
    ];

    if ($resultCode === 0) {
        $items = [];
        foreach ($metadata as $name => $value) {
            $items[] = ['Name' => $name, 'Value' => $value];
        }
        $stk['CallbackMetadata'] = ['Item' => $items];
    }

    return ['Body' => ['stkCallback' => $stk]];
}

// ---------------------------------------------------------------------------
// Pay endpoint
// ---------------------------------------------------------------------------

test('provider-admin paying an unpaid KES invoice creates a pending payment and 202s', function () {
    $this->seed(RoleSeeder::class);
    fakeDarajaAccepted();

    ['user' => $user, 'invoice' => $invoice, 'provider' => $provider] = makePayingProvider();

    $response = $this->actingAs($user, 'sanctum')
        ->postJson("/api/billing/invoices/{$invoice->id}/pay", ['phone' => '0712345678']);

    $response->assertStatus(202)
        ->assertJsonPath('data.status', Payment::STATUS_PENDING)
        ->assertJsonPath('data.invoice_id', $invoice->id)
        ->assertJsonPath('data.gateway', 'mpesa');

    $this->assertDatabaseHas('payments', [
        'provider_id' => $provider->id,
        'invoice_id'  => $invoice->id,
        'amount'      => 310000,
        'currency'    => 'KES',
        'status'      => Payment::STATUS_PENDING,
        'phone'       => '254712345678',
        'gateway_ref' => 'ws_CO_TEST_123',
    ]);

    // STK endpoint called with whole-shilling amount, normalized phone, shortcode.
    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), '/mpesa/stkpush/v1/processrequest')) {
            return false;
        }

        return (int) $request['Amount'] === 3100
            && $request['PhoneNumber'] === '254712345678'
            && $request['PartyA'] === '254712345678'
            && $request['TransactionType'] === 'CustomerPayBillOnline';
    });
});

test('payment falls back to the provider billing phone when none supplied', function () {
    $this->seed(RoleSeeder::class);
    fakeDarajaAccepted();

    ['user' => $user, 'invoice' => $invoice] = makePayingProvider();

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/billing/invoices/{$invoice->id}/pay")
        ->assertStatus(202)
        ->assertJsonPath('data.phone', '254712345678');
});

test('a non-KES invoice is rejected with 422 and no Daraja call', function () {
    $this->seed(RoleSeeder::class);
    fakeDarajaAccepted();

    ['user' => $user, 'invoice' => $invoice] = makePayingProvider(['currency' => 'USD']);

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/billing/invoices/{$invoice->id}/pay", ['phone' => '0712345678'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('currency');

    Http::assertNothingSent();
    $this->assertDatabaseCount('payments', 0);
});

test('paying an already-paid invoice returns 422', function () {
    $this->seed(RoleSeeder::class);
    fakeDarajaAccepted();

    ['user' => $user, 'invoice' => $invoice] = makePayingProvider(['status' => Invoice::STATUS_PAID, 'paid_at' => now()]);

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/billing/invoices/{$invoice->id}/pay", ['phone' => '0712345678'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('invoice');

    Http::assertNothingSent();
});

test('a rejected STK push marks the payment failed and returns 422', function () {
    $this->seed(RoleSeeder::class);

    Http::fake([
        '*/oauth/v1/generate*' => Http::response(['access_token' => 'fake-token', 'expires_in' => '3599'], 200),
        '*/mpesa/stkpush/v1/processrequest' => Http::response([
            'requestId'     => 'r-1',
            'errorCode'     => '400.002.02',
            'errorMessage'  => 'Bad Request - Invalid Amount',
        ], 400),
    ]);

    ['user' => $user, 'invoice' => $invoice, 'provider' => $provider] = makePayingProvider();

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/billing/invoices/{$invoice->id}/pay", ['phone' => '0712345678'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('payment');

    $this->assertDatabaseHas('payments', [
        'provider_id' => $provider->id,
        'invoice_id'  => $invoice->id,
        'status'      => Payment::STATUS_FAILED,
    ]);
});

// ---------------------------------------------------------------------------
// Authorization / tenant isolation
// ---------------------------------------------------------------------------

test('an agent cannot pay an invoice', function () {
    $this->seed(RoleSeeder::class);
    fakeDarajaAccepted();

    ['invoice' => $invoice, 'provider' => $provider] = makePayingProvider();

    $agent = User::factory()->create(['provider_id' => $provider->id]);
    $agent->assignRole('agent');

    $this->actingAs($agent, 'sanctum')
        ->postJson("/api/billing/invoices/{$invoice->id}/pay", ['phone' => '0712345678'])
        ->assertForbidden();

    Http::assertNothingSent();
});

test('a provider-admin cannot pay another provider invoice (404 via tenant scope)', function () {
    $this->seed(RoleSeeder::class);
    fakeDarajaAccepted();

    // Provider B owns an invoice.
    app(CurrentProvider::class)->set(null);
    $providerB = Provider::factory()->create(['currency' => 'KES']);
    app(CurrentProvider::class)->set($providerB->id);
    $invoiceB = Invoice::factory()->create([
        'provider_id' => $providerB->id,
        'currency'    => 'KES',
        'status'      => Invoice::STATUS_ISSUED,
    ]);

    // Provider A's admin tries to pay it.
    ['user' => $userA] = makePayingProvider();

    $this->actingAs($userA, 'sanctum')
        ->postJson("/api/billing/invoices/{$invoiceB->id}/pay", ['phone' => '0712345678'])
        ->assertNotFound();

    Http::assertNothingSent();
});

// ---------------------------------------------------------------------------
// Callback settlement
// ---------------------------------------------------------------------------

test('a success callback settles the payment, invoice and provider', function () {
    $this->seed(RoleSeeder::class);
    fakeDarajaAccepted('ws_CO_OK_1');

    ['user' => $user, 'invoice' => $invoice, 'provider' => $provider] = makePayingProvider();

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/billing/invoices/{$invoice->id}/pay", ['phone' => '0712345678'])
        ->assertStatus(202);

    // Daraja posts the success callback (no auth, fresh context).
    app(CurrentProvider::class)->set(null);

    $this->postJson('/api/payments/callback', stkCallback('ws_CO_OK_1', 0, [
        'Amount'             => 3100,
        'MpesaReceiptNumber' => 'QABC123XYZ',
        'PhoneNumber'        => 254712345678,
    ]))->assertOk()->assertJsonPath('ResultCode', 0);

    $this->assertDatabaseHas('payments', [
        'gateway_ref'   => 'ws_CO_OK_1',
        'status'        => Payment::STATUS_SUCCESS,
        'mpesa_receipt' => 'QABC123XYZ',
    ]);

    $invoice->refresh();
    expect($invoice->status)->toBe(Invoice::STATUS_PAID);
    expect($invoice->paid_at)->not->toBeNull();

    $provider->refresh();
    expect($provider->status)->toBe(Provider::STATUS_ACTIVE);
});

test('a duplicate success callback is a no-op', function () {
    $this->seed(RoleSeeder::class);
    fakeDarajaAccepted('ws_CO_DUP_1');

    ['user' => $user, 'invoice' => $invoice] = makePayingProvider();

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/billing/invoices/{$invoice->id}/pay", ['phone' => '0712345678'])
        ->assertStatus(202);

    app(CurrentProvider::class)->set(null);

    $body = stkCallback('ws_CO_DUP_1', 0, [
        'MpesaReceiptNumber' => 'RCPT1',
        'Amount'             => 3100,
    ]);

    $this->postJson('/api/payments/callback', $body)->assertOk();
    $firstPaidAt = Invoice::withoutGlobalScopes()->find($invoice->id)->paid_at;

    // Second callback with a different receipt must not change anything.
    $body2 = stkCallback('ws_CO_DUP_1', 0, ['MpesaReceiptNumber' => 'RCPT2', 'Amount' => 3100]);
    $this->postJson('/api/payments/callback', $body2)->assertOk();

    $payment = Payment::withoutGlobalScopes()->where('gateway_ref', 'ws_CO_DUP_1')->first();
    expect($payment->status)->toBe(Payment::STATUS_SUCCESS);
    expect($payment->mpesa_receipt)->toBe('RCPT1'); // unchanged

    expect(Payment::withoutGlobalScopes()->where('gateway_ref', 'ws_CO_DUP_1')->count())->toBe(1);
    expect(Invoice::withoutGlobalScopes()->find($invoice->id)->paid_at->toString())
        ->toBe($firstPaidAt->toString());
});

test('a failure callback marks the payment failed and leaves the invoice unpaid', function () {
    $this->seed(RoleSeeder::class);
    fakeDarajaAccepted('ws_CO_FAIL_1');

    ['user' => $user, 'invoice' => $invoice, 'provider' => $provider] = makePayingProvider();

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/billing/invoices/{$invoice->id}/pay", ['phone' => '0712345678'])
        ->assertStatus(202);

    app(CurrentProvider::class)->set(null);

    $this->postJson('/api/payments/callback', stkCallback('ws_CO_FAIL_1', 1032))
        ->assertOk();

    $this->assertDatabaseHas('payments', [
        'gateway_ref' => 'ws_CO_FAIL_1',
        'status'      => Payment::STATUS_FAILED,
    ]);

    $invoice->refresh();
    expect($invoice->isPaid())->toBeFalse();

    // Provider not promoted to active on failure.
    $provider->refresh();
    expect($provider->status)->toBe(Provider::STATUS_PAST_DUE);
});

test('a callback for an unknown CheckoutRequestID acks with 200', function () {
    $this->seed(RoleSeeder::class);

    $this->postJson('/api/payments/callback', stkCallback('ws_CO_UNKNOWN', 0, ['MpesaReceiptNumber' => 'X']))
        ->assertOk()
        ->assertJsonPath('ResultCode', 0);
});
