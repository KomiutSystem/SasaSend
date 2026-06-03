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
 * The core idea: when a parcel is created, its tracking code must be SMS'd to
 * BOTH the sender and the recipient.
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

test('creating a parcel SMSs the tracking code to both sender and recipient', function () {
    Queue::fake();
    $this->seed(RoleSeeder::class);

    ['pickup' => $pickup] = bootstrapNotifyTenant();

    $token = $this->postJson('/api/auth/login', [
        'email' => 'agent@notify.test', 'password' => 'password',
    ])->assertOk()->json('token');

    $senderPhone    = '+254712000010';
    $recipientPhone = '+254712000011';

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

    Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $job) =>
        $job->to === $recipientPhone && str_contains($job->body, $code));
});

test('marking a parcel ready for pickup SMSs both parties (once)', function () {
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
        'origin_pickup_point_id' => $pickup->id, 'delivery_type' => 'pickup',
        'destination_pickup_point_id' => $pickup->id,
    ])->assertCreated()->json('data.tracking_code');

    // Walk to arrived_at_destination, then mark ready.
    $this->withToken($token)->postJson("/api/parcels/{$code}/receive")->assertOk();
    $this->withToken($token)->postJson("/api/parcels/{$code}/handover")->assertOk();
    $this->withToken($token)->postJson("/api/parcels/{$code}/arrive")->assertOk();
    $this->withToken($token)->postJson("/api/parcels/{$code}/ready")->assertOk();

    Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $j) =>
        $j->to === $recipient && str_contains(strtolower($j->body), 'ready for pickup') && str_contains($j->body, $code));
    Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $j) =>
        $j->to === $sender && str_contains(strtolower($j->body), 'ready') && str_contains($j->body, $code));

    // Idempotency: re-calling /ready is a no-op and sends nothing more.
    $this->withToken($token)->postJson("/api/parcels/{$code}/ready")->assertOk();

    expect(Queue::pushed(SendSmsJob::class, fn (SendSmsJob $j) =>
        $j->to === $recipient && str_contains(strtolower($j->body), 'ready for pickup'))->count())->toBe(1);
});

test('dispatching a parcel out for delivery SMSs both parties', function () {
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

    $this->withToken($token)->postJson("/api/parcels/{$code}/receive")->assertOk();
    $this->withToken($token)->postJson("/api/parcels/{$code}/handover")->assertOk();
    $this->withToken($token)->postJson("/api/parcels/{$code}/arrive")->assertOk();
    $this->withToken($token)->postJson("/api/parcels/{$code}/dispatch")->assertOk();

    Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $j) =>
        $j->to === $recipient && str_contains(strtolower($j->body), 'out for delivery') && str_contains($j->body, $code));
    Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $j) =>
        $j->to === $sender && str_contains(strtolower($j->body), 'out for delivery') && str_contains($j->body, $code));
});
