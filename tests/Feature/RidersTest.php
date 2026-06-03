<?php

use App\Models\Provider;
use App\Models\Rider;
use App\Models\User;
use App\Support\CurrentProvider;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

if (! function_exists('makeProviderAdmin')) {
    function makeProviderAdmin(Provider $provider): User
    {
        $user = User::factory()->create(['provider_id' => $provider->id]);
        $user->assignRole('provider-admin');
        return $user;
    }
}

// ---------------------------------------------------------------------------
// Happy-path CRUD
// ---------------------------------------------------------------------------

test('provider-admin can list riders scoped to their provider', function () {
    $provider = Provider::factory()->create();
    $admin    = makeProviderAdmin($provider);

    // Bind tenant context so factory-created riders go to this provider.
    app(CurrentProvider::class)->set($provider->id);
    Rider::factory()->count(3)->create();
    app(CurrentProvider::class)->set(null);

    $this->actingAs($admin, 'sanctum')
        ->getJson('/api/riders')
        ->assertOk()
        ->assertJsonCount(3, 'data');
});

test('provider-admin can create a rider with a valid phone', function () {
    $provider = Provider::factory()->create();
    $admin    = makeProviderAdmin($provider);

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/riders', [
            'name'  => 'John Doe',
            'phone' => '+254712345678',
        ])
        ->assertCreated()
        ->assertJsonPath('data.name', 'John Doe')
        ->assertJsonPath('data.phone', '+254712345678')
        ->assertJsonPath('data.status', 'active');

    $this->assertDatabaseHas('riders', [
        'name'        => 'John Doe',
        'phone'       => '+254712345678',
        'provider_id' => $provider->id,
    ]);
});

test('provider-admin can view a single rider', function () {
    $provider = Provider::factory()->create();
    $admin    = makeProviderAdmin($provider);

    app(CurrentProvider::class)->set($provider->id);
    $rider = Rider::factory()->create(['name' => 'Jane Rider']);
    app(CurrentProvider::class)->set(null);

    $this->actingAs($admin, 'sanctum')
        ->getJson("/api/riders/{$rider->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $rider->id)
        ->assertJsonPath('data.name', 'Jane Rider');
});

test('provider-admin can update a rider', function () {
    $provider = Provider::factory()->create();
    $admin    = makeProviderAdmin($provider);

    app(CurrentProvider::class)->set($provider->id);
    $rider = Rider::factory()->create(['status' => 'active']);
    app(CurrentProvider::class)->set(null);

    $this->actingAs($admin, 'sanctum')
        ->patchJson("/api/riders/{$rider->id}", ['status' => 'inactive'])
        ->assertOk()
        ->assertJsonPath('data.status', 'inactive');
});

test('provider-admin can delete a rider', function () {
    $provider = Provider::factory()->create();
    $admin    = makeProviderAdmin($provider);

    app(CurrentProvider::class)->set($provider->id);
    $rider = Rider::factory()->create();
    app(CurrentProvider::class)->set(null);

    $this->actingAs($admin, 'sanctum')
        ->deleteJson("/api/riders/{$rider->id}")
        ->assertNoContent();

    $this->assertDatabaseMissing('riders', ['id' => $rider->id]);
});

// ---------------------------------------------------------------------------
// Phone normalization
// ---------------------------------------------------------------------------

test('phone number is normalized to E.164 on create', function () {
    $provider = Provider::factory()->create(['country' => 'KE']);
    $admin    = makeProviderAdmin($provider);

    // National-format Kenyan number — propaganistas should normalize it.
    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/riders', [
            'name'  => 'Wanjiru Kamau',
            'phone' => '+254722000001',
        ])
        ->assertCreated()
        ->assertJsonPath('data.phone', '+254722000001');
});

test('phone number is normalized to E.164 on update', function () {
    $provider = Provider::factory()->create(['country' => 'KE']);
    $admin    = makeProviderAdmin($provider);

    app(CurrentProvider::class)->set($provider->id);
    $rider = Rider::factory()->create(['phone' => '+254700000001']);
    app(CurrentProvider::class)->set(null);

    $this->actingAs($admin, 'sanctum')
        ->patchJson("/api/riders/{$rider->id}", ['phone' => '+254733000002'])
        ->assertOk()
        ->assertJsonPath('data.phone', '+254733000002');
});

test('invalid phone number returns 422', function () {
    $provider = Provider::factory()->create();
    $admin    = makeProviderAdmin($provider);

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/riders', [
            'name'  => 'Bad Phone',
            'phone' => 'not-a-phone',
        ])
        ->assertUnprocessable();
});

// ---------------------------------------------------------------------------
// Validation
// ---------------------------------------------------------------------------

test('name is required on create', function () {
    $provider = Provider::factory()->create();
    $admin    = makeProviderAdmin($provider);

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/riders', ['phone' => '+254712345678'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);
});

test('status must be active or inactive', function () {
    $provider = Provider::factory()->create();
    $admin    = makeProviderAdmin($provider);

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/riders', [
            'name'   => 'Test',
            'phone'  => '+254712345678',
            'status' => 'suspended', // invalid
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status']);
});

// ---------------------------------------------------------------------------
// Authorization
// ---------------------------------------------------------------------------

test('unauthenticated request is rejected', function () {
    $this->getJson('/api/riders')->assertUnauthorized();
});

test('a user without provider-admin role cannot list riders', function () {
    $provider = Provider::factory()->create();

    $agent = User::factory()->create(['provider_id' => $provider->id]);
    $agent->assignRole('agent');

    $this->actingAs($agent, 'sanctum')
        ->getJson('/api/riders')
        ->assertForbidden();
});

test('a rider role user cannot create riders', function () {
    $provider = Provider::factory()->create();

    $riderUser = User::factory()->create(['provider_id' => $provider->id]);
    $riderUser->assignRole('rider');

    $this->actingAs($riderUser, 'sanctum')
        ->postJson('/api/riders', [
            'name'  => 'New Rider',
            'phone' => '+254712345678',
        ])
        ->assertForbidden();
});

// ---------------------------------------------------------------------------
// Tenant isolation
// ---------------------------------------------------------------------------

test('provider A cannot see provider B riders', function () {
    $providerA = Provider::factory()->create();
    $adminA    = makeProviderAdmin($providerA);

    $providerB = Provider::factory()->create();

    // Create riders directly for provider B.
    app(CurrentProvider::class)->set($providerB->id);
    Rider::factory()->count(2)->create();
    app(CurrentProvider::class)->set(null);

    // Admin A should see zero riders (all belong to provider B).
    $this->actingAs($adminA, 'sanctum')
        ->getJson('/api/riders')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

test('provider A cannot view a specific rider belonging to provider B', function () {
    $providerA = Provider::factory()->create();
    $adminA    = makeProviderAdmin($providerA);

    $providerB = Provider::factory()->create();

    // Create rider directly for provider B (bypass scope to set correct provider_id).
    $riderB = Rider::factory()->create(['provider_id' => $providerB->id]);

    // Admin A tries to fetch rider B — route-model binding with global scope
    // will return 404 because the scope filters it out.
    $this->actingAs($adminA, 'sanctum')
        ->getJson("/api/riders/{$riderB->id}")
        ->assertNotFound();
});

test('provider A cannot update a rider belonging to provider B', function () {
    $providerA = Provider::factory()->create();
    $adminA    = makeProviderAdmin($providerA);

    $providerB = Provider::factory()->create();
    $riderB    = Rider::factory()->create(['provider_id' => $providerB->id]);

    $this->actingAs($adminA, 'sanctum')
        ->patchJson("/api/riders/{$riderB->id}", ['status' => 'inactive'])
        ->assertNotFound();
});

test('provider A cannot delete a rider belonging to provider B', function () {
    $providerA = Provider::factory()->create();
    $adminA    = makeProviderAdmin($providerA);

    $providerB = Provider::factory()->create();
    $riderB    = Rider::factory()->create(['provider_id' => $providerB->id]);

    $this->actingAs($adminA, 'sanctum')
        ->deleteJson("/api/riders/{$riderB->id}")
        ->assertNotFound();
});

test('rider auto-assigns current provider on create', function () {
    $provider = Provider::factory()->create();
    $admin    = makeProviderAdmin($provider);

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/riders', [
            'name'  => 'Auto Provider Rider',
            'phone' => '+254799000001',
        ])
        ->assertCreated();

    $this->assertDatabaseHas('riders', [
        'name'        => 'Auto Provider Rider',
        'provider_id' => $provider->id,
    ]);
});
