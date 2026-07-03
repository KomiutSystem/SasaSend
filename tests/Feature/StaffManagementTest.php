<?php

use App\Models\Branch;
use App\Models\Provider;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * Staff management (HR): provider-admins hire/fire branch managers, agents
 * and riders. Turnover is fast in SACCOs — suspension must lock people out
 * IMMEDIATELY (tokens revoked), not at their next login.
 */

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    $plan = SubscriptionPlan::factory()->create();
    $this->provider = Provider::factory()->create(['subscription_plan_id' => $plan->id]);
    $this->branch = Branch::factory()->create(['provider_id' => $this->provider->id]);

    $this->admin = User::factory()->create([
        'provider_id' => $this->provider->id,
        'email'       => 'hr@courier.test',
        'password'    => Hash::make('password'),
    ]);
    $this->admin->assignRole('provider-admin');

    $this->token = $this->postJson('/api/auth/login', [
        'email' => 'hr@courier.test', 'password' => 'password',
    ])->assertOk()->json('token');
});

function hireManagerPayload(Branch $branch, array $overrides = []): array
{
    return array_merge([
        'name'      => 'Wairungu Wairimu',
        'email'     => 'wairungu@courier.test',
        'phone'     => '0721315804',
        'password'  => 'secret1234',
        'role'      => 'manager',
        'branch_id' => $branch->id,
    ], $overrides);
}

test('admin hires a manager pinned to a branch', function () {
    $this->withToken($this->token)
        ->postJson('/api/staff', hireManagerPayload($this->branch))
        ->assertCreated()
        ->assertJsonPath('data.branch.id', $this->branch->id)
        ->assertJsonPath('data.status', 'active');

    $manager = User::where('email', 'wairungu@courier.test')->first();
    expect($manager->hasRole('manager'))->toBeTrue();
    expect($manager->provider_id)->toBe($this->provider->id);
    expect($manager->branch_id)->toBe($this->branch->id);
});

test('a manager cannot be hired without a branch', function () {
    $this->withToken($this->token)
        ->postJson('/api/staff', hireManagerPayload($this->branch, ['branch_id' => null]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['branch_id']);
});

test('a branch from another provider is rejected', function () {
    $foreign = Branch::factory()->create(); // different provider

    $this->withToken($this->token)
        ->postJson('/api/staff', hireManagerPayload($this->branch, ['branch_id' => $foreign->id]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['branch_id']);
});

test('suspending staff revokes their tokens and blocks login immediately', function () {
    $this->withToken($this->token)
        ->postJson('/api/staff', hireManagerPayload($this->branch))
        ->assertCreated();

    // The manager logs in and has a working token.
    $managerToken = $this->postJson('/api/auth/login', [
        'email' => 'wairungu@courier.test', 'password' => 'secret1234',
    ])->assertOk()->json('token');

    $this->withToken($managerToken)->getJson('/api/me')->assertOk();

    // Fired: HR flips them to suspended.
    $manager = User::where('email', 'wairungu@courier.test')->first();
    $this->withToken($this->token)
        ->patchJson("/api/staff/{$manager->id}", ['status' => 'suspended'])
        ->assertOk()
        ->assertJsonPath('data.status', 'suspended');

    // Their live token is dead AND they cannot log back in.
    // (forgetGuards: the test app caches the resolved user per guard between
    // requests; real requests re-resolve the token from the DB every time.)
    app('auth')->forgetGuards();
    $this->withToken($managerToken)->getJson('/api/me')->assertUnauthorized();
    $this->postJson('/api/auth/login', [
        'email' => 'wairungu@courier.test', 'password' => 'secret1234',
    ])->assertForbidden();
});

test('deleting staff removes the account', function () {
    $this->withToken($this->token)
        ->postJson('/api/staff', hireManagerPayload($this->branch))
        ->assertCreated();

    $manager = User::where('email', 'wairungu@courier.test')->first();

    $this->withToken($this->token)
        ->deleteJson("/api/staff/{$manager->id}")
        ->assertOk();

    expect(User::find($manager->id))->toBeNull();
});

test('an admin cannot suspend themselves', function () {
    $this->withToken($this->token)
        ->patchJson("/api/staff/{$this->admin->id}", ['status' => 'suspended'])
        ->assertStatus(422);
});

test('admin accounts are off limits on the staff roster', function () {
    $otherAdmin = User::factory()->create(['provider_id' => $this->provider->id]);
    $otherAdmin->assignRole('provider-admin');

    $this->withToken($this->token)
        ->patchJson("/api/staff/{$otherAdmin->id}", ['status' => 'suspended'])
        ->assertStatus(422);
});

test('staff from another provider are invisible (404)', function () {
    $foreignUser = User::factory()->create(); // other provider
    $foreignUser->assignRole('agent');

    $this->withToken($this->token)
        ->patchJson("/api/staff/{$foreignUser->id}", ['name' => 'X'])
        ->assertNotFound();
});

test('non-admin roles cannot access the staff API', function () {
    $agent = User::factory()->create([
        'provider_id' => $this->provider->id,
        'email'       => 'agent@courier.test',
        'password'    => Hash::make('password'),
    ]);
    $agent->assignRole('agent');

    $agentToken = $this->postJson('/api/auth/login', [
        'email' => 'agent@courier.test', 'password' => 'password',
    ])->assertOk()->json('token');

    $this->withToken($agentToken)->getJson('/api/staff')->assertForbidden();
});

test('the roster lists staff with role and branch, filterable', function () {
    $this->withToken($this->token)
        ->postJson('/api/staff', hireManagerPayload($this->branch))
        ->assertCreated();

    $res = $this->withToken($this->token)
        ->getJson('/api/staff?role=manager')
        ->assertOk();

    expect($res->json('data'))->toHaveCount(1);
    expect($res->json('data.0.roles'))->toContain('manager');
    expect($res->json('data.0.branch.name'))->toBe($this->branch->name);
});

/*
|--------------------------------------------------------------------------
| Rider ↔ staff sync — hiring a rider must create an operational Rider row
| so they show on the Riders page and can be assigned / GPS-tracked.
|--------------------------------------------------------------------------
*/

function hireRiderPayload(array $overrides = []): array
{
    return array_merge([
        'name'     => 'Chege Rider',
        'email'    => 'chege@courier.test',
        'phone'    => '0705708643',
        'password' => 'secret1234',
        'role'     => 'rider',
    ], $overrides);
}

test('hiring a rider creates a matching Rider that shows on the Riders page', function () {
    $this->withToken($this->token)
        ->postJson('/api/staff', hireRiderPayload())
        ->assertCreated();

    $user = User::where('email', 'chege@courier.test')->first();
    expect($user->hasRole('rider'))->toBeTrue();

    $rider = App\Models\Rider::withoutGlobalScopes()->where('user_id', $user->id)->first();
    expect($rider)->not->toBeNull();
    expect($rider->name)->toBe('Chege Rider');
    expect($rider->status)->toBe('active');
    expect($rider->provider_id)->toBe($this->provider->id);

    $this->withToken($this->token)
        ->getJson('/api/riders')
        ->assertOk()
        ->assertJsonFragment(['name' => 'Chege Rider']);
});

test('a rider must be hired with a phone number', function () {
    $this->withToken($this->token)
        ->postJson('/api/staff', hireRiderPayload(['phone' => null]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('phone');
});

test('suspending a rider staff member deactivates their Rider record', function () {
    $this->withToken($this->token)->postJson('/api/staff', hireRiderPayload())->assertCreated();
    $user = User::where('email', 'chege@courier.test')->first();

    $this->withToken($this->token)
        ->patchJson("/api/staff/{$user->id}", ['status' => 'suspended'])
        ->assertOk();

    $rider = App\Models\Rider::withoutGlobalScopes()->where('user_id', $user->id)->first();
    expect($rider->status)->toBe('inactive');
});

test('removing a rider staff member deletes their Rider record', function () {
    $this->withToken($this->token)->postJson('/api/staff', hireRiderPayload())->assertCreated();
    $user = User::where('email', 'chege@courier.test')->first();

    $this->withToken($this->token)->deleteJson("/api/staff/{$user->id}")->assertOk();

    expect(App\Models\Rider::withoutGlobalScopes()->where('user_id', $user->id)->exists())->toBeFalse();
});
