<?php

use App\Enums\ParcelState;
use App\Models\Parcel;
use App\Models\Provider;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Http;

// Parcel creation now SMSs the tracking code to both parties (queued, runs
// synchronously under the test queue). Fake HTTP so no real gateway call is
// made; this file does not assert SMS behaviour (see ParcelCreationNotificationTest).
beforeEach(fn () => Http::fake());

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

function createProviderAdmin(Provider $provider): User
{
    $user = User::factory()->create(['provider_id' => $provider->id]);
    $user->assignRole('provider-admin');
    return $user;
}

function createAgent(Provider $provider): User
{
    $user = User::factory()->create(['provider_id' => $provider->id]);
    $user->assignRole('agent');
    return $user;
}

function createRider(Provider $provider): User
{
    $user = User::factory()->create(['provider_id' => $provider->id]);
    $user->assignRole('rider');
    return $user;
}

// ---------------------------------------------------------------------------
// Authentication guard
// ---------------------------------------------------------------------------

it('returns 401 for unauthenticated parcel list', function () {
    $this->getJson('/api/parcels')->assertStatus(401);
});

// ---------------------------------------------------------------------------
// Create parcel
// ---------------------------------------------------------------------------

it('provider-admin can create a parcel', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $admin = createProviderAdmin($provider);

    $response = $this->actingAs($admin, 'sanctum')
        ->postJson('/api/parcels', [
            'sender_name'      => 'Alice Sender',
            'sender_phone'     => '+254712345678',
            'recipient_name'   => 'Bob Recipient',
            'recipient_phone'  => '+254798765432',
            'delivery_type'    => 'door',
            'destination_address' => '123 Test Street',
            'declared_value'   => 5000,
        ]);

    $response->assertStatus(201)
        ->assertJsonPath('data.state', 'created')
        ->assertJsonPath('data.sender_name', 'Alice Sender');

    $this->assertDatabaseHas('parcels', [
        'provider_id'   => $provider->id,
        'sender_name'   => 'Alice Sender',
        'state'         => 'created',
    ]);
});

it('creates a tracking event when parcel is created via API', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $admin = createProviderAdmin($provider);

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/parcels', [
            'sender_name'      => 'Eve',
            'sender_phone'     => '+254712345678',
            'recipient_name'   => 'Frank',
            'recipient_phone'  => '+254798765432',
            'delivery_type'    => 'door',
            'destination_address' => 'Nairobi',
        ]);

    $parcel = Parcel::where('sender_name', 'Eve')->first();
    expect($parcel)->not->toBeNull();
    expect($parcel->trackingEvents()->where('type', 'parcel_created')->count())->toBe(1);
});

it('rider cannot create a parcel', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $rider = createRider($provider);

    $this->actingAs($rider, 'sanctum')
        ->postJson('/api/parcels', [
            'sender_name'    => 'X',
            'sender_phone'   => '+254712345678',
            'recipient_name' => 'Y',
            'recipient_phone'=> '+254798765432',
            'delivery_type'  => 'door',
            'destination_address' => 'Test',
        ])
        ->assertStatus(403);
});

// ---------------------------------------------------------------------------
// Read parcel
// ---------------------------------------------------------------------------

it('provider-admin can list their parcels', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $admin = createProviderAdmin($provider);

    Parcel::factory()->count(3)->create(['provider_id' => $provider->id]);

    $this->actingAs($admin, 'sanctum')
        ->getJson('/api/parcels')
        ->assertOk()
        ->assertJsonCount(3, 'data');
});

it('can fetch a parcel by tracking code', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $admin = createProviderAdmin($provider);
    $parcel = Parcel::factory()->create(['provider_id' => $provider->id]);

    $this->actingAs($admin, 'sanctum')
        ->getJson("/api/parcels/{$parcel->tracking_code}")
        ->assertOk()
        ->assertJsonPath('data.tracking_code', $parcel->tracking_code);
});

// ---------------------------------------------------------------------------
// Tenant isolation — MOST CRITICAL TEST
// ---------------------------------------------------------------------------

it('provider A cannot see provider B parcels', function () {
    $this->seed(RoleSeeder::class);

    $providerA = Provider::factory()->create();
    $providerB = Provider::factory()->create();

    $adminA = createProviderAdmin($providerA);
    $adminB = createProviderAdmin($providerB);

    $parcelB = Parcel::factory()->create(['provider_id' => $providerB->id]);

    // Provider A listing their parcels should get 0 results.
    $this->actingAs($adminA, 'sanctum')
        ->getJson('/api/parcels')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    // Provider A should not be able to fetch Provider B's parcel by code.
    $this->actingAs($adminA, 'sanctum')
        ->getJson("/api/parcels/{$parcelB->tracking_code}")
        ->assertStatus(404);
});

it('provider A cannot update provider B parcel', function () {
    $this->seed(RoleSeeder::class);

    $providerA = Provider::factory()->create();
    $providerB = Provider::factory()->create();

    $adminA = createProviderAdmin($providerA);
    $parcelB = Parcel::factory()->create(['provider_id' => $providerB->id]);

    $this->actingAs($adminA, 'sanctum')
        ->putJson("/api/parcels/{$parcelB->tracking_code}", ['sender_name' => 'Hacked'])
        ->assertStatus(404); // Parcel not visible to Provider A due to global scope.
});

it('provider A cannot perform state transition on provider B parcel', function () {
    $this->seed(RoleSeeder::class);

    $providerA = Provider::factory()->create();
    $providerB = Provider::factory()->create();

    $agentA = createAgent($providerA);
    $parcelB = Parcel::factory()->create([
        'provider_id' => $providerB->id,
        'state'       => ParcelState::Created,
    ]);

    $this->actingAs($agentA, 'sanctum')
        ->postJson("/api/parcels/{$parcelB->tracking_code}/receive")
        ->assertStatus(404);
});

// ---------------------------------------------------------------------------
// State transition endpoints (happy path via API)
// ---------------------------------------------------------------------------

it('agent can receive a parcel', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $agent = createAgent($provider);
    $parcel = Parcel::factory()->create(['provider_id' => $provider->id, 'state' => ParcelState::Created]);

    $this->actingAs($agent, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/receive")
        ->assertOk()
        ->assertJsonPath('data.state', 'received_at_origin')
        ->assertJsonPath('transitioned', true);
});

it('agent can hand over to in_transit', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $agent = createAgent($provider);
    $parcel = Parcel::factory()->inState(ParcelState::ReceivedAtOrigin)->create(['provider_id' => $provider->id]);

    $this->actingAs($agent, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/handover")
        ->assertOk()
        ->assertJsonPath('data.state', 'in_transit');
});

it('provider-admin can mark parcel arrived', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $admin = createProviderAdmin($provider);
    $parcel = Parcel::factory()->inState(ParcelState::InTransit)->create(['provider_id' => $provider->id]);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/arrive")
        ->assertOk()
        ->assertJsonPath('data.state', 'arrived_at_destination');
});

it('provider-admin can mark parcel ready', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $admin = createProviderAdmin($provider);
    $parcel = Parcel::factory()->inState(ParcelState::ArrivedAtDestination)->create(['provider_id' => $provider->id]);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/ready")
        ->assertOk()
        ->assertJsonPath('data.state', 'ready_for_pickup');
});

it('provider-admin can dispatch parcel', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $admin = createProviderAdmin($provider);
    $parcel = Parcel::factory()->inState(ParcelState::ArrivedAtDestination)->create(['provider_id' => $provider->id]);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/dispatch")
        ->assertOk()
        ->assertJsonPath('data.state', 'out_for_delivery');
});

// ---------------------------------------------------------------------------
// Illegal transition via API → 422
// ---------------------------------------------------------------------------

it('returns 422 for illegal state transition', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $admin = createProviderAdmin($provider);
    // created → in_transit is illegal.
    $parcel = Parcel::factory()->create(['provider_id' => $provider->id, 'state' => ParcelState::Created]);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/handover") // requires received_at_origin
        ->assertStatus(422);
});

// ---------------------------------------------------------------------------
// Idempotency via API
// ---------------------------------------------------------------------------

it('transition is idempotent — re-running returns 200 with transitioned=false', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $admin = createProviderAdmin($provider);
    $parcel = Parcel::factory()->inState(ParcelState::ReceivedAtOrigin)->create(['provider_id' => $provider->id]);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/receive")
        ->assertOk()
        ->assertJsonPath('transitioned', false);
});

// ---------------------------------------------------------------------------
// Tracking events endpoint
// ---------------------------------------------------------------------------

it('can list tracking events for a parcel', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $admin = createProviderAdmin($provider);
    $parcel = Parcel::factory()->create(['provider_id' => $provider->id]);

    // Perform a transition to generate an event.
    $parcel->transitionTo(ParcelState::ReceivedAtOrigin);

    $this->actingAs($admin, 'sanctum')
        ->getJson("/api/parcels/{$parcel->tracking_code}/events")
        ->assertOk()
        ->assertJsonStructure(['data' => [['id', 'type', 'occurred_at']]]);
});

it('provider A cannot view events for provider B parcel', function () {
    $this->seed(RoleSeeder::class);

    $providerA = Provider::factory()->create();
    $providerB = Provider::factory()->create();

    $adminA = createProviderAdmin($providerA);
    $parcelB = Parcel::factory()->create(['provider_id' => $providerB->id]);
    $parcelB->transitionTo(ParcelState::ReceivedAtOrigin);

    $this->actingAs($adminA, 'sanctum')
        ->getJson("/api/parcels/{$parcelB->tracking_code}/events")
        ->assertStatus(404);
});

// ---------------------------------------------------------------------------
// Delete
// ---------------------------------------------------------------------------

it('provider-admin can delete a parcel', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $admin = createProviderAdmin($provider);
    $parcel = Parcel::factory()->create(['provider_id' => $provider->id]);

    $this->actingAs($admin, 'sanctum')
        ->deleteJson("/api/parcels/{$parcel->tracking_code}")
        ->assertOk();

    $this->assertSoftDeleted('parcels', ['id' => $parcel->id]);
});

it('agent cannot delete a parcel', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $agent = createAgent($provider);
    $parcel = Parcel::factory()->create(['provider_id' => $provider->id]);

    $this->actingAs($agent, 'sanctum')
        ->deleteJson("/api/parcels/{$parcel->tracking_code}")
        ->assertStatus(403);
});
