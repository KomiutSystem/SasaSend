<?php

use App\Models\Invoice;
use App\Models\Provider;
use App\Models\SubscriptionPlan;
use App\Models\UsageMeter;
use App\Models\User;
use App\Services\Billing\UsageCalculator;
use App\Support\CurrentProvider;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

/**
 * Create a provider with a subscription plan and a user with the given role.
 * Binds CurrentProvider singleton for the test request.
 *
 * @return array{provider: Provider, user: User, plan: SubscriptionPlan}
 */
function makeBillingProviderWithUser(string $role, array $planAttributes = []): array
{
    $plan = SubscriptionPlan::factory()->create(array_merge([
        'monthly_price'      => 200000,  // 2000.00 KES (minor units)
        'currency'           => 'KES',
        'parcel_quota'       => 100,
        'overage_unit_price' => 500,     // 5.00 KES per extra parcel
    ], $planAttributes));

    $provider = Provider::factory()->create([
        'subscription_plan_id' => $plan->id,
        'currency'             => 'KES',
    ]);

    $user = User::factory()->create(['provider_id' => $provider->id]);
    $user->assignRole($role);

    app(CurrentProvider::class)->set($provider->id);

    return compact('provider', 'user', 'plan');
}

// ---------------------------------------------------------------------------
// UsageCalculator — unit-level math tests (no HTTP)
// ---------------------------------------------------------------------------

test('UsageCalculator counts zero when tables are empty', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $provider] = makeBillingProviderWithUser('provider-admin');

    $calc = app(UsageCalculator::class);

    expect($calc->countParcels($provider->id, '2026-06'))->toBe(0);
    expect($calc->countSms($provider->id, '2026-06'))->toBe(0);
});

test('UsageCalculator counts only rows in the correct period', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $provider] = makeBillingProviderWithUser('provider-admin');

    // Insert rows directly — no model coupling to other modules.
    // 3 parcels in 2026-06, 1 parcel in 2026-05 (different period).
    DB::table('parcels')->insert([
        ['provider_id' => $provider->id, 'tracking_code' => 'T001', 'sender_name' => 'A', 'sender_phone' => '+254700000001', 'recipient_name' => 'B', 'recipient_phone' => '+254700000002', 'origin_pickup_point_id' => null, 'delivery_type' => 'pickup', 'state' => 'created', 'declared_value' => 0, 'created_at' => '2026-06-10 10:00:00', 'updated_at' => '2026-06-10 10:00:00'],
        ['provider_id' => $provider->id, 'tracking_code' => 'T002', 'sender_name' => 'C', 'sender_phone' => '+254700000003', 'recipient_name' => 'D', 'recipient_phone' => '+254700000004', 'origin_pickup_point_id' => null, 'delivery_type' => 'pickup', 'state' => 'created', 'declared_value' => 0, 'created_at' => '2026-06-15 10:00:00', 'updated_at' => '2026-06-15 10:00:00'],
        ['provider_id' => $provider->id, 'tracking_code' => 'T003', 'sender_name' => 'E', 'sender_phone' => '+254700000005', 'recipient_name' => 'F', 'recipient_phone' => '+254700000006', 'origin_pickup_point_id' => null, 'delivery_type' => 'pickup', 'state' => 'created', 'declared_value' => 0, 'created_at' => '2026-06-20 10:00:00', 'updated_at' => '2026-06-20 10:00:00'],
        ['provider_id' => $provider->id, 'tracking_code' => 'T004', 'sender_name' => 'G', 'sender_phone' => '+254700000007', 'recipient_name' => 'H', 'recipient_phone' => '+254700000008', 'origin_pickup_point_id' => null, 'delivery_type' => 'pickup', 'state' => 'created', 'declared_value' => 0, 'created_at' => '2026-05-31 10:00:00', 'updated_at' => '2026-05-31 10:00:00'],
    ]);

    $calc = app(UsageCalculator::class);

    expect($calc->countParcels($provider->id, '2026-06'))->toBe(3);
    expect($calc->countParcels($provider->id, '2026-05'))->toBe(1);
    expect($calc->countParcels($provider->id, '2026-04'))->toBe(0);
});

test('UsageCalculator counts sms_messages in the correct period', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $provider] = makeBillingProviderWithUser('provider-admin');

    DB::table('sms_messages')->insert([
        ['provider_id' => $provider->id, 'to' => '+254700000001', 'body' => 'Hello', 'status' => 'sent', 'created_at' => '2026-06-05 10:00:00', 'updated_at' => '2026-06-05 10:00:00'],
        ['provider_id' => $provider->id, 'to' => '+254700000002', 'body' => 'World', 'status' => 'sent', 'created_at' => '2026-06-12 10:00:00', 'updated_at' => '2026-06-12 10:00:00'],
        ['provider_id' => $provider->id, 'to' => '+254700000003', 'body' => 'Test', 'status' => 'sent', 'created_at' => '2026-05-01 10:00:00', 'updated_at' => '2026-05-01 10:00:00'],
    ]);

    $calc = app(UsageCalculator::class);

    expect($calc->countSms($provider->id, '2026-06'))->toBe(2);
    expect($calc->countSms($provider->id, '2026-05'))->toBe(1);
});

test('UsageCalculator does not count another provider rows', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $providerA] = makeBillingProviderWithUser('provider-admin');

    // Provider B (different tenant)
    app(CurrentProvider::class)->set(null);
    $providerB = Provider::factory()->create();

    // 5 parcels for B in 2026-06
    $rows = [];
    for ($i = 1; $i <= 5; $i++) {
        $rows[] = ['provider_id' => $providerB->id, 'tracking_code' => "B00{$i}", 'sender_name' => 'X', 'sender_phone' => '+254700000001', 'recipient_name' => 'Y', 'recipient_phone' => '+254700000002', 'origin_pickup_point_id' => null, 'delivery_type' => 'pickup', 'state' => 'created', 'declared_value' => 0, 'created_at' => '2026-06-10 10:00:00', 'updated_at' => '2026-06-10 10:00:00'];
    }
    DB::table('parcels')->insert($rows);

    $calc = app(UsageCalculator::class);

    // Provider A should still see 0
    expect($calc->countParcels($providerA->id, '2026-06'))->toBe(0);
    // Provider B sees its own 5
    expect($calc->countParcels($providerB->id, '2026-06'))->toBe(5);
});

// ---------------------------------------------------------------------------
// Overage math
// ---------------------------------------------------------------------------

test('calculateOverage returns zero when parcels are within quota', function () {
    $calc = app(UsageCalculator::class);

    expect($calc->calculateOverage(50, 100, 500))->toBe(0);
    expect($calc->calculateOverage(100, 100, 500))->toBe(0);
});

test('calculateOverage charges for parcels beyond quota', function () {
    $calc = app(UsageCalculator::class);

    // 150 parcels, quota 100, price 500 minor units each
    // overage = (150-100) * 500 = 25000
    expect($calc->calculateOverage(150, 100, 500))->toBe(25000);
});

test('calculateOverage with zero overage_unit_price returns zero', function () {
    $calc = app(UsageCalculator::class);

    expect($calc->calculateOverage(200, 100, 0))->toBe(0);
});

// ---------------------------------------------------------------------------
// GenerateInvoices command
// ---------------------------------------------------------------------------

test('GenerateInvoices command creates UsageMeter and Invoice rows', function () {
    $this->seed(RoleSeeder::class);

    $plan = SubscriptionPlan::factory()->create([
        'monthly_price'      => 300000,
        'currency'           => 'KES',
        'parcel_quota'       => 50,
        'overage_unit_price' => 1000,
    ]);

    $provider = Provider::factory()->create([
        'subscription_plan_id' => $plan->id,
        'status'               => 'active',
    ]);

    // Insert 60 parcels in 2026-06 => 10 overage at 1000 each = 10000
    $rows = [];
    for ($i = 1; $i <= 60; $i++) {
        $rows[] = [
            'provider_id'           => $provider->id,
            'tracking_code'         => "INV{$i}",
            'sender_name'           => 'Sender',
            'sender_phone'          => '+254700000001',
            'recipient_name'        => 'Recipient',
            'recipient_phone'       => '+254700000002',
            'origin_pickup_point_id' => null,
            'delivery_type'         => 'pickup',
            'state'                 => 'created',
            'declared_value'        => 0,
            'created_at'            => '2026-06-10 10:00:00',
            'updated_at'            => '2026-06-10 10:00:00',
        ];
    }
    DB::table('parcels')->insert($rows);

    $this->artisan('billing:generate-invoices', ['--period' => '2026-06'])
        ->assertSuccessful();

    // UsageMeter snapshot
    $this->assertDatabaseHas('usage_meters', [
        'provider_id'   => $provider->id,
        'period'        => '2026-06',
        'parcels_count' => 60,
        'sms_count'     => 0,
    ]);

    // Invoice
    $invoice = Invoice::where('provider_id', $provider->id)
        ->where('period', '2026-06')
        ->first();

    expect($invoice)->not->toBeNull();
    expect($invoice->subscription_amount)->toBe(300000);
    expect($invoice->overage_amount)->toBe(10000);       // 10 * 1000
    expect($invoice->total)->toBe(310000);               // 300000 + 10000
    expect($invoice->currency)->toBe('KES');
    expect($invoice->status)->toBe('draft');
});

test('GenerateInvoices command is idempotent', function () {
    $this->seed(RoleSeeder::class);

    $plan = SubscriptionPlan::factory()->create([
        'monthly_price'      => 100000,
        'currency'           => 'KES',
        'parcel_quota'       => 200,
        'overage_unit_price' => 200,
    ]);

    $provider = Provider::factory()->create([
        'subscription_plan_id' => $plan->id,
        'status'               => 'active',
    ]);

    // Run twice — second run should not create duplicate rows.
    $this->artisan('billing:generate-invoices', ['--period' => '2026-06'])->assertSuccessful();
    $this->artisan('billing:generate-invoices', ['--period' => '2026-06'])->assertSuccessful();

    expect(UsageMeter::where('provider_id', $provider->id)->where('period', '2026-06')->count())->toBe(1);
    expect(Invoice::where('provider_id', $provider->id)->where('period', '2026-06')->count())->toBe(1);
});

test('GenerateInvoices skips providers with no plan', function () {
    $this->seed(RoleSeeder::class);

    // Provider without a subscription plan
    $provider = Provider::factory()->create([
        'subscription_plan_id' => null,
        'status'               => 'active',
    ]);

    $this->artisan('billing:generate-invoices', ['--period' => '2026-06'])
        ->assertSuccessful();

    expect(Invoice::where('provider_id', $provider->id)->count())->toBe(0);
});

// ---------------------------------------------------------------------------
// GET /billing/usage — endpoint tests
// ---------------------------------------------------------------------------

test('provider-admin can list their usage meters', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $provider, 'user' => $user] = makeBillingProviderWithUser('provider-admin');

    UsageMeter::factory()->count(3)->create(['provider_id' => $provider->id]);

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/billing/usage')
        ->assertOk()
        ->assertJsonCount(3, 'data');
});

test('agent cannot access billing usage endpoint', function () {
    $this->seed(RoleSeeder::class);

    ['user' => $user] = makeBillingProviderWithUser('agent');

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/billing/usage')
        ->assertForbidden();
});

test('rider cannot access billing usage endpoint', function () {
    $this->seed(RoleSeeder::class);

    ['user' => $user] = makeBillingProviderWithUser('rider');

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/billing/usage')
        ->assertForbidden();
});

test('unauthenticated request to billing usage returns 401', function () {
    $this->getJson('/api/billing/usage')
        ->assertUnauthorized();
});

// ---------------------------------------------------------------------------
// GET /billing/invoices — endpoint tests
// ---------------------------------------------------------------------------

test('provider-admin can list their invoices', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $provider, 'user' => $user] = makeBillingProviderWithUser('provider-admin');

    Invoice::factory()->count(4)->create(['provider_id' => $provider->id]);

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/billing/invoices')
        ->assertOk()
        ->assertJsonCount(4, 'data');
});

test('invoice response includes correct fields', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $provider, 'user' => $user] = makeBillingProviderWithUser('provider-admin');

    Invoice::factory()->create([
        'provider_id'         => $provider->id,
        'period'              => '2026-05',
        'subscription_amount' => 200000,
        'overage_amount'      => 5000,
        'total'               => 205000,
        'currency'            => 'KES',
        'status'              => 'draft',
    ]);

    $response = $this->actingAs($user, 'sanctum')
        ->getJson('/api/billing/invoices')
        ->assertOk();

    $invoice = $response->json('data.0');

    expect($invoice['period'])->toBe('2026-05');
    expect($invoice['subscription_amount'])->toBe(200000);
    expect($invoice['overage_amount'])->toBe(5000);
    expect($invoice['total'])->toBe(205000);
    expect($invoice['currency'])->toBe('KES');
    expect($invoice['status'])->toBe('draft');
});

test('agent cannot access billing invoices endpoint', function () {
    $this->seed(RoleSeeder::class);

    ['user' => $user] = makeBillingProviderWithUser('agent');

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/billing/invoices')
        ->assertForbidden();
});

test('unauthenticated request to billing invoices returns 401', function () {
    $this->getJson('/api/billing/invoices')
        ->assertUnauthorized();
});

// ---------------------------------------------------------------------------
// Tenant isolation — THE core guarantee
// ---------------------------------------------------------------------------

test('Provider A cannot see Provider B usage meters', function () {
    $this->seed(RoleSeeder::class);

    // Provider A
    $providerA = Provider::factory()->create();
    $userA = User::factory()->create(['provider_id' => $providerA->id]);
    $userA->assignRole('provider-admin');

    app(CurrentProvider::class)->set($providerA->id);
    UsageMeter::factory()->count(2)->create(['provider_id' => $providerA->id]);

    // Provider B
    $providerB = Provider::factory()->create();
    app(CurrentProvider::class)->set($providerB->id);
    UsageMeter::factory()->count(5)->create(['provider_id' => $providerB->id]);

    // Act as Provider A
    app(CurrentProvider::class)->set($providerA->id);

    $response = $this->actingAs($userA, 'sanctum')
        ->getJson('/api/billing/usage')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $returnedProviderIds = collect($response->json('data'))->pluck('provider_id')->unique()->all();
    expect($returnedProviderIds)->toBe([$providerA->id]);
});

test('Provider A cannot see Provider B invoices', function () {
    $this->seed(RoleSeeder::class);

    // Provider A
    $providerA = Provider::factory()->create();
    $userA = User::factory()->create(['provider_id' => $providerA->id]);
    $userA->assignRole('provider-admin');

    app(CurrentProvider::class)->set($providerA->id);
    Invoice::factory()->count(2)->create(['provider_id' => $providerA->id]);

    // Provider B
    $providerB = Provider::factory()->create();
    app(CurrentProvider::class)->set($providerB->id);
    Invoice::factory()->count(3)->create(['provider_id' => $providerB->id]);

    // Act as Provider A
    app(CurrentProvider::class)->set($providerA->id);

    $response = $this->actingAs($userA, 'sanctum')
        ->getJson('/api/billing/invoices')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $returnedProviderIds = collect($response->json('data'))->pluck('provider_id')->unique()->all();
    expect($returnedProviderIds)->toBe([$providerA->id]);
});

// ---------------------------------------------------------------------------
// Usage meter response shape
// ---------------------------------------------------------------------------

test('usage meter response includes correct fields', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $provider, 'user' => $user] = makeBillingProviderWithUser('provider-admin');

    UsageMeter::factory()->create([
        'provider_id'   => $provider->id,
        'period'        => '2026-04',
        'parcels_count' => 42,
        'sms_count'     => 100,
    ]);

    $response = $this->actingAs($user, 'sanctum')
        ->getJson('/api/billing/usage')
        ->assertOk();

    $meter = $response->json('data.0');

    expect($meter['period'])->toBe('2026-04');
    expect($meter['parcels_count'])->toBe(42);
    expect($meter['sms_count'])->toBe(100);
    expect($meter['provider_id'])->toBe($provider->id);
});
