<?php

use App\Models\Branch;
use App\Models\Provider;
use App\Models\SubscriptionPlan;
use App\Models\Till;
use App\Models\TillPayment;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * Branches, tills, and payment visibility.
 *
 * The heart of the requirement: a branch manager only ever sees THEIR
 * branch's tills and payments; the provider-admin sees everything and
 * gets tenant-wide aggregates.
 */

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    $plan = SubscriptionPlan::factory()->create();
    $this->provider = Provider::factory()->create(['subscription_plan_id' => $plan->id]);

    // Two branches: Ruiru (our manager's) and Juja (someone else's).
    $this->ruiru = Branch::factory()->create(['provider_id' => $this->provider->id, 'name' => 'Ruiru', 'code' => 'RUIRU']);
    $this->juja  = Branch::factory()->create(['provider_id' => $this->provider->id, 'name' => 'Juja', 'code' => 'JUJA']);

    $this->admin = User::factory()->create([
        'provider_id' => $this->provider->id,
        'email'       => 'admin@courier.test',
        'password'    => Hash::make('password'),
    ]);
    $this->admin->assignRole('provider-admin');

    $this->manager = User::factory()->create([
        'provider_id' => $this->provider->id,
        'branch_id'   => $this->ruiru->id,
        'email'       => 'manager@courier.test',
        'password'    => Hash::make('password'),
    ]);
    $this->manager->assignRole('manager');

    $this->adminToken = $this->postJson('/api/auth/login', [
        'email' => 'admin@courier.test', 'password' => 'password',
    ])->assertOk()->json('token');

    $this->managerToken = $this->postJson('/api/auth/login', [
        'email' => 'manager@courier.test', 'password' => 'password',
    ])->assertOk()->json('token');

    // The test app caches the resolved user per guard between requests;
    // clear so admin/manager tokens resolve independently per call.
    $this->refreshGuards = fn () => app('auth')->forgetGuards();
});

// ─────────────────────────────────────────────────────────── branches ──────

test('admin creates, lists and updates branches', function () {
    $this->withToken($this->adminToken)
        ->postJson('/api/branches', ['name' => 'Kimbo', 'code' => 'KIMBO'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Kimbo');

    $res = $this->withToken($this->adminToken)->getJson('/api/branches')->assertOk();
    expect(collect($res->json('data'))->pluck('name'))->toContain('Kimbo', 'Ruiru', 'Juja');

    $id = collect($res->json('data'))->firstWhere('name', 'Kimbo')['id'];
    $this->withToken($this->adminToken)
        ->patchJson("/api/branches/{$id}", ['status' => 'inactive'])
        ->assertOk()
        ->assertJsonPath('data.status', 'inactive');
});

test('duplicate branch code within the tenant is rejected', function () {
    $this->withToken($this->adminToken)
        ->postJson('/api/branches', ['name' => 'Ruiru 2', 'code' => 'RUIRU'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code']);
});

test('managers cannot manage branches', function () {
    $this->withToken($this->managerToken)
        ->postJson('/api/branches', ['name' => 'Rogue', 'code' => 'ROGUE'])
        ->assertForbidden();
});

// ─────────────────────────────────────────────────────────────── tills ──────

test('admin registers a till on any branch', function () {
    $this->withToken($this->adminToken)
        ->postJson('/api/tills', [
            'name' => 'Juja stage till', 'till_number' => '3020901', 'branch_id' => $this->juja->id,
        ])
        ->assertCreated()
        ->assertJsonPath('data.branch.name', 'Juja');
});

test('a manager registers a till and it is pinned to THEIR branch', function () {
    // Even if the manager tries to sneak another branch_id in.
    $this->withToken($this->managerToken)
        ->postJson('/api/tills', [
            'name' => 'Ruiru stage till', 'till_number' => '3020897', 'branch_id' => $this->juja->id,
        ])
        ->assertCreated()
        ->assertJsonPath('data.branch.name', 'Ruiru');
});

test('a manager only lists their own branch tills', function () {
    Till::factory()->create(['provider_id' => $this->provider->id, 'branch_id' => $this->ruiru->id, 'name' => 'Ruiru till']);
    Till::factory()->create(['provider_id' => $this->provider->id, 'branch_id' => $this->juja->id, 'name' => 'Juja till']);

    $res = $this->withToken($this->managerToken)->getJson('/api/tills')->assertOk();

    expect(collect($res->json('data'))->pluck('name')->all())->toBe(['Ruiru till']);

    ($this->refreshGuards)();
    $adminRes = $this->withToken($this->adminToken)->getJson('/api/tills')->assertOk();
    expect($adminRes->json('data'))->toHaveCount(2);
});

test('a manager cannot touch another branch\'s till', function () {
    $jujaTill = Till::factory()->create(['provider_id' => $this->provider->id, 'branch_id' => $this->juja->id]);

    $this->withToken($this->managerToken)
        ->patchJson("/api/tills/{$jujaTill->id}", ['name' => 'Hijacked'])
        ->assertForbidden();
});

test('till numbers are globally unique', function () {
    Till::factory()->create(['till_number' => '3020911']); // another tenant entirely

    $this->withToken($this->adminToken)
        ->postJson('/api/tills', [
            'name' => 'Clash till', 'till_number' => '3020911', 'branch_id' => $this->ruiru->id,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['till_number']);
});

// ─────────────────────────────────────────────────── payment visibility ──────

test('a manager sees only their branch payments; admin sees all plus totals', function () {
    $ruiruTill = Till::factory()->create(['provider_id' => $this->provider->id, 'branch_id' => $this->ruiru->id]);
    $jujaTill  = Till::factory()->create(['provider_id' => $this->provider->id, 'branch_id' => $this->juja->id]);

    TillPayment::factory()->create([
        'provider_id' => $this->provider->id, 'till_id' => $ruiruTill->id,
        'branch_id' => $this->ruiru->id, 'amount' => 20000, // KES 200
    ]);
    TillPayment::factory()->create([
        'provider_id' => $this->provider->id, 'till_id' => $jujaTill->id,
        'branch_id' => $this->juja->id, 'amount' => 30000, // KES 300
    ]);

    // Manager: only Ruiru's payment, total = 200.
    $managerRes = $this->withToken($this->managerToken)->getJson('/api/till-payments')->assertOk();
    expect($managerRes->json('data'))->toHaveCount(1);
    expect($managerRes->json('meta.total_amount'))->toBe(20000);

    // Manager cannot widen the window with a branch filter.
    ($this->refreshGuards)();
    $sneaky = $this->withToken($this->managerToken)
        ->getJson("/api/till-payments?branch_id={$this->juja->id}")->assertOk();
    expect($sneaky->json('data'))->toHaveCount(1);
    expect($sneaky->json('meta.total_amount'))->toBe(20000);

    // Admin: both payments, aggregate total = 500.
    ($this->refreshGuards)();
    $adminRes = $this->withToken($this->adminToken)->getJson('/api/till-payments')->assertOk();
    expect($adminRes->json('data'))->toHaveCount(2);
    expect($adminRes->json('meta.total_amount'))->toBe(50000);

    // Admin CAN filter down to one branch.
    ($this->refreshGuards)();
    $filtered = $this->withToken($this->adminToken)
        ->getJson("/api/till-payments?branch_id={$this->juja->id}")->assertOk();
    expect($filtered->json('data'))->toHaveCount(1);
    expect($filtered->json('meta.total_amount'))->toBe(30000);
});

test('till payments from another tenant are invisible', function () {
    TillPayment::factory()->create(['amount' => 99999]); // other provider

    $res = $this->withToken($this->adminToken)->getJson('/api/till-payments')->assertOk();
    expect($res->json('data'))->toHaveCount(0);
    expect($res->json('meta.total_amount'))->toBe(0);
});

test('agents cannot access tills or till payments', function () {
    $agent = User::factory()->create([
        'provider_id' => $this->provider->id,
        'email'       => 'agent@courier.test',
        'password'    => Hash::make('password'),
    ]);
    $agent->assignRole('agent');

    $agentToken = $this->postJson('/api/auth/login', [
        'email' => 'agent@courier.test', 'password' => 'password',
    ])->assertOk()->json('token');

    $this->withToken($agentToken)->getJson('/api/tills')->assertForbidden();
    ($this->refreshGuards)();
    $this->withToken($agentToken)->getJson('/api/till-payments')->assertForbidden();
});
