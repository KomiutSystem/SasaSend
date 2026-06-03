<?php

use App\Models\DeliveryOtp;
use App\Models\PickupPoint;
use App\Models\Provider;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Sms\SmsGateway;
use App\Services\Sms\SmsResult;
use App\Support\CurrentProvider;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * Full end-to-end happy path proving every module is wired together:
 *
 *   login → create parcel → receive → handover → arrive → ready
 *         → issue OTP (SMS faked) → confirm with the right code
 *         → parcel Delivered with a complete tracking-event timeline.
 *
 * Plus the headline tenant-isolation guarantee: Provider A cannot read
 * Provider B's parcels.
 */

/**
 * Build a provider on a plan, with an admin + agent and one pickup point.
 *
 * @return array{provider: Provider, admin: User, agent: User, pickup: PickupPoint}
 */
function bootstrapTenant(string $slug, string $adminEmail, string $agentEmail): array
{
    $plan = SubscriptionPlan::factory()->create([
        'monthly_price'      => 500000,
        'currency'           => 'KES',
        'parcel_quota'       => 1000,
        'overage_unit_price' => 1000,
    ]);

    $provider = Provider::factory()->create([
        'slug'                 => $slug,
        'country'              => 'KE',
        'currency'             => 'KES',
        'subscription_plan_id' => $plan->id,
    ]);

    $admin = User::factory()->create(['provider_id' => $provider->id, 'email' => $adminEmail, 'password' => Hash::make('password')]);
    $admin->assignRole('provider-admin');

    $agent = User::factory()->create(['provider_id' => $provider->id, 'email' => $agentEmail, 'password' => Hash::make('password')]);
    $agent->assignRole('agent');

    app(CurrentProvider::class)->set($provider->id);
    $pickup = PickupPoint::create([
        'name'    => "Hub {$slug}",
        'country' => 'KE',
        'town'    => 'Nairobi',
        'address' => 'CBD',
        'status'  => 'active',
    ]);
    app(CurrentProvider::class)->set(null);

    return compact('provider', 'admin', 'agent', 'pickup');
}

function fakeSmsGateway(): void
{
    $mock = Mockery::mock(SmsGateway::class);
    $mock->shouldReceive('send')->andReturn(SmsResult::success('E2E-MSG-1'));
    app()->instance(SmsGateway::class, $mock);
}

test('full delivery lifecycle from login through OTP-confirmed delivery', function () {
    $this->seed(RoleSeeder::class);
    fakeSmsGateway();

    ['provider' => $provider, 'admin' => $admin, 'agent' => $agent, 'pickup' => $pickup] =
        bootstrapTenant('e2e-co', 'admin@e2e.test', 'agent@e2e.test');

    // 1. Login as the agent to obtain a token.
    $login = $this->postJson('/api/auth/login', [
        'email'    => 'agent@e2e.test',
        'password' => 'password',
    ])->assertOk();

    $token = $login->json('token');
    expect($token)->not->toBeNull();

    $auth = fn () => $this->withToken($token);

    // 2. Create a parcel (pickup delivery to the same hub).
    $create = $auth()->postJson('/api/parcels', [
        'sender_name'                 => 'Alice Sender',
        'sender_phone'                => '+254712000010',
        'recipient_name'              => 'Bob Recipient',
        'recipient_phone'             => '+254712000011',
        'origin_pickup_point_id'      => $pickup->id,
        'delivery_type'               => 'pickup',
        'destination_pickup_point_id' => $pickup->id,
        'declared_value'              => 25000,
    ])->assertCreated();

    $code = $create->json('data.tracking_code');
    expect($code)->not->toBeNull();
    $create->assertJsonPath('data.state', 'created');

    // 3. Walk the state machine: receive → handover → arrive → ready.
    $auth()->postJson("/api/parcels/{$code}/receive")->assertOk()
        ->assertJsonPath('data.state', 'received_at_origin');
    $auth()->postJson("/api/parcels/{$code}/handover")->assertOk()
        ->assertJsonPath('data.state', 'in_transit');
    $auth()->postJson("/api/parcels/{$code}/arrive")->assertOk()
        ->assertJsonPath('data.state', 'arrived_at_destination');
    $auth()->postJson("/api/parcels/{$code}/ready")->assertOk()
        ->assertJsonPath('data.state', 'ready_for_pickup');

    // 4. Issue an OTP (SMS is faked — no live send).
    $auth()->postJson("/api/parcels/{$code}/otp")->assertCreated();

    // Pull the issued OTP and inject a known plaintext so we can confirm it.
    $otp = DeliveryOtp::withoutGlobalScopes()->where('recipient_phone', '+254712000011')->latest('id')->firstOrFail();
    $otp->update(['code_hash' => Hash::make('424242')]);

    // 5. Confirm with the correct code → Delivered.
    $auth()->postJson("/api/parcels/{$code}/confirm", ['code' => '424242'])
        ->assertOk()
        ->assertJsonPath('message', 'Delivery confirmed.')
        ->assertJsonPath('data.state', 'delivered');

    // 6. Assert the full tracking-event timeline is recorded.
    $events = $auth()->getJson("/api/parcels/{$code}/events")->assertOk()->json('data');
    $types  = collect($events)->pluck('type')->all();

    expect($types)->toContain('parcel_created');
    // Each of the four transitions plus the final delivery confirmation are
    // recorded as state_changed events (5 transitions total).
    expect(collect($types)->filter(fn ($t) => $t === 'state_changed')->count())
        ->toBeGreaterThanOrEqual(5);

    // 7. Public tracking endpoint shows the delivered parcel (no auth).
    $this->getJson("/api/track/{$code}")
        ->assertOk()
        ->assertJsonPath('data.state', 'delivered');
});

test('Provider A cannot read Provider B parcels', function () {
    $this->seed(RoleSeeder::class);
    fakeSmsGateway();

    ['admin' => $adminA] = bootstrapTenant('tenant-a', 'a@iso.test', 'aa@iso.test');
    ['provider' => $providerB, 'agent' => $agentB, 'pickup' => $pickupB] =
        bootstrapTenant('tenant-b', 'b@iso.test', 'bb@iso.test');

    // Provider B's agent creates a parcel.
    $loginB = $this->postJson('/api/auth/login', ['email' => 'bb@iso.test', 'password' => 'password'])->assertOk();
    $tokenB = $loginB->json('token');

    $codeB = $this->withToken($tokenB)->postJson('/api/parcels', [
        'sender_name'                 => 'B Sender',
        'sender_phone'                => '+254712000020',
        'recipient_name'              => 'B Recipient',
        'recipient_phone'             => '+254712000021',
        'origin_pickup_point_id'      => $pickupB->id,
        'delivery_type'               => 'pickup',
        'destination_pickup_point_id' => $pickupB->id,
    ])->assertCreated()->json('data.tracking_code');

    // Provider A logs in and tries to read B's parcel → hidden by the global
    // scope → 404 (not found), never a 200 leak.
    $this->app['auth']->forgetGuards();
    $loginA = $this->postJson('/api/auth/login', ['email' => 'a@iso.test', 'password' => 'password'])->assertOk();
    $tokenA = $loginA->json('token');

    $this->withToken($tokenA)->getJson("/api/parcels/{$codeB}")->assertNotFound();

    // A's parcel list does not include B's parcel.
    $list = $this->withToken($tokenA)->getJson('/api/parcels')->assertOk()->json('data');
    expect(collect($list)->pluck('tracking_code'))->not->toContain($codeB);
});
