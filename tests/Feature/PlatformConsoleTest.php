<?php

use App\Models\Branch;
use App\Models\Parcel;
use App\Models\PickupPoint;
use App\Models\Provider;
use App\Models\SubscriptionPlan;
use App\Models\Till;
use App\Models\TillPayment;
use App\Models\User;
use App\Support\CurrentProvider;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * The platform console API: whole-platform overview, cross-tenant
 * transactions, and manual customer onboarding (customers never
 * self-register — platform staff create them).
 */

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    $this->superAdmin = User::factory()->create([
        'provider_id' => null,
        'email'       => 'staff@sasasend.app',
        'password'    => Hash::make('password'),
    ]);
    $this->superAdmin->assignRole('super-admin');
});

// ─────────────────────────────────────────────────────────── overview ──────

test('the overview aggregates customers, money, parcels and alerts platform-wide', function () {
    $plan = SubscriptionPlan::factory()->create();

    // Two customers with different statuses.
    $active    = Provider::factory()->create(['subscription_plan_id' => $plan->id, 'status' => 'active']);
    $suspended = Provider::factory()->create([
        'subscription_plan_id' => $plan->id,
        'status'               => 'suspended',
    ]);

    // Money on both tenants + one unmatched payment (till nobody registered).
    $branch = Branch::factory()->create(['provider_id' => $active->id]);
    $till   = Till::factory()->create(['provider_id' => $active->id, 'branch_id' => $branch->id]);
    TillPayment::factory()->create([
        'provider_id' => $active->id, 'till_id' => $till->id,
        'branch_id' => $branch->id, 'amount' => 20000, 'paid_at' => now(),
    ]);
    TillPayment::factory()->create([
        'provider_id' => null, 'till_id' => null, 'branch_id' => null,
        'amount' => 5000, 'paid_at' => now(),
    ]);

    $res = $this->actingAs($this->superAdmin, 'sanctum')
        ->getJson('/api/admin/overview')
        ->assertOk();

    expect($res->json('data.customers.total'))->toBe(2);
    expect($res->json('data.customers.by_status.active'))->toBe(1);
    expect($res->json('data.customers.by_status.suspended'))->toBe(1);

    expect($res->json('data.transactions.total_amount'))->toBe(25000);
    expect($res->json('data.transactions.unmatched_count'))->toBe(1);

    expect($res->json('data.alerts.unmatched_payments'))->toBe(1);
});

test('tenant admins cannot open the platform overview', function () {
    $plan = SubscriptionPlan::factory()->create();
    $provider = Provider::factory()->create(['subscription_plan_id' => $plan->id]);
    $tenantAdmin = User::factory()->create(['provider_id' => $provider->id]);
    $tenantAdmin->assignRole('provider-admin');

    $this->actingAs($tenantAdmin, 'sanctum')
        ->getJson('/api/admin/overview')
        ->assertForbidden();
});

// ──────────────────────────────────────────────────────── transactions ──────

test('transactions list every tenant\'s payments with customer names, and can filter to unmatched', function () {
    $plan = SubscriptionPlan::factory()->create();
    $a = Provider::factory()->create(['subscription_plan_id' => $plan->id, 'display_name' => 'Courier A']);
    $b = Provider::factory()->create(['subscription_plan_id' => $plan->id, 'display_name' => 'Courier B']);

    foreach ([$a, $b] as $p) {
        $branch = Branch::factory()->create(['provider_id' => $p->id]);
        $till = Till::factory()->create(['provider_id' => $p->id, 'branch_id' => $branch->id]);
        TillPayment::factory()->create([
            'provider_id' => $p->id, 'till_id' => $till->id,
            'branch_id' => $branch->id, 'amount' => 10000, 'paid_at' => now(),
        ]);
    }
    TillPayment::factory()->create([
        'provider_id' => null, 'till_id' => null, 'branch_id' => null,
        'amount' => 7000, 'paid_at' => now(), 'trans_id' => 'THORPHAN01',
    ]);

    $res = $this->actingAs($this->superAdmin, 'sanctum')
        ->getJson('/api/admin/transactions')
        ->assertOk();

    expect($res->json('data'))->toHaveCount(3);
    expect($res->json('meta.total_amount'))->toBe(27000);
    expect(collect($res->json('data'))->pluck('provider.name')->filter()->unique()->sort()->values()->all())
        ->toBe(['Courier A', 'Courier B']);

    // Unmatched-only view for reconciliation.
    $unmatched = $this->actingAs($this->superAdmin, 'sanctum')
        ->getJson('/api/admin/transactions?unmatched=1')
        ->assertOk();

    expect($unmatched->json('data'))->toHaveCount(1);
    expect($unmatched->json('data.0.trans_id'))->toBe('THORPHAN01');
    expect($unmatched->json('data.0.provider'))->toBeNull();
});

// ──────────────────────────────────────── manual customer onboarding ──────

test('staff create a customer with white-label identity; it defaults to active', function () {
    $plan = SubscriptionPlan::factory()->create(['is_public' => true]);

    $res = $this->actingAs($this->superAdmin, 'sanctum')
        ->postJson('/api/admin/providers', [
            'name'                 => 'Acme Couriers Ltd',
            'display_name'         => 'Acme Couriers',
            'subdomain'            => 'acme',
            'country'              => 'KE',
            'currency'             => 'KES',
            'subscription_plan_id' => $plan->id,
            'support_phone'        => '+254700000001',
            'admin_name'           => 'Jane Admin',
            'admin_email'          => 'jane@acme.co.ke',
            'admin_password'       => 'secret1234',
        ])
        ->assertCreated();

    $provider = Provider::where('subdomain', 'acme')->first();
    expect($provider)->not->toBeNull();
    expect($provider->slug)->toBe('acme'); // defaulted from subdomain
    expect($provider->display_name)->toBe('Acme Couriers');
    expect($provider->status)->toBe(Provider::STATUS_ACTIVE);

    // The tenant admin was provisioned and can sign in on the tenant page.
    $res->assertJsonPath('data.subdomain', 'acme');
    $this->postJson('/api/auth/login', [
        'email' => 'jane@acme.co.ke', 'password' => 'secret1234',
    ])->assertOk();
});

test('a reserved or duplicate subdomain is rejected', function () {
    $plan = SubscriptionPlan::factory()->create();
    Provider::factory()->create(['subdomain' => 'taken', 'subscription_plan_id' => $plan->id]);

    $payload = fn (string $sub) => [
        'name' => 'X Ltd', 'subdomain' => $sub, 'country' => 'KE', 'currency' => 'KES',
        'admin_name' => 'A', 'admin_email' => "a-{$sub}@x.co", 'admin_password' => 'secret1234',
    ];

    $this->actingAs($this->superAdmin, 'sanctum')
        ->postJson('/api/admin/providers', $payload('admin'))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['subdomain']);

    $this->actingAs($this->superAdmin, 'sanctum')
        ->postJson('/api/admin/providers', $payload('taken'))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['subdomain']);
});
