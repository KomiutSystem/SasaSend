<?php

use App\Jobs\SendSmsJob;
use App\Models\Branch;
use App\Models\Parcel;
use App\Models\Payment;
use App\Models\PickupPoint;
use App\Models\Provider;
use App\Models\SubscriptionPlan;
use App\Models\Till;
use App\Models\TillPayment;
use App\Models\User;
use App\Support\CurrentProvider;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Parcel delivery-fee payments: STK push (settled by the Daraja callback),
 * staff-recorded till payments, and cash. See ParcelPaymentController.
 */

function makeParcelPaymentWorld(): array
{
    $plan = SubscriptionPlan::factory()->create(['currency' => 'KES']);
    $provider = Provider::factory()->create([
        'subscription_plan_id' => $plan->id,
        'currency'             => 'KES',
        'status'               => Provider::STATUS_ACTIVE,
    ]);

    $user = User::factory()->create(['provider_id' => $provider->id]);
    $user->assignRole('provider-admin');

    app(CurrentProvider::class)->set($provider->id);

    $branch = Branch::factory()->create(['provider_id' => $provider->id]);
    $till = Till::factory()->create([
        'provider_id' => $provider->id,
        'branch_id'   => $branch->id,
        'till_number' => '7677937',
        'status'      => Till::STATUS_ACTIVE,
    ]);

    $destination = PickupPoint::create([
        'provider_id' => $provider->id,
        'name'        => 'Githurai 45 Terminus',
        'country'     => 'KE',
        'town'        => 'Githurai',
        'address'     => 'Thika Road',
        'status'      => 'active',
    ]);

    $parcel = Parcel::create([
        'provider_id'                 => $provider->id,
        'sender_name'                 => 'Amina Njeri',
        'sender_phone'                => '+254712345678',
        'recipient_name'              => 'Brian Otieno',
        'recipient_phone'             => '+254798765432',
        'delivery_type'               => 'pickup',
        'destination_pickup_point_id' => $destination->id,
        'delivery_fee'                => 15000, // KES 150
    ]);

    return compact('provider', 'user', 'parcel', 'till');
}

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    // Booking notifications are queued (fire-and-forget). Fake the queue so
    // SendSmsJob is recorded rather than run against the live SMS gateway
    // (tests run QUEUE_CONNECTION=sync) — and so we can assert WHEN it fires.
    Queue::fake();
});

// ---------------------------------------------------------------------------
// STK push
// ---------------------------------------------------------------------------

test('staff can send an STK prompt for the delivery fee; parcel goes pending', function () {
    ['user' => $user, 'parcel' => $parcel, 'till' => $till] = makeParcelPaymentWorld();
    fakeDarajaAccepted('ws_CO_PARCEL_1');

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/pay/stk")
        ->assertStatus(202)
        ->assertJsonPath('payment_status', 'pending');

    $payment = Payment::withoutGlobalScopes()->where('parcel_id', $parcel->id)->first();
    expect($payment)->not->toBeNull();
    expect($payment->amount)->toBe(15000);
    expect($payment->status)->toBe(Payment::STATUS_PENDING);
    expect($payment->gateway_ref)->toBe('ws_CO_PARCEL_1');
    expect($parcel->fresh()->payment_status)->toBe(Parcel::PAYMENT_PENDING);

    // The push must be Buy-Goods style: PartyB = the branch TILL number.
    Http::assertSent(function ($request) use ($till) {
        return str_contains($request->url(), 'stkpush')
            && $request['PartyB'] === $till->till_number;
    });
});

test('the Daraja success callback settles the parcel and logs a payment event', function () {
    ['user' => $user, 'parcel' => $parcel] = makeParcelPaymentWorld();
    fakeDarajaAccepted('ws_CO_PARCEL_OK');

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/pay/stk")
        ->assertStatus(202);

    // The prompt is out but nothing is paid yet — the customer must NOT be
    // told about the parcel until the money actually lands.
    Queue::assertNotPushed(SendSmsJob::class);

    // Daraja posts the outcome (public route, fresh unauthenticated context).
    $this->postJson('/api/payments/callback', stkCallback('ws_CO_PARCEL_OK', 0, [
        'MpesaReceiptNumber' => 'TGH7SK61SV',
        'Amount'             => 150,
    ]))->assertOk();

    $parcel = $parcel->fresh();
    expect($parcel->payment_status)->toBe(Parcel::PAYMENT_PAID);
    expect($parcel->payment_method)->toBe('stk');
    expect($parcel->payment_ref)->toBe('TGH7SK61SV');
    expect($parcel->paid_at)->not->toBeNull();
    expect($parcel->trackingEvents()->where('type', 'payment')->exists())->toBeTrue();

    // Only NOW does the booking SMS go out — to both parties, with the code.
    Queue::assertPushed(SendSmsJob::class, 2);
    Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $j) =>
        $j->to === $parcel->sender_phone && str_contains($j->body, $parcel->tracking_code));
    // The recipient's message carries the tracking code AND the bundled delivery
    // code — and a matching DeliveryOtp row is minted at settlement, once.
    Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $j) =>
        $j->to === $parcel->recipient_phone
        && str_contains($j->body, $parcel->tracking_code)
        && preg_match('/delivery code is \d{6}/', $j->body) === 1);
    expect(\App\Models\DeliveryOtp::withoutGlobalScopes()->where('parcel_id', $parcel->id)->count())->toBe(1);

    // It must also appear on the till ledger (Payments page) routed to the
    // branch till that received it, so admin + that branch manager can see it.
    $tp = TillPayment::withoutGlobalScopes()->where('trans_id', 'TGH7SK61SV')->first();
    expect($tp)->not->toBeNull();
    expect($tp->till_id)->not->toBeNull();
    expect($tp->branch_id)->not->toBeNull();
    expect($tp->amount)->toBe(15000);
    expect($tp->bill_ref)->toBe($parcel->tracking_code);
});

test('an STK parcel payment is visible on the Payments (till) list', function () {
    ['user' => $user, 'parcel' => $parcel] = makeParcelPaymentWorld();
    fakeDarajaAccepted('ws_CO_PARCEL_LIST');

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/pay/stk")
        ->assertStatus(202);

    $this->postJson('/api/payments/callback', stkCallback('ws_CO_PARCEL_LIST', 0, [
        'MpesaReceiptNumber' => 'QWE123RTY4',
        'Amount'             => 150,
    ]))->assertOk();

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/till-payments')
        ->assertOk()
        ->assertJsonFragment(['trans_id' => 'QWE123RTY4'])
        ->assertJsonPath('meta.total_amount', 15000);
});

test('a failed/cancelled callback fails the payment and returns the parcel to unpaid', function () {
    ['user' => $user, 'parcel' => $parcel] = makeParcelPaymentWorld();
    fakeDarajaAccepted('ws_CO_PARCEL_NO');

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/pay/stk")
        ->assertStatus(202);

    $this->postJson('/api/payments/callback', stkCallback('ws_CO_PARCEL_NO', 1032))->assertOk();

    expect(Payment::withoutGlobalScopes()->where('parcel_id', $parcel->id)->first()->status)
        ->toBe(Payment::STATUS_FAILED);
    // Back to unpaid so staff can retry via STK, till or cash.
    expect($parcel->fresh()->payment_status)->toBe(Parcel::PAYMENT_UNPAID);

    // No money landed, so no booking SMS should have gone out.
    Queue::assertNotPushed(SendSmsJob::class);
});

test('STK is refused when the parcel has no delivery fee', function () {
    ['user' => $user, 'parcel' => $parcel] = makeParcelPaymentWorld();
    $parcel->forceFill(['delivery_fee' => 0])->save();

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/pay/stk")
        ->assertStatus(422)
        ->assertJsonValidationErrors('delivery_fee');
});

test('STK is refused when already paid', function () {
    ['user' => $user, 'parcel' => $parcel] = makeParcelPaymentWorld();
    $parcel->markFeePaid('cash');

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/pay/stk")
        ->assertStatus(422)
        ->assertJsonValidationErrors('payment');
});

// ---------------------------------------------------------------------------
// Manual settlement (till / cash)
// ---------------------------------------------------------------------------

test('staff record a till payment with the M-Pesa code; parcel is paid', function () {
    ['user' => $user, 'parcel' => $parcel] = makeParcelPaymentWorld();

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/pay/record", [
            'method' => 'till',
            'ref'    => 'TGH1AB23CD',
        ])
        ->assertOk()
        ->assertJsonPath('payment_status', 'paid');

    $parcel = $parcel->fresh();
    expect($parcel->payment_method)->toBe('till');
    expect($parcel->payment_ref)->toBe('TGH1AB23CD');

    // A recorded till payment lands on the till ledger too.
    $tp = TillPayment::withoutGlobalScopes()->where('trans_id', 'TGH1AB23CD')->first();
    expect($tp)->not->toBeNull();
    expect($tp->bill_ref)->toBe($parcel->tracking_code);
    expect($tp->amount)->toBe(15000);

    // Recording the payment is what announces the parcel to both parties.
    Queue::assertPushed(SendSmsJob::class, 2);
});

test('a cash payment does NOT create a till-ledger row', function () {
    ['user' => $user, 'parcel' => $parcel] = makeParcelPaymentWorld();

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/pay/record", ['method' => 'cash'])
        ->assertOk();

    expect(TillPayment::withoutGlobalScopes()->count())->toBe(0);
});

test('a till payment requires the M-Pesa transaction code', function () {
    ['user' => $user, 'parcel' => $parcel] = makeParcelPaymentWorld();

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/pay/record", ['method' => 'till'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('ref');
});

test('staff record a cash payment without a reference', function () {
    ['user' => $user, 'parcel' => $parcel] = makeParcelPaymentWorld();

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/pay/record", ['method' => 'cash'])
        ->assertOk();

    expect($parcel->fresh()->payment_method)->toBe('cash');

    // Cash settlement (rare walk-up / COD) also announces the parcel.
    Queue::assertPushed(SendSmsJob::class, 2);
});

test('recording a payment twice is rejected', function () {
    ['user' => $user, 'parcel' => $parcel] = makeParcelPaymentWorld();

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/pay/record", ['method' => 'cash'])
        ->assertOk();

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/pay/record", ['method' => 'cash'])
        ->assertStatus(422);
});

test('a rider can record a cash payment (door-delivery COD)', function () {
    ['provider' => $provider, 'parcel' => $parcel] = makeParcelPaymentWorld();

    $rider = User::factory()->create(['provider_id' => $provider->id]);
    $rider->assignRole('rider');

    $this->actingAs($rider, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/pay/record", ['method' => 'cash'])
        ->assertOk();
});
