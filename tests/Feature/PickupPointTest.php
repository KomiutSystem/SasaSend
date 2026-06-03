<?php

use App\Models\PickupPoint;
use App\Models\Provider;
use App\Models\User;
use App\Support\CurrentProvider;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

/**
 * Create a provider + a user with the given role, bound into CurrentProvider.
 *
 * @return array{provider: Provider, user: User}
 */
function makeProviderWithUser(string $role): array
{
    $provider = Provider::factory()->create();
    $user = User::factory()->create(['provider_id' => $provider->id]);
    $user->assignRole($role);

    app(CurrentProvider::class)->set($provider->id);

    return compact('provider', 'user');
}

// ---------------------------------------------------------------------------
// Index (list)
// ---------------------------------------------------------------------------

test('provider-admin can list their own pickup points', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $provider, 'user' => $user] = makeProviderWithUser('provider-admin');

    PickupPoint::factory()->count(3)->create(['provider_id' => $provider->id]);

    $response = $this->actingAs($user, 'sanctum')
        ->getJson('/api/pickup-points');

    $response->assertOk()
        ->assertJsonCount(3, 'data');
});

test('agent can list pickup points', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $provider, 'user' => $user] = makeProviderWithUser('agent');
    PickupPoint::factory()->count(2)->create(['provider_id' => $provider->id]);

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/pickup-points')
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

test('rider cannot list pickup points', function () {
    $this->seed(RoleSeeder::class);

    ['user' => $user] = makeProviderWithUser('rider');

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/pickup-points')
        ->assertForbidden();
});

test('unauthenticated request to pickup-points returns 401', function () {
    $this->getJson('/api/pickup-points')
        ->assertUnauthorized();
});

// ---------------------------------------------------------------------------
// Store (create)
// ---------------------------------------------------------------------------

test('provider-admin can create a pickup point', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $provider, 'user' => $user] = makeProviderWithUser('provider-admin');

    $payload = [
        'name'            => 'City Center Hub',
        'country'         => 'KE',
        'region'          => 'Nairobi',
        'town'            => 'Nairobi',
        'address'         => '123 Moi Avenue',
        'lat'             => -1.2921,
        'lng'             => 36.8219,
        'contact_phone'   => '+254712345678',
        'operating_hours' => '08:00-18:00 Mon-Sat',
        'status'          => 'active',
    ];

    $response = $this->actingAs($user, 'sanctum')
        ->postJson('/api/pickup-points', $payload);

    $response->assertCreated()
        ->assertJsonPath('data.name', 'City Center Hub')
        ->assertJsonPath('data.provider_id', $provider->id)
        ->assertJsonPath('data.town', 'Nairobi');

    $this->assertDatabaseHas('pickup_points', [
        'name'        => 'City Center Hub',
        'provider_id' => $provider->id,
    ]);
});

test('provider-admin create auto-sets provider_id from CurrentProvider', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $provider, 'user' => $user] = makeProviderWithUser('provider-admin');

    $response = $this->actingAs($user, 'sanctum')
        ->postJson('/api/pickup-points', [
            'name'    => 'Auto Provider Hub',
            'country' => 'KE',
            'town'    => 'Mombasa',
            'address' => '1 Nyali Road',
        ]);

    $response->assertCreated();

    $this->assertDatabaseHas('pickup_points', [
        'name'        => 'Auto Provider Hub',
        'provider_id' => $provider->id,
    ]);
});

test('agent cannot create a pickup point', function () {
    $this->seed(RoleSeeder::class);

    ['user' => $user] = makeProviderWithUser('agent');

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/pickup-points', [
            'name'    => 'Forbidden Hub',
            'country' => 'KE',
            'town'    => 'Kisumu',
            'address' => '5 Lake Road',
        ])
        ->assertForbidden();
});

test('store validates required fields', function () {
    $this->seed(RoleSeeder::class);

    ['user' => $user] = makeProviderWithUser('provider-admin');

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/pickup-points', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'country', 'town', 'address']);
});

// ---------------------------------------------------------------------------
// Show (read single)
// ---------------------------------------------------------------------------

test('provider-admin can view their own pickup point', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $provider, 'user' => $user] = makeProviderWithUser('provider-admin');
    $point = PickupPoint::factory()->create(['provider_id' => $provider->id, 'name' => 'Test Hub']);

    $this->actingAs($user, 'sanctum')
        ->getJson("/api/pickup-points/{$point->id}")
        ->assertOk()
        ->assertJsonPath('data.name', 'Test Hub');
});

test('agent can view a pickup point in their provider', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $provider, 'user' => $user] = makeProviderWithUser('agent');
    $point = PickupPoint::factory()->create(['provider_id' => $provider->id]);

    $this->actingAs($user, 'sanctum')
        ->getJson("/api/pickup-points/{$point->id}")
        ->assertOk();
});

// ---------------------------------------------------------------------------
// Update
// ---------------------------------------------------------------------------

test('provider-admin can update their own pickup point', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $provider, 'user' => $user] = makeProviderWithUser('provider-admin');
    $point = PickupPoint::factory()->create(['provider_id' => $provider->id, 'name' => 'Old Name']);

    $this->actingAs($user, 'sanctum')
        ->putJson("/api/pickup-points/{$point->id}", ['name' => 'New Name'])
        ->assertOk()
        ->assertJsonPath('data.name', 'New Name');

    $this->assertDatabaseHas('pickup_points', ['id' => $point->id, 'name' => 'New Name']);
});

test('agent cannot update a pickup point', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $provider, 'user' => $user] = makeProviderWithUser('agent');
    $point = PickupPoint::factory()->create(['provider_id' => $provider->id]);

    $this->actingAs($user, 'sanctum')
        ->putJson("/api/pickup-points/{$point->id}", ['name' => 'Hacked Name'])
        ->assertForbidden();
});

// ---------------------------------------------------------------------------
// Destroy
// ---------------------------------------------------------------------------

test('provider-admin can delete their own pickup point', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $provider, 'user' => $user] = makeProviderWithUser('provider-admin');
    $point = PickupPoint::factory()->create(['provider_id' => $provider->id]);

    $this->actingAs($user, 'sanctum')
        ->deleteJson("/api/pickup-points/{$point->id}")
        ->assertNoContent();

    $this->assertDatabaseMissing('pickup_points', ['id' => $point->id]);
});

test('agent cannot delete a pickup point', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $provider, 'user' => $user] = makeProviderWithUser('agent');
    $point = PickupPoint::factory()->create(['provider_id' => $provider->id]);

    $this->actingAs($user, 'sanctum')
        ->deleteJson("/api/pickup-points/{$point->id}")
        ->assertForbidden();
});

// ---------------------------------------------------------------------------
// Tenant isolation (THE most important guarantee)
// ---------------------------------------------------------------------------

test('Provider A cannot list Provider B pickup points', function () {
    $this->seed(RoleSeeder::class);

    // Set up Provider A with a provider-admin and 2 pickup points.
    $providerA = Provider::factory()->create();
    $userA = User::factory()->create(['provider_id' => $providerA->id]);
    $userA->assignRole('provider-admin');

    app(CurrentProvider::class)->set($providerA->id);
    PickupPoint::factory()->count(2)->create(['provider_id' => $providerA->id]);

    // Set up Provider B with 3 pickup points.
    $providerB = Provider::factory()->create();
    app(CurrentProvider::class)->set($providerB->id);
    PickupPoint::factory()->count(3)->create(['provider_id' => $providerB->id]);

    // Provider A's admin logs in — CurrentProvider resolves to A via tenant middleware.
    // We replicate that by resetting to A's context before the request.
    app(CurrentProvider::class)->set($providerA->id);

    $response = $this->actingAs($userA, 'sanctum')
        ->getJson('/api/pickup-points');

    $response->assertOk()
        ->assertJsonCount(2, 'data');

    // Ensure none of Provider B's IDs appear.
    $returnedIds = collect($response->json('data'))->pluck('provider_id')->unique()->all();
    expect($returnedIds)->toBe([$providerA->id]);
});

test('Provider A cannot view Provider B pickup point by ID (returns 404)', function () {
    $this->seed(RoleSeeder::class);

    $providerA = Provider::factory()->create();
    $userA = User::factory()->create(['provider_id' => $providerA->id]);
    $userA->assignRole('provider-admin');

    $providerB = Provider::factory()->create();

    // Create point for Provider B while B is current.
    app(CurrentProvider::class)->set($providerB->id);
    $pointB = PickupPoint::factory()->create(['provider_id' => $providerB->id]);

    // Switch to Provider A context — global scope should hide pointB.
    app(CurrentProvider::class)->set($providerA->id);

    $this->actingAs($userA, 'sanctum')
        ->getJson("/api/pickup-points/{$pointB->id}")
        ->assertNotFound();
});

test('Provider A cannot update Provider B pickup point (returns 404)', function () {
    $this->seed(RoleSeeder::class);

    $providerA = Provider::factory()->create();
    $userA = User::factory()->create(['provider_id' => $providerA->id]);
    $userA->assignRole('provider-admin');

    $providerB = Provider::factory()->create();

    app(CurrentProvider::class)->set($providerB->id);
    $pointB = PickupPoint::factory()->create(['provider_id' => $providerB->id]);

    app(CurrentProvider::class)->set($providerA->id);

    $this->actingAs($userA, 'sanctum')
        ->putJson("/api/pickup-points/{$pointB->id}", ['name' => 'Stolen Name'])
        ->assertNotFound();
});

test('Provider A cannot delete Provider B pickup point (returns 404)', function () {
    $this->seed(RoleSeeder::class);

    $providerA = Provider::factory()->create();
    $userA = User::factory()->create(['provider_id' => $providerA->id]);
    $userA->assignRole('provider-admin');

    $providerB = Provider::factory()->create();

    app(CurrentProvider::class)->set($providerB->id);
    $pointB = PickupPoint::factory()->create(['provider_id' => $providerB->id]);

    app(CurrentProvider::class)->set($providerA->id);

    $this->actingAs($userA, 'sanctum')
        ->deleteJson("/api/pickup-points/{$pointB->id}")
        ->assertNotFound();
});

// ---------------------------------------------------------------------------
// Super-admin bypass
// ---------------------------------------------------------------------------

test('super-admin can list pickup points from all providers', function () {
    $this->seed(RoleSeeder::class);

    $providerA = Provider::factory()->create();
    $providerB = Provider::factory()->create();

    // Create points for both providers (scope bypassed as super-admin / null).
    app(CurrentProvider::class)->set(null);
    PickupPoint::factory()->count(2)->create(['provider_id' => $providerA->id]);
    PickupPoint::factory()->count(3)->create(['provider_id' => $providerB->id]);

    $superAdmin = User::factory()->create(['provider_id' => null]);
    $superAdmin->assignRole('super-admin');

    // Super-admin has null provider_id; the `before()` gate in the policy returns true,
    // and the global scope is bypassed (no provider bound).
    $this->actingAs($superAdmin, 'sanctum')
        ->getJson('/api/pickup-points')
        ->assertOk()
        ->assertJsonCount(5, 'data');
});
