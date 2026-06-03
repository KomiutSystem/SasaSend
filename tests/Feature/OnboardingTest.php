<?php

use App\Models\Provider;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

// ───────────────────────────────────────────────────────────── helpers ──

function makeSuperAdmin(): User
{
    $user = User::factory()->create(['provider_id' => null]);
    $user->assignRole('super-admin');
    return $user;
}

if (! function_exists('makeProviderAdmin')) {
    function makeProviderAdmin(Provider $provider): User
    {
        $user = User::factory()->create(['provider_id' => $provider->id]);
        $user->assignRole('provider-admin');
        return $user;
    }
}

// ═══════════════════════════════════════════════════════════ PLANS ══════

test('super-admin can list plans', function () {
    $admin = makeSuperAdmin();
    SubscriptionPlan::factory()->count(3)->create();

    $this->actingAs($admin, 'sanctum')
        ->getJson('/api/admin/plans')
        ->assertOk()
        ->assertJsonStructure(['data' => [['id', 'name', 'monthly_price', 'currency', 'parcel_quota', 'overage_unit_price']]]);
});

test('super-admin can create a plan', function () {
    $admin = makeSuperAdmin();

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/admin/plans', [
            'name'               => 'Starter',
            'monthly_price'      => 500000,
            'currency'           => 'KES',
            'parcel_quota'       => 1000,
            'overage_unit_price' => 5000,
        ])
        ->assertCreated()
        ->assertJsonFragment(['name' => 'Starter', 'monthly_price' => 500000]);

    expect(SubscriptionPlan::where('name', 'Starter')->exists())->toBeTrue();
});

test('super-admin can show a plan', function () {
    $admin = makeSuperAdmin();
    $plan  = SubscriptionPlan::factory()->create(['name' => 'Pro']);

    $this->actingAs($admin, 'sanctum')
        ->getJson("/api/admin/plans/{$plan->id}")
        ->assertOk()
        ->assertJsonFragment(['name' => 'Pro']);
});

test('super-admin can update a plan', function () {
    $admin = makeSuperAdmin();
    $plan  = SubscriptionPlan::factory()->create(['monthly_price' => 100000]);

    $this->actingAs($admin, 'sanctum')
        ->putJson("/api/admin/plans/{$plan->id}", ['monthly_price' => 250000])
        ->assertOk()
        ->assertJsonFragment(['monthly_price' => 250000]);
});

test('super-admin can delete a plan', function () {
    $admin = makeSuperAdmin();
    $plan  = SubscriptionPlan::factory()->create();

    $this->actingAs($admin, 'sanctum')
        ->deleteJson("/api/admin/plans/{$plan->id}")
        ->assertNoContent();

    expect(SubscriptionPlan::find($plan->id))->toBeNull();
});

test('non-super-admin is forbidden from listing plans', function () {
    $provider     = Provider::factory()->create();
    $providerAdmin = makeProviderAdmin($provider);

    $this->actingAs($providerAdmin, 'sanctum')
        ->getJson('/api/admin/plans')
        ->assertForbidden();
});

test('non-super-admin is forbidden from creating a plan', function () {
    $provider     = Provider::factory()->create();
    $providerAdmin = makeProviderAdmin($provider);

    $this->actingAs($providerAdmin, 'sanctum')
        ->postJson('/api/admin/plans', [
            'name'               => 'Hacked',
            'monthly_price'      => 0,
            'currency'           => 'KES',
            'parcel_quota'       => 99999,
            'overage_unit_price' => 0,
        ])
        ->assertForbidden();
});

test('unauthenticated user cannot access plans', function () {
    $this->getJson('/api/admin/plans')->assertUnauthorized();
});

// ═══════════════════════════════════════════════════════ PROVIDERS ══════

test('super-admin can list providers', function () {
    $admin = makeSuperAdmin();
    Provider::factory()->count(2)->create();

    $this->actingAs($admin, 'sanctum')
        ->getJson('/api/admin/providers')
        ->assertOk()
        ->assertJsonStructure(['data' => [['id', 'name', 'slug', 'country', 'currency', 'status']]]);
});

test('super-admin can create a provider with initial admin user', function () {
    $admin = makeSuperAdmin();
    $plan  = SubscriptionPlan::factory()->create();

    $response = $this->actingAs($admin, 'sanctum')
        ->postJson('/api/admin/providers', [
            'name'                 => 'Boda Express',
            'slug'                 => 'boda-express',
            'country'              => 'KE',
            'currency'             => 'KES',
            'status'               => 'active',
            'subscription_plan_id' => $plan->id,
            'admin_name'           => 'Jane Doe',
            'admin_email'          => 'jane@bodaexpress.co.ke',
            'admin_password'       => 'secret1234',
        ])
        ->assertCreated();

    // Provider persisted
    $provider = Provider::where('slug', 'boda-express')->first();
    expect($provider)->not->toBeNull();

    // Admin user created and linked
    $adminUser = User::where('email', 'jane@bodaexpress.co.ke')->first();
    expect($adminUser)->not->toBeNull();
    expect($adminUser->provider_id)->toBe($provider->id);
    expect($adminUser->hasRole('provider-admin'))->toBeTrue();

    // Response includes admin_user_id meta
    $response->assertJsonPath('meta.admin_user_id', $adminUser->id);
});

test('super-admin can show a provider', function () {
    $admin    = makeSuperAdmin();
    $provider = Provider::factory()->create(['name' => 'Matatu Co']);

    $this->actingAs($admin, 'sanctum')
        ->getJson("/api/admin/providers/{$provider->id}")
        ->assertOk()
        ->assertJsonFragment(['name' => 'Matatu Co']);
});

test('super-admin can update a provider', function () {
    $admin    = makeSuperAdmin();
    $provider = Provider::factory()->create(['status' => 'active']);

    $this->actingAs($admin, 'sanctum')
        ->putJson("/api/admin/providers/{$provider->id}", ['status' => 'suspended'])
        ->assertOk()
        ->assertJsonFragment(['status' => 'suspended']);
});

test('super-admin can delete a provider', function () {
    $admin    = makeSuperAdmin();
    $provider = Provider::factory()->create();

    $this->actingAs($admin, 'sanctum')
        ->deleteJson("/api/admin/providers/{$provider->id}")
        ->assertNoContent();

    expect(Provider::find($provider->id))->toBeNull();
});

test('non-super-admin is forbidden from listing providers', function () {
    $provider     = Provider::factory()->create();
    $providerAdmin = makeProviderAdmin($provider);

    $this->actingAs($providerAdmin, 'sanctum')
        ->getJson('/api/admin/providers')
        ->assertForbidden();
});

test('non-super-admin is forbidden from creating a provider', function () {
    $provider     = Provider::factory()->create();
    $providerAdmin = makeProviderAdmin($provider);

    $this->actingAs($providerAdmin, 'sanctum')
        ->postJson('/api/admin/providers', [
            'name'           => 'Shadow Provider',
            'slug'           => 'shadow',
            'country'        => 'KE',
            'currency'       => 'KES',
            'admin_name'     => 'Shadow',
            'admin_email'    => 'shadow@example.com',
            'admin_password' => 'password123',
        ])
        ->assertForbidden();
});

test('creating a provider with duplicate slug returns 422', function () {
    $admin = makeSuperAdmin();
    Provider::factory()->create(['slug' => 'existing-slug']);

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/admin/providers', [
            'name'           => 'Another',
            'slug'           => 'existing-slug',
            'country'        => 'KE',
            'currency'       => 'KES',
            'admin_name'     => 'Bob',
            'admin_email'    => 'bob@example.com',
            'admin_password' => 'password123',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slug']);
});

// ══════════════════════════════════════════════════ SUBSCRIPTIONS ══════

test('super-admin can create a subscription', function () {
    $admin    = makeSuperAdmin();
    $provider = Provider::factory()->create();
    $plan     = SubscriptionPlan::factory()->create();

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/admin/subscriptions', [
            'provider_id'          => $provider->id,
            'subscription_plan_id' => $plan->id,
            'period_start'         => '2026-06-01',
            'period_end'           => '2026-07-01',
            'status'               => 'active',
        ])
        ->assertCreated()
        ->assertJsonFragment(['status' => 'active']);

    expect(Subscription::where('provider_id', $provider->id)->exists())->toBeTrue();
});

test('super-admin can list all subscriptions across all providers', function () {
    $admin  = makeSuperAdmin();
    $planA  = SubscriptionPlan::factory()->create();
    $planB  = SubscriptionPlan::factory()->create();
    $provA  = Provider::factory()->create();
    $provB  = Provider::factory()->create();

    // Create two subscriptions from different providers
    Subscription::create([
        'provider_id'          => $provA->id,
        'subscription_plan_id' => $planA->id,
        'period_start'         => '2026-06-01',
        'period_end'           => '2026-07-01',
        'status'               => 'active',
    ]);
    Subscription::create([
        'provider_id'          => $provB->id,
        'subscription_plan_id' => $planB->id,
        'period_start'         => '2026-06-01',
        'period_end'           => '2026-07-01',
        'status'               => 'active',
    ]);

    $response = $this->actingAs($admin, 'sanctum')
        ->getJson('/api/admin/subscriptions')
        ->assertOk();

    // Super-admin sees both (tenant scope bypassed)
    expect($response->json('meta.total'))->toBe(2);
});

test('super-admin can update subscription status', function () {
    $admin        = makeSuperAdmin();
    $subscription = Subscription::factory()->create(['status' => 'active']);

    $this->actingAs($admin, 'sanctum')
        ->putJson("/api/admin/subscriptions/{$subscription->id}", ['status' => 'cancelled'])
        ->assertOk()
        ->assertJsonFragment(['status' => 'cancelled']);
});

test('subscription delete is not allowed (no destroy route)', function () {
    $admin        = makeSuperAdmin();
    $subscription = Subscription::factory()->create();

    $this->actingAs($admin, 'sanctum')
        ->deleteJson("/api/admin/subscriptions/{$subscription->id}")
        ->assertMethodNotAllowed();
});

test('non-super-admin is forbidden from listing subscriptions', function () {
    $provider     = Provider::factory()->create();
    $providerAdmin = makeProviderAdmin($provider);

    $this->actingAs($providerAdmin, 'sanctum')
        ->getJson('/api/admin/subscriptions')
        ->assertForbidden();
});

test('subscription period_end must be after period_start', function () {
    $admin    = makeSuperAdmin();
    $provider = Provider::factory()->create();
    $plan     = SubscriptionPlan::factory()->create();

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/admin/subscriptions', [
            'provider_id'          => $provider->id,
            'subscription_plan_id' => $plan->id,
            'period_start'         => '2026-07-01',
            'period_end'           => '2026-06-01', // before start
            'status'               => 'active',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['period_end']);
});

// ═══════════════════════════════════════════════ TENANT ISOLATION ══════

test('provider-admin of tenant A cannot view tenant B subscription via admin endpoints', function () {
    // This also verifies the role:super-admin middleware blocks provider-admin
    $providerB    = Provider::factory()->create();
    $providerAdmin = makeProviderAdmin($providerB);

    // provider-admin cannot reach admin routes at all
    $this->actingAs($providerAdmin, 'sanctum')
        ->getJson('/api/admin/subscriptions')
        ->assertForbidden();
});

test('super-admin BelongsToProvider scope is bypassed — sees subscriptions from all tenants', function () {
    $admin = makeSuperAdmin();
    $provA = Provider::factory()->create();
    $provB = Provider::factory()->create();
    $plan  = SubscriptionPlan::factory()->create();

    // Create one subscription per provider (bypass scope for creation)
    Subscription::create([
        'provider_id'          => $provA->id,
        'subscription_plan_id' => $plan->id,
        'period_start'         => '2026-06-01',
        'period_end'           => '2026-07-01',
        'status'               => 'active',
    ]);
    Subscription::create([
        'provider_id'          => $provB->id,
        'subscription_plan_id' => $plan->id,
        'period_start'         => '2026-06-01',
        'period_end'           => '2026-07-01',
        'status'               => 'active',
    ]);

    // Super-admin (null provider_id) bypasses scope and sees all
    $response = $this->actingAs($admin, 'sanctum')
        ->getJson('/api/admin/subscriptions')
        ->assertOk();

    expect($response->json('meta.total'))->toBe(2);
});
