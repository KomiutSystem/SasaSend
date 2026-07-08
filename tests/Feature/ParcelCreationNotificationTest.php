<?php

use App\Jobs\SendSmsJob;
use App\Models\PickupPoint;
use App\Models\Provider;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\CurrentProvider;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;

/**
 * Booking notifications: the tracking code is SMS'd to BOTH the sender and the
 * recipient — but only once there's nothing left to pay. A fee-bearing parcel
 * is announced when its delivery fee is settled (see ParcelPaymentTest); a
 * fee-free parcel has nothing to wait for, so it is announced at creation,
 * which is what these tests cover.
 */

if (! function_exists('bootstrapNotifyTenant')) {
    /**
     * @return array{provider: Provider, agent: User, pickup: PickupPoint}
     */
    function bootstrapNotifyTenant(): array
    {
        $plan = SubscriptionPlan::factory()->create();
        $provider = Provider::factory()->create([
            'slug' => 'notify-co', 'country' => 'KE', 'currency' => 'KES',
            'subscription_plan_id' => $plan->id,
        ]);

        $agent = User::factory()->create([
            'provider_id' => $provider->id, 'email' => 'agent@notify.test',
            'password' => Hash::make('password'),
        ]);
        $agent->assignRole('agent');

        app(CurrentProvider::class)->set($provider->id);
        $pickup = PickupPoint::create([
            'name' => 'Hub', 'country' => 'KE', 'town' => 'Nairobi',
            'address' => 'CBD', 'status' => 'active',
        ]);
        app(CurrentProvider::class)->set(null);

        return compact('provider', 'agent', 'pickup');
    }
}

test('creating a fee-free parcel SMSs the tracking code to both sender and recipient at booking', function () {
    Queue::fake();
    $this->seed(RoleSeeder::class);

    ['pickup' => $pickup] = bootstrapNotifyTenant();

    $token = $this->postJson('/api/auth/login', [
        'email' => 'agent@notify.test', 'password' => 'password',
    ])->assertOk()->json('token');

    $senderPhone    = '+254712000010';
    $recipientPhone = '+254712000011';

    // No delivery_fee → nothing to collect → announced at creation.
    $res = $this->withToken($token)->postJson('/api/parcels', [
        'sender_name'                 => 'Alice Sender',
        'sender_phone'                => $senderPhone,
        'recipient_name'              => 'Bob Recipient',
        'recipient_phone'             => $recipientPhone,
        'origin_pickup_point_id'      => $pickup->id,
        'delivery_type'               => 'pickup',
        'destination_pickup_point_id' => $pickup->id,
        'declared_value'              => 25000,
    ])->assertCreated();

    $code = $res->json('data.tracking_code');
    expect($code)->not->toBeNull();

    // Exactly two SMS jobs: one to the sender, one to the recipient, each
    // carrying the tracking code.
    Queue::assertPushed(SendSmsJob::class, 2);

    Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $job) =>
        $job->to === $senderPhone && str_contains($job->body, $code));

    // The recipient's message ALSO carries the 6-digit delivery code, bundled
    // from the OTP — so no separate "delivery code" SMS is ever needed.
    Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $job) =>
        $job->to === $recipientPhone
        && str_contains($job->body, $code)
        && preg_match('/delivery code is \d{6}/', $job->body) === 1);

    // And a single matching DeliveryOtp row now exists for the parcel.
    $parcel = \App\Models\Parcel::withoutGlobalScopes()->where('tracking_code', $code)->first();
    expect(\App\Models\DeliveryOtp::withoutGlobalScopes()->where('parcel_id', $parcel->id)->count())->toBe(1);
});

test('the delivery code bundled into the booking SMS confirms delivery — no separate OTP needed', function () {
    Queue::fake();
    $this->seed(RoleSeeder::class);
    ['pickup' => $pickup] = bootstrapNotifyTenant();

    $token = $this->postJson('/api/auth/login', [
        'email' => 'agent@notify.test', 'password' => 'password',
    ])->assertOk()->json('token');

    $sender    = '+254712000010';
    $recipient = '+254712000011';

    $code = $this->withToken($token)->postJson('/api/parcels', [
        'sender_name' => 'Alice', 'sender_phone' => $sender,
        'recipient_name' => 'Bob', 'recipient_phone' => $recipient,
        'origin_pickup_point_id' => $pickup->id, 'delivery_type' => 'pickup',
        'destination_pickup_point_id' => $pickup->id,
    ])->assertCreated()->json('data.tracking_code');

    // Pull the delivery code straight out of the recipient's booking SMS —
    // this is exactly what the recipient reads off their phone at the counter.
    $otpCode = null;
    Queue::assertPushed(SendSmsJob::class, function (SendSmsJob $job) use ($recipient, &$otpCode) {
        if ($job->to === $recipient && preg_match('/delivery code is (\d{6})/', $job->body, $m)) {
            $otpCode = $m[1];

            return true;
        }

        return false;
    });
    expect($otpCode)->not->toBeNull();

    // Security guard: the delivery code must NEVER ride on the SENDER's message.
    // Recipient-only possession is the entire proof-of-delivery guarantee — a
    // future edit that "helpfully" texts it to both parties must fail here.
    Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $job) =>
        $job->to === $sender && ! str_contains($job->body, $otpCode));

    // Walk to ready_for_pickup, then confirm with that very code — WITHOUT ever
    // calling POST /otp. The booking code is the delivery code.
    $this->withToken($token)->postJson("/api/parcels/{$code}/receive")->assertOk();
    $this->withToken($token)->postJson("/api/parcels/{$code}/handover")->assertOk();
    $this->withToken($token)->postJson("/api/parcels/{$code}/arrive")->assertOk();
    $this->withToken($token)->postJson("/api/parcels/{$code}/ready")->assertOk();

    $this->withToken($token)->postJson("/api/parcels/{$code}/confirm", ['code' => $otpCode])->assertOk();

    expect(\App\Models\Parcel::withoutGlobalScopes()->where('tracking_code', $code)->first()->state)
        ->toBe(\App\Enums\ParcelState::Delivered);
});

test('a parcel WITH a delivery fee is NOT announced at creation — only once it is paid', function () {
    Queue::fake();
    $this->seed(RoleSeeder::class);

    ['pickup' => $pickup] = bootstrapNotifyTenant();

    $token = $this->postJson('/api/auth/login', [
        'email' => 'agent@notify.test', 'password' => 'password',
    ])->assertOk()->json('token');

    // A chargeable delivery fee (KES 150 in minor units) means the customer
    // must pay before anyone is texted — booking is silent.
    $this->withToken($token)->postJson('/api/parcels', [
        'sender_name'                 => 'Alice Sender',
        'sender_phone'                => '+254712000010',
        'recipient_name'              => 'Bob Recipient',
        'recipient_phone'             => '+254712000011',
        'origin_pickup_point_id'      => $pickup->id,
        'delivery_type'               => 'pickup',
        'destination_pickup_point_id' => $pickup->id,
        'delivery_fee'                => 15000,
    ])->assertCreated();

    // No SMS at booking — it waits for payment (STK / till / cash).
    Queue::assertNotPushed(SendSmsJob::class);
});

test('intermediate milestones send no SMS; ready-for-pickup texts the recipient only', function () {
    Queue::fake();
    $this->seed(RoleSeeder::class);
    ['pickup' => $pickup] = bootstrapNotifyTenant();

    $token = $this->postJson('/api/auth/login', [
        'email' => 'agent@notify.test', 'password' => 'password',
    ])->assertOk()->json('token');

    $sender    = '+254712000010';
    $recipient = '+254712000011';

    $code = $this->withToken($token)->postJson('/api/parcels', [
        'sender_name' => 'Alice', 'sender_phone' => $sender,
        'recipient_name' => 'Bob', 'recipient_phone' => $recipient,
        'origin_pickup_point_id' => $pickup->id, 'delivery_type' => 'pickup',
        'destination_pickup_point_id' => $pickup->id,
    ])->assertCreated()->json('data.tracking_code');

    // Creation (fee-free) sends exactly two messages (sender + recipient).
    Queue::assertPushed(SendSmsJob::class, 2);

    // The intermediate milestones are hidden from staff now but remain valid
    // transitions for legacy parcels — and they still add NO SMS.
    $this->withToken($token)->postJson("/api/parcels/{$code}/receive")->assertOk();
    $this->withToken($token)->postJson("/api/parcels/{$code}/handover")->assertOk();
    $this->withToken($token)->postJson("/api/parcels/{$code}/arrive")->assertOk();
    Queue::assertPushed(SendSmsJob::class, 2);

    // Ready-for-pickup is the one mid-journey milestone that notifies — the
    // RECIPIENT only, that the parcel has arrived and is ready to collect.
    $this->withToken($token)->postJson("/api/parcels/{$code}/ready")->assertOk();
    Queue::assertPushed(SendSmsJob::class, 3);
    Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $j) =>
        $j->to === $recipient && str_contains(strtolower($j->body), 'ready for collection'));
    // The sender is NOT told about this milestone.
    Queue::assertNotPushed(SendSmsJob::class, fn (SendSmsJob $j) =>
        $j->to === $sender && str_contains(strtolower($j->body), 'ready for collection'));
});

test('a paid parcel goes created -> ready-for-pickup directly and mints no new delivery code', function () {
    Queue::fake();
    $this->seed(RoleSeeder::class);
    ['pickup' => $pickup] = bootstrapNotifyTenant();

    $token = $this->postJson('/api/auth/login', [
        'email' => 'agent@notify.test', 'password' => 'password',
    ])->assertOk()->json('token');

    $sender    = '+254712000010';
    $recipient = '+254712000011';

    // Fee-free → settled at booking: 2 booking SMS + exactly one delivery code.
    $code = $this->withToken($token)->postJson('/api/parcels', [
        'sender_name' => 'Alice', 'sender_phone' => $sender,
        'recipient_name' => 'Bob', 'recipient_phone' => $recipient,
        'origin_pickup_point_id' => $pickup->id, 'delivery_type' => 'pickup',
        'destination_pickup_point_id' => $pickup->id,
    ])->assertCreated()->json('data.tracking_code');

    $parcel = \App\Models\Parcel::withoutGlobalScopes()->where('tracking_code', $code)->first();
    expect(\App\Models\DeliveryOtp::withoutGlobalScopes()->where('parcel_id', $parcel->id)->count())->toBe(1);

    // Collapsed flow: created -> ready_for_pickup with no receive/handover/arrive.
    $this->withToken($token)->postJson("/api/parcels/{$code}/ready")
        ->assertOk()->assertJsonPath('data.state', 'ready_for_pickup');

    // One new SMS, to the recipient only...
    Queue::assertPushed(SendSmsJob::class, 3);
    Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $j) =>
        $j->to === $recipient && str_contains(strtolower($j->body), 'ready for collection'));

    // ...and CRUCIALLY no new delivery code was minted — the recipient uses the
    // one code they already hold from the booking SMS (verify() picks the latest
    // unconfirmed OTP, so a second code here would silently break confirmation).
    expect(\App\Models\DeliveryOtp::withoutGlobalScopes()->where('parcel_id', $parcel->id)->count())->toBe(1);
});

test('a fee parcel marked ready before payment sends NO SMS', function () {
    Queue::fake();
    $this->seed(RoleSeeder::class);
    ['pickup' => $pickup] = bootstrapNotifyTenant();

    $token = $this->postJson('/api/auth/login', [
        'email' => 'agent@notify.test', 'password' => 'password',
    ])->assertOk()->json('token');

    // Chargeable fee, left UNPAID → booking is silent (no code exists yet).
    $code = $this->withToken($token)->postJson('/api/parcels', [
        'sender_name' => 'Alice', 'sender_phone' => '+254712000010',
        'recipient_name' => 'Bob', 'recipient_phone' => '+254712000011',
        'origin_pickup_point_id' => $pickup->id, 'delivery_type' => 'pickup',
        'destination_pickup_point_id' => $pickup->id,
        'delivery_fee' => 15000,
    ])->assertCreated()->json('data.tracking_code');

    Queue::assertNotPushed(SendSmsJob::class);

    // Marking it ready while unpaid must stay silent — the fee isn't settled, so
    // there's no booking SMS and no delivery code to reference. Belt-and-braces
    // behind the dashboard, which hides the action until payment lands.
    $this->withToken($token)->postJson("/api/parcels/{$code}/ready")->assertOk();
    Queue::assertNotPushed(SendSmsJob::class);
});

test('all customer SMS carry the courier brand name, never the platform name', function () {
    Queue::fake();
    $this->seed(RoleSeeder::class);

    // A white-label tenant with its own brand. Its customers must see THIS name.
    $plan = SubscriptionPlan::factory()->create();
    $provider = Provider::factory()->create([
        'slug' => 'acme-co', 'subdomain' => 'acme-co',
        'name' => 'Acme Legal Holdings Ltd', 'display_name' => 'Acme Couriers',
        'country' => 'KE', 'currency' => 'KES', 'subscription_plan_id' => $plan->id,
    ]);
    $agent = User::factory()->create([
        'provider_id' => $provider->id, 'email' => 'agent@acme.test',
        'password' => Hash::make('password'),
    ]);
    $agent->assignRole('agent');

    app(CurrentProvider::class)->set($provider->id);
    $pickup = PickupPoint::create([
        'name' => 'Hub', 'country' => 'KE', 'town' => 'Nairobi',
        'address' => 'CBD', 'status' => 'active',
    ]);
    app(CurrentProvider::class)->set(null);

    $token = $this->postJson('/api/auth/login', [
        'email' => 'agent@acme.test', 'password' => 'password',
    ])->assertOk()->json('token');

    $code = $this->withToken($token)->postJson('/api/parcels', [
        'sender_name' => 'Alice', 'sender_phone' => '+254712000010',
        'recipient_name' => 'Bob', 'recipient_phone' => '+254712000011',
        'origin_pickup_point_id' => $pickup->id, 'delivery_type' => 'pickup',
        'destination_pickup_point_id' => $pickup->id,
    ])->assertCreated()->json('data.tracking_code');

    // Creation notifications are branded with the courier name, not "SasaSend".
    Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $j) =>
        str_contains($j->body, 'Acme Couriers') && ! str_contains($j->body, 'SasaSend'));

    // Walk to ready_for_pickup, then the OTP delivery code must also be branded.
    $this->withToken($token)->postJson("/api/parcels/{$code}/receive")->assertOk();
    $this->withToken($token)->postJson("/api/parcels/{$code}/handover")->assertOk();
    $this->withToken($token)->postJson("/api/parcels/{$code}/arrive")->assertOk();
    $this->withToken($token)->postJson("/api/parcels/{$code}/ready")->assertOk();
    $this->withToken($token)->postJson("/api/parcels/{$code}/otp")->assertCreated();

    Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $j) =>
        str_contains($j->body, 'Acme Couriers delivery code') && ! str_contains($j->body, 'SasaSend'));
});

test('confirming delivery SMSs both parties that the parcel was delivered', function () {
    Queue::fake();
    $this->seed(RoleSeeder::class);
    ['pickup' => $pickup] = bootstrapNotifyTenant();

    $token = $this->postJson('/api/auth/login', [
        'email' => 'agent@notify.test', 'password' => 'password',
    ])->assertOk()->json('token');

    $sender = '+254712000010';
    $recipient = '+254712000011';

    $code = $this->withToken($token)->postJson('/api/parcels', [
        'sender_name' => 'Alice', 'sender_phone' => $sender,
        'recipient_name' => 'Bob', 'recipient_phone' => $recipient,
        'origin_pickup_point_id' => $pickup->id, 'delivery_type' => 'door',
        'destination_address' => '12 River Road, Nairobi',
    ])->assertCreated()->json('data.tracking_code');

    // Drive to out_for_delivery.
    $this->withToken($token)->postJson("/api/parcels/{$code}/receive")->assertOk();
    $this->withToken($token)->postJson("/api/parcels/{$code}/handover")->assertOk();
    $this->withToken($token)->postJson("/api/parcels/{$code}/arrive")->assertOk();
    $this->withToken($token)->postJson("/api/parcels/{$code}/dispatch")->assertOk();

    // Plant a known OTP code, then confirm delivery.
    $parcel = \App\Models\Parcel::withoutGlobalScopes()->where('tracking_code', $code)->first();
    \App\Models\DeliveryOtp::create([
        'provider_id'     => $parcel->provider_id,
        'parcel_id'       => $parcel->id,
        'recipient_phone' => $parcel->recipient_phone,
        'code_hash'       => Hash::make('123456'),
        'expires_at'      => now()->addMinutes(30),
        'confirmed_at'    => null,
        'attempts'        => 0,
    ]);

    $this->withToken($token)->postJson("/api/parcels/{$code}/confirm", ['code' => '123456'])->assertOk();

    // The closing notification: both parties told it was delivered.
    Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $j) =>
        $j->to === $recipient && str_contains(strtolower($j->body), 'delivered') && str_contains($j->body, $code));
    Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $j) =>
        $j->to === $sender && str_contains(strtolower($j->body), 'delivered') && str_contains($j->body, $code));
});
