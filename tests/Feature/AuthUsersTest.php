<?php

use App\Models\Provider;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Hash;

// ---------------------------------------------------------------------------
// Auth — login / logout / me
// ---------------------------------------------------------------------------

test('a user can log in with valid credentials and receives a token', function () {
    $this->seed(RoleSeeder::class);

    $provider = Provider::factory()->create();

    $user = User::factory()->create([
        'provider_id' => $provider->id,
        'password'    => Hash::make('secret123'),
    ]);
    $user->assignRole('provider-admin');

    $response = $this->postJson('/api/auth/login', [
        'email'    => $user->email,
        'password' => 'secret123',
    ]);

    $response->assertOk()
        ->assertJsonStructure([
            'token',
            'token_type',
            'user' => ['id', 'name', 'email', 'provider_id', 'roles'],
        ]);

    expect($response->json('token'))->not->toBeEmpty();
    expect($response->json('token_type'))->toBe('Bearer');
});

test('login returns 401 for wrong password', function () {
    $this->seed(RoleSeeder::class);

    $user = User::factory()->create([
        'password' => Hash::make('correct-password'),
    ]);

    $this->postJson('/api/auth/login', [
        'email'    => $user->email,
        'password' => 'wrong-password',
    ])->assertStatus(401)
      ->assertJson(['message' => 'Invalid credentials.']);
});

test('login returns 422 when fields are missing', function () {
    $this->postJson('/api/auth/login', [])->assertUnprocessable();
});

test('an authenticated user can fetch their own profile via GET /me', function () {
    $this->seed(RoleSeeder::class);

    $provider = Provider::factory()->create();
    $user = User::factory()->create(['provider_id' => $provider->id]);
    $user->assignRole('agent');

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.email', $user->email);
});

test('an unauthenticated request to GET /me returns 401', function () {
    $this->getJson('/api/me')->assertUnauthorized();
});

test('a user can log out and their token is revoked', function () {
    $this->seed(RoleSeeder::class);

    $provider = Provider::factory()->create();
    $user = User::factory()->create(['provider_id' => $provider->id]);
    $user->assignRole('agent');

    // First log in to get a token.
    $loginResponse = $this->postJson('/api/auth/login', [
        'email'    => $user->email,
        'password' => 'password', // UserFactory default
    ]);

    $loginResponse->assertOk();
    $token = $loginResponse->json('token');

    // Use the token to log out.
    $this->withToken($token)
        ->postJson('/api/auth/logout')
        ->assertOk()
        ->assertJson(['message' => 'Logged out successfully.']);

    // Sanctum memoizes the resolved access token within a single test process;
    // flush the guard state so the next request re-resolves against the DB
    // (in production each request is a fresh process, so this is automatic).
    $this->app['auth']->forgetGuards();

    // After logout, /me should return 401.
    $this->withToken($token)
        ->getJson('/api/me')
        ->assertUnauthorized();
});

// ---------------------------------------------------------------------------
// User management — CRUD by provider-admin
// ---------------------------------------------------------------------------

test('a provider-admin can list users within their own provider', function () {
    $this->seed(RoleSeeder::class);

    $provider = Provider::factory()->create();

    $admin = User::factory()->create(['provider_id' => $provider->id]);
    $admin->assignRole('provider-admin');

    // Create two more users in the same provider.
    $agent = User::factory()->create(['provider_id' => $provider->id]);
    $agent->assignRole('agent');

    $rider = User::factory()->create(['provider_id' => $provider->id]);
    $rider->assignRole('rider');

    $response = $this->actingAs($admin, 'sanctum')
        ->getJson('/api/users');

    $response->assertOk();
    $ids = collect($response->json('data'))->pluck('id');
    expect($ids)->toContain($admin->id)
        ->toContain($agent->id)
        ->toContain($rider->id);
});

test('a provider-admin can create a new agent within their provider', function () {
    $this->seed(RoleSeeder::class);

    $provider = Provider::factory()->create();
    $admin = User::factory()->create(['provider_id' => $provider->id]);
    $admin->assignRole('provider-admin');

    $response = $this->actingAs($admin, 'sanctum')
        ->postJson('/api/users', [
            'name'     => 'Test Agent',
            'email'    => 'agent@example.com',
            'password' => 'secret123',
            'role'     => 'agent',
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.email', 'agent@example.com');

    $this->assertDatabaseHas('users', [
        'email'       => 'agent@example.com',
        'provider_id' => $provider->id,
    ]);
});

test('a provider-admin can update a user in their provider', function () {
    $this->seed(RoleSeeder::class);

    $provider = Provider::factory()->create();
    $admin = User::factory()->create(['provider_id' => $provider->id]);
    $admin->assignRole('provider-admin');

    $agent = User::factory()->create(['provider_id' => $provider->id]);
    $agent->assignRole('agent');

    $response = $this->actingAs($admin, 'sanctum')
        ->patchJson("/api/users/{$agent->id}", [
            'name' => 'Updated Name',
        ]);

    $response->assertOk()
        ->assertJsonPath('data.name', 'Updated Name');
});

test('a provider-admin can deactivate (destroy) a user in their provider', function () {
    $this->seed(RoleSeeder::class);

    $provider = Provider::factory()->create();
    $admin = User::factory()->create(['provider_id' => $provider->id]);
    $admin->assignRole('provider-admin');

    $agent = User::factory()->create(['provider_id' => $provider->id]);
    $agent->assignRole('agent');

    // Give the agent a token so we can verify it gets revoked.
    $agent->createToken('agent-token');
    expect($agent->tokens()->count())->toBe(1);

    $this->actingAs($admin, 'sanctum')
        ->deleteJson("/api/users/{$agent->id}")
        ->assertOk()
        ->assertJson(['message' => 'User deactivated successfully.']);

    // Tokens should be revoked.
    expect($agent->tokens()->count())->toBe(0);
});

test('a provider-admin cannot deactivate themselves', function () {
    $this->seed(RoleSeeder::class);

    $provider = Provider::factory()->create();
    $admin = User::factory()->create(['provider_id' => $provider->id]);
    $admin->assignRole('provider-admin');

    $this->actingAs($admin, 'sanctum')
        ->deleteJson("/api/users/{$admin->id}")
        ->assertForbidden();
});

// ---------------------------------------------------------------------------
// Tenant isolation — Provider A cannot manage Provider B's users
// ---------------------------------------------------------------------------

test('a provider-admin from provider A cannot view a user from provider B', function () {
    $this->seed(RoleSeeder::class);

    $providerA = Provider::factory()->create();
    $providerB = Provider::factory()->create();

    $adminA = User::factory()->create(['provider_id' => $providerA->id]);
    $adminA->assignRole('provider-admin');

    $userB = User::factory()->create(['provider_id' => $providerB->id]);
    $userB->assignRole('agent');

    $this->actingAs($adminA, 'sanctum')
        ->getJson("/api/users/{$userB->id}")
        ->assertForbidden();
});

test('a provider-admin from provider A cannot update a user from provider B', function () {
    $this->seed(RoleSeeder::class);

    $providerA = Provider::factory()->create();
    $providerB = Provider::factory()->create();

    $adminA = User::factory()->create(['provider_id' => $providerA->id]);
    $adminA->assignRole('provider-admin');

    $userB = User::factory()->create(['provider_id' => $providerB->id]);
    $userB->assignRole('agent');

    $this->actingAs($adminA, 'sanctum')
        ->patchJson("/api/users/{$userB->id}", ['name' => 'Hijacked'])
        ->assertForbidden();
});

test('a provider-admin from provider A cannot delete a user from provider B', function () {
    $this->seed(RoleSeeder::class);

    $providerA = Provider::factory()->create();
    $providerB = Provider::factory()->create();

    $adminA = User::factory()->create(['provider_id' => $providerA->id]);
    $adminA->assignRole('provider-admin');

    $userB = User::factory()->create(['provider_id' => $providerB->id]);
    $userB->assignRole('agent');

    $this->actingAs($adminA, 'sanctum')
        ->deleteJson("/api/users/{$userB->id}")
        ->assertForbidden();
});

test('the user index only returns users from the acting admin provider', function () {
    $this->seed(RoleSeeder::class);

    $providerA = Provider::factory()->create();
    $providerB = Provider::factory()->create();

    $adminA = User::factory()->create(['provider_id' => $providerA->id]);
    $adminA->assignRole('provider-admin');

    $agentA = User::factory()->create(['provider_id' => $providerA->id]);
    $agentA->assignRole('agent');

    $userB = User::factory()->create(['provider_id' => $providerB->id]);
    $userB->assignRole('agent');

    $response = $this->actingAs($adminA, 'sanctum')
        ->getJson('/api/users');

    $response->assertOk();
    $returnedIds = collect($response->json('data'))->pluck('id')->all();

    expect($returnedIds)->toContain($adminA->id)
        ->toContain($agentA->id)
        ->not->toContain($userB->id);
});

test('an agent cannot access user management endpoints', function () {
    $this->seed(RoleSeeder::class);

    $provider = Provider::factory()->create();
    $agent = User::factory()->create(['provider_id' => $provider->id]);
    $agent->assignRole('agent');

    $this->actingAs($agent, 'sanctum')
        ->getJson('/api/users')
        ->assertForbidden();
});

test('a rider cannot access user management endpoints', function () {
    $this->seed(RoleSeeder::class);

    $provider = Provider::factory()->create();
    $rider = User::factory()->create(['provider_id' => $provider->id]);
    $rider->assignRole('rider');

    $this->actingAs($rider, 'sanctum')
        ->getJson('/api/users')
        ->assertForbidden();
});

test('creating a user with role super-admin is rejected', function () {
    $this->seed(RoleSeeder::class);

    $provider = Provider::factory()->create();
    $admin = User::factory()->create(['provider_id' => $provider->id]);
    $admin->assignRole('provider-admin');

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/users', [
            'name'     => 'Hacker',
            'email'    => 'hacker@example.com',
            'password' => 'secret123',
            'role'     => 'super-admin', // not allowed
        ])
        ->assertUnprocessable();
});
