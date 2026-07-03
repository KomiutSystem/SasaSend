<?php

use App\Enums\ParcelState;
use App\Events\RiderLocationUpdated;
use App\Models\Parcel;
use App\Models\ParcelLocationPing;
use App\Models\PickupPoint;
use App\Models\Provider;
use App\Models\Rider;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\CurrentProvider;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;

/**
 * Real-time rider tracking (spec §11):
 *   - provider staff assign a rider + mint a capability token
 *   - rider PWA posts GPS (token auth) only while out_for_delivery
 *   - each ping broadcasts on parcel.{code} with NO rider PII
 *   - public latest-location exposed only during active delivery
 *   - cross-tenant assignment is rejected
 */

if (! function_exists('bootstrapTrackingTenant')) {
    /**
     * @return array{provider: Provider, agent: User, rider: Rider, pickup: PickupPoint}
     */
    function bootstrapTrackingTenant(string $slug, string $agentEmail): array
    {
        $plan = SubscriptionPlan::factory()->create();

        $provider = Provider::factory()->create([
            'slug'                 => $slug,
            'country'              => 'KE',
            'currency'             => 'KES',
            'subscription_plan_id' => $plan->id,
        ]);

        $agent = User::factory()->create([
            'provider_id' => $provider->id,
            'email'       => $agentEmail,
            'password'    => Hash::make('password'),
        ]);
        $agent->assignRole('agent');

        app(CurrentProvider::class)->set($provider->id);
        $pickup = PickupPoint::create([
            'name' => "Hub {$slug}", 'country' => 'KE', 'town' => 'Nairobi',
            'address' => 'CBD', 'status' => 'active',
        ]);
        $rider = Rider::create([
            'name' => "Rider {$slug}", 'phone' => '+254712345678', 'status' => 'active',
        ]);
        app(CurrentProvider::class)->set(null);

        return compact('provider', 'agent', 'rider', 'pickup');
    }
}

if (! function_exists('makeTrackableParcel')) {
    function makeTrackableParcel(Provider $provider, PickupPoint $pickup, ParcelState $state = ParcelState::OutForDelivery): Parcel
    {
        app(CurrentProvider::class)->set($provider->id);
        $parcel = Parcel::factory()->doorDelivery()->create([
            'provider_id'            => $provider->id,
            'origin_pickup_point_id' => $pickup->id,
            'state'                  => $state,
        ]);
        app(CurrentProvider::class)->set(null);

        return $parcel;
    }
}

function tokenFor(string $email): string
{
    return test()->postJson('/api/auth/login', ['email' => $email, 'password' => 'password'])
        ->assertOk()->json('token');
}

test('provider staff can assign a rider and receive a delivery token + link', function () {
    $this->seed(RoleSeeder::class);
    ['provider' => $p, 'rider' => $rider, 'pickup' => $pickup] =
        bootstrapTrackingTenant('track-co', 'agent@track.test');

    $parcel = makeTrackableParcel($p, $pickup);
    $token = tokenFor('agent@track.test');

    $res = $this->withToken($token)
        ->postJson("/api/parcels/{$parcel->tracking_code}/assign-rider", ['rider_id' => $rider->id])
        ->assertCreated();

    expect($res->json('data.delivery_token'))->not->toBeNull();
    expect($res->json('data.rider_link'))->toContain('/rider/');
    expect($res->json('data.assigned_rider_id'))->toBe($rider->id);

    $this->assertDatabaseHas('parcels', [
        'id'                => $parcel->id,
        'assigned_rider_id' => $rider->id,
    ]);
});

test('rider posts GPS while out for delivery → ping stored and broadcast carries no PII', function () {
    Event::fake([RiderLocationUpdated::class]);
    $this->seed(RoleSeeder::class);

    ['provider' => $p, 'rider' => $rider, 'pickup' => $pickup] =
        bootstrapTrackingTenant('track-co', 'agent@track.test');
    $parcel = makeTrackableParcel($p, $pickup);

    app(CurrentProvider::class)->set($p->id);
    $deliveryToken = $parcel->assignRider($rider);
    app(CurrentProvider::class)->set(null);

    $this->postJson("/api/rider/{$deliveryToken}/location", [
        'lat' => -1.2921, 'lng' => 36.8219, 'accuracy' => 5.0,
    ])->assertCreated()->assertJson(['status' => 'ok']);

    $this->assertDatabaseHas('parcel_location_pings', [
        'parcel_id' => $parcel->id,
        'rider_id'  => $rider->id,
    ]);

    Event::assertDispatched(RiderLocationUpdated::class, function ($e) use ($parcel) {
        // Broadcast on the parcel's PRIVATE (tenant-only) channel, keyed by id.
        expect($e->broadcastOn()[0]->name)->toBe('private-parcel.'.$parcel->id);
        // Payload is GPS-only — never the rider's identity or phone.
        expect(array_keys($e->broadcastWith()))->toEqualCanonicalizing(['lat', 'lng', 'recorded_at']);

        return $e->parcelId === $parcel->id
            && $e->trackingCode === $parcel->tracking_code
            && (float) $e->lat === -1.2921
            && (float) $e->lng === 36.8219;
    });
});

test('location pings are rejected when the parcel is not out for delivery', function () {
    $this->seed(RoleSeeder::class);
    ['provider' => $p, 'rider' => $rider, 'pickup' => $pickup] =
        bootstrapTrackingTenant('track-co', 'agent@track.test');

    $parcel = makeTrackableParcel($p, $pickup, ParcelState::Created);

    app(CurrentProvider::class)->set($p->id);
    $deliveryToken = $parcel->assignRider($rider);
    app(CurrentProvider::class)->set(null);

    $this->postJson("/api/rider/{$deliveryToken}/location", ['lat' => -1.2, 'lng' => 36.8])
        ->assertStatus(422);

    $this->assertDatabaseCount('parcel_location_pings', 0);
});

test('an invalid delivery token returns 404', function () {
    $this->seed(RoleSeeder::class);

    $this->postJson('/api/rider/totally-bogus-token/location', ['lat' => 0, 'lng' => 0])
        ->assertNotFound();
});

test('public latest-location is exposed only while out for delivery', function () {
    $this->seed(RoleSeeder::class);
    ['provider' => $p, 'pickup' => $pickup] = bootstrapTrackingTenant('track-co', 'agent@track.test');

    $parcel = makeTrackableParcel($p, $pickup);

    app(CurrentProvider::class)->set($p->id);
    ParcelLocationPing::create([
        'provider_id' => $p->id, 'parcel_id' => $parcel->id,
        'lat' => -1.30, 'lng' => 36.82, 'recorded_at' => now(),
    ]);
    app(CurrentProvider::class)->set(null);

    $this->getJson("/api/track/{$parcel->tracking_code}/location")
        ->assertOk()
        ->assertJsonPath('tracking', true)
        // The public poll endpoint must NOT hand out a joinable channel name —
        // the realtime stream is now a private, tenant-only channel.
        ->assertJsonMissingPath('channel')
        ->assertJsonPath('location.lat', -1.30);

    // Once delivered, the live stream is closed off.
    app(CurrentProvider::class)->set($p->id);
    $parcel->update(['state' => ParcelState::Delivered]);
    app(CurrentProvider::class)->set(null);

    $this->getJson("/api/track/{$parcel->tracking_code}/location")
        ->assertOk()
        ->assertJsonPath('tracking', false)
        ->assertJsonPath('location', null);
});

test('a provider cannot assign another provider\'s rider', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $pA, 'pickup' => $pickupA] = bootstrapTrackingTenant('tenant-a', 'a@track.test');
    ['rider' => $riderB] = bootstrapTrackingTenant('tenant-b', 'b@track.test');

    $parcelA = makeTrackableParcel($pA, $pickupA);
    $tokenA = tokenFor('a@track.test');

    // Provider A references Provider B's rider id → tenant scope hides it → 404.
    $this->withToken($tokenA)
        ->postJson("/api/parcels/{$parcelA->tracking_code}/assign-rider", ['rider_id' => $riderB->id])
        ->assertNotFound();
});

test('the delivery token stops working after delivery is confirmed', function () {
    $this->seed(RoleSeeder::class);
    ['provider' => $p, 'rider' => $rider, 'pickup' => $pickup] =
        bootstrapTrackingTenant('track-co', 'agent@track.test');
    $parcel = makeTrackableParcel($p, $pickup);

    app(CurrentProvider::class)->set($p->id);
    $token = $parcel->assignRider($rider);

    // The link works while out for delivery.
    $parcel->refresh();
    app(CurrentProvider::class)->set(null);

    $this->postJson("/api/rider/{$token}/location", ['lat' => -1.2, 'lng' => 36.8])
        ->assertCreated();

    // Confirm delivery → token hash is revoked (set null).
    app(CurrentProvider::class)->set($p->id);
    $parcel->confirmDelivery();
    app(CurrentProvider::class)->set(null);

    expect($parcel->fresh()->delivery_token_hash)->toBeNull();

    // The same plaintext token now resolves nothing → 404.
    $this->postJson("/api/rider/{$token}/location", ['lat' => -1.2, 'lng' => 36.8])
        ->assertNotFound();
});

test('reassigning to a new rider rotates the token (old token 404s)', function () {
    $this->seed(RoleSeeder::class);
    ['provider' => $p, 'rider' => $rider1, 'pickup' => $pickup] =
        bootstrapTrackingTenant('track-co', 'agent@track.test');

    app(CurrentProvider::class)->set($p->id);
    $rider2 = Rider::create([
        'name' => 'Rider Two', 'phone' => '+254712000002', 'status' => 'active',
    ]);
    app(CurrentProvider::class)->set(null);

    $parcel = makeTrackableParcel($p, $pickup);

    app(CurrentProvider::class)->set($p->id);
    $oldToken = $parcel->assignRider($rider1);
    $newToken = $parcel->assignRider($rider2);
    app(CurrentProvider::class)->set(null);

    expect($newToken)->not->toBe($oldToken);

    // New token works; old token is dead.
    $this->postJson("/api/rider/{$newToken}/location", ['lat' => -1.2, 'lng' => 36.8])
        ->assertCreated();

    $this->postJson("/api/rider/{$oldToken}/location", ['lat' => -1.2, 'lng' => 36.8])
        ->assertNotFound();
});
