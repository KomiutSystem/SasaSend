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
 * The admin dashboard: tenant-wide aggregates the provider-admin sees —
 * every branch's takings, all parcels, staff headcount. Managers get a 403;
 * their world is their own branch.
 */

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    $plan = SubscriptionPlan::factory()->create();
    $this->provider = Provider::factory()->create(['subscription_plan_id' => $plan->id]);

    $this->ruiru = Branch::factory()->create(['provider_id' => $this->provider->id, 'name' => 'Ruiru']);
    $this->juja  = Branch::factory()->create(['provider_id' => $this->provider->id, 'name' => 'Juja']);

    $this->admin = User::factory()->create([
        'provider_id' => $this->provider->id,
        'email'       => 'admin@courier.test',
        'password'    => Hash::make('password'),
    ]);
    $this->admin->assignRole('provider-admin');

    $this->adminToken = $this->postJson('/api/auth/login', [
        'email' => 'admin@courier.test', 'password' => 'password',
    ])->assertOk()->json('token');
});

test('the summary aggregates revenue across all branches', function () {
    $ruiruTill = Till::factory()->create(['provider_id' => $this->provider->id, 'branch_id' => $this->ruiru->id]);
    $jujaTill  = Till::factory()->create(['provider_id' => $this->provider->id, 'branch_id' => $this->juja->id]);

    // Two payments today, one last week.
    TillPayment::factory()->create([
        'provider_id' => $this->provider->id, 'till_id' => $ruiruTill->id,
        'branch_id' => $this->ruiru->id, 'amount' => 20000, 'paid_at' => now(),
    ]);
    TillPayment::factory()->create([
        'provider_id' => $this->provider->id, 'till_id' => $jujaTill->id,
        'branch_id' => $this->juja->id, 'amount' => 30000, 'paid_at' => now(),
    ]);
    TillPayment::factory()->create([
        'provider_id' => $this->provider->id, 'till_id' => $jujaTill->id,
        'branch_id' => $this->juja->id, 'amount' => 10000, 'paid_at' => now()->subWeek(),
    ]);

    $res = $this->withToken($this->adminToken)->getJson('/api/dashboard/admin')->assertOk();

    expect($res->json('data.revenue.total_amount'))->toBe(60000);
    expect($res->json('data.revenue.today_amount'))->toBe(50000);
    expect($res->json('data.revenue.payments_count'))->toBe(3);

    // Per-branch breakdown.
    $branches = collect($res->json('data.branches'));
    expect($branches)->toHaveCount(2);

    $juja = $branches->firstWhere('name', 'Juja');
    expect($juja['revenue_total'])->toBe(40000);
    expect($juja['revenue_today'])->toBe(30000);
    expect($juja['payments_count'])->toBe(2);
    expect($juja['tills_count'])->toBe(1);

    $ruiru = $branches->firstWhere('name', 'Ruiru');
    expect($ruiru['revenue_total'])->toBe(20000);
});

test('staff headcount is broken down by role', function () {
    $manager = User::factory()->create(['provider_id' => $this->provider->id, 'branch_id' => $this->ruiru->id]);
    $manager->assignRole('manager');
    $agent = User::factory()->create(['provider_id' => $this->provider->id]);
    $agent->assignRole('agent');

    $res = $this->withToken($this->adminToken)->getJson('/api/dashboard/admin')->assertOk();

    expect($res->json('data.staff.managers'))->toBe(1);
    expect($res->json('data.staff.agents'))->toBe(1);
    expect($res->json('data.staff.riders'))->toBe(0);
});

test('another tenant\'s money never leaks into the aggregates', function () {
    TillPayment::factory()->create(['amount' => 999999]); // different provider

    $res = $this->withToken($this->adminToken)->getJson('/api/dashboard/admin')->assertOk();

    expect($res->json('data.revenue.total_amount'))->toBe(0);
});

test('managers cannot open the admin dashboard', function () {
    $manager = User::factory()->create([
        'provider_id' => $this->provider->id,
        'branch_id'   => $this->ruiru->id,
        'email'       => 'manager@courier.test',
        'password'    => Hash::make('password'),
    ]);
    $manager->assignRole('manager');

    $managerToken = $this->postJson('/api/auth/login', [
        'email' => 'manager@courier.test', 'password' => 'password',
    ])->assertOk()->json('token');

    $this->withToken($managerToken)->getJson('/api/dashboard/admin')->assertForbidden();
});
