<?php

/**
 * Parcel Legs module — Feature tests.
 *
 * Because this test suite runs before the full integration migration (sqlite in-memory),
 * the parcels and pickup_points tables may not exist. We create minimal ad-hoc schemas
 * here (same pattern as FoundationSmokeTest for tenant_things).
 *
 * Tests cover:
 *   - Happy path: list, create, show, update, delete legs
 *   - Status state-machine: legal and illegal transitions
 *   - Tenant isolation: Provider A cannot see/modify Provider B's legs
 *   - Authorization: correct role enforcement
 */

use App\Enums\LegStatus;
use App\Enums\LegType;
use App\Models\ParcelLeg;
use App\Models\Provider;
use App\Models\User;
use App\Support\CurrentProvider;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ---------------------------------------------------------------------------
// Schema helpers — create stub tables that parcel_legs depends on.
// ---------------------------------------------------------------------------

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    // Stub parcels table (module 5 owns the real one; we create a minimal version here)
    if (! Schema::hasTable('parcels')) {
        Schema::create('parcels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->string('tracking_code')->unique();
            $table->string('state')->default('created');
            $table->timestamps();
        });
    }

    // Stub pickup_points table (module 3 owns the real one)
    if (! Schema::hasTable('pickup_points')) {
        Schema::create('pickup_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
        });
    }

    // parcel_legs table (our migration)
    if (! Schema::hasTable('parcel_legs')) {
        Schema::create('parcel_legs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->index('provider_id');
            $table->foreignId('parcel_id')->constrained()->cascadeOnDelete();
            $table->index('parcel_id');
            $table->unsignedSmallInteger('sequence')->default(1);
            $table->string('leg_type');
            $table->foreignId('from_pickup_point_id')->nullable()->constrained('pickup_points')->nullOnDelete();
            $table->foreignId('to_pickup_point_id')->nullable()->constrained('pickup_points')->nullOnDelete();
            $table->string('from_label');
            $table->string('to_label');
            $table->string('carrier_reference')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });
    }
});

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

/**
 * Create a provider + user with the given role, bind CurrentProvider,
 * and return [$provider, $user].
 */
function makeProviderUser(string $role): array
{
    $provider = Provider::factory()->create();
    $user     = User::factory()->create(['provider_id' => $provider->id]);
    $user->assignRole($role);

    app(CurrentProvider::class)->set($provider->id);

    return [$provider, $user];
}

/**
 * Insert a minimal parcel row directly (no Eloquent model from module 5).
 */
function createParcel(int $providerId, string $code = 'TRK-0001'): object
{
    \DB::table('parcels')->insert([
        'provider_id'     => $providerId,
        'tracking_code'   => $code,
        'sender_name'     => 'Sender '.$code,
        'sender_phone'    => '+254712000000',
        'recipient_name'  => 'Recipient '.$code,
        'recipient_phone' => '+254712000001',
        'state'           => 'created',
        'created_at'      => now(),
        'updated_at'      => now(),
    ]);

    return (object) \DB::table('parcels')->where('tracking_code', $code)->first();
}

// ---------------------------------------------------------------------------
// Index — GET /api/parcels/{code}/legs
// ---------------------------------------------------------------------------

test('provider-admin can list legs for their parcel', function () {
    [$provider, $user] = makeProviderUser('provider-admin');
    $parcel = createParcel($provider->id, 'TRK-LIST-001');

    \DB::table('parcel_legs')->insert([
        'provider_id' => $provider->id,
        'parcel_id'   => $parcel->id,
        'sequence'    => 1,
        'leg_type'    => 'rider',
        'from_label'  => 'Origin',
        'to_label'    => 'Hub',
        'status'      => 'pending',
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);

    $this->actingAs($user, 'sanctum')
        ->getJson("/api/parcels/TRK-LIST-001/legs")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.leg_type', 'rider');
});

test('unauthenticated request is rejected with 401', function () {
    $this->getJson('/api/parcels/TRK-FAKE/legs')
        ->assertUnauthorized();
});

// ---------------------------------------------------------------------------
// Store — POST /api/parcels/{code}/legs
// ---------------------------------------------------------------------------

test('provider-admin can create a leg', function () {
    [$provider, $user] = makeProviderUser('provider-admin');
    $parcel = createParcel($provider->id, 'TRK-STORE-001');

    $payload = [
        'sequence'   => 1,
        'leg_type'   => 'matatu',
        'from_label' => 'Nairobi CBD',
        'to_label'   => 'Thika',
    ];

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/TRK-STORE-001/legs", $payload)
        ->assertCreated()
        ->assertJsonPath('data.leg_type', 'matatu')
        ->assertJsonPath('data.from_label', 'Nairobi CBD')
        ->assertJsonPath('data.status', 'pending');

    expect(\DB::table('parcel_legs')->where('parcel_id', $parcel->id)->count())->toBe(1);
});

test('agent can create a leg', function () {
    [$provider, $user] = makeProviderUser('agent');
    $parcel = createParcel($provider->id, 'TRK-AGENT-001');

    $payload = [
        'sequence'   => 1,
        'leg_type'   => 'rider',
        'from_label' => 'Hub A',
        'to_label'   => 'Hub B',
    ];

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/TRK-AGENT-001/legs", $payload)
        ->assertCreated();
});

test('rider cannot create a leg', function () {
    [$provider, $user] = makeProviderUser('rider');
    createParcel($provider->id, 'TRK-RIDER-CREATE');

    $payload = [
        'sequence'   => 1,
        'leg_type'   => 'rider',
        'from_label' => 'A',
        'to_label'   => 'B',
    ];

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/TRK-RIDER-CREATE/legs", $payload)
        ->assertForbidden();
});

test('store validates required fields', function () {
    [$provider, $user] = makeProviderUser('provider-admin');
    createParcel($provider->id, 'TRK-VALID-001');

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/TRK-VALID-001/legs", [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['sequence', 'leg_type', 'from_label', 'to_label']);
});

test('store rejects invalid leg_type', function () {
    [$provider, $user] = makeProviderUser('provider-admin');
    createParcel($provider->id, 'TRK-VALID-002');

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/TRK-VALID-002/legs", [
            'sequence'   => 1,
            'leg_type'   => 'spaceship',
            'from_label' => 'A',
            'to_label'   => 'B',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['leg_type']);
});

// ---------------------------------------------------------------------------
// Show — GET /api/parcels/{code}/legs/{leg}
// ---------------------------------------------------------------------------

test('provider-admin can view a single leg', function () {
    [$provider, $user] = makeProviderUser('provider-admin');
    $parcel = createParcel($provider->id, 'TRK-SHOW-001');

    $legId = \DB::table('parcel_legs')->insertGetId([
        'provider_id' => $provider->id,
        'parcel_id'   => $parcel->id,
        'sequence'    => 1,
        'leg_type'    => 'bus',
        'from_label'  => 'Nairobi',
        'to_label'    => 'Mombasa',
        'status'      => 'pending',
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);

    $this->actingAs($user, 'sanctum')
        ->getJson("/api/parcels/TRK-SHOW-001/legs/{$legId}")
        ->assertOk()
        ->assertJsonPath('data.id', $legId)
        ->assertJsonPath('data.leg_type', 'bus');
});

// ---------------------------------------------------------------------------
// Update — PATCH /api/parcels/{code}/legs/{leg}
// ---------------------------------------------------------------------------

test('provider-admin can update leg carrier_reference', function () {
    [$provider, $user] = makeProviderUser('provider-admin');
    $parcel = createParcel($provider->id, 'TRK-UPD-001');

    $legId = \DB::table('parcel_legs')->insertGetId([
        'provider_id'       => $provider->id,
        'parcel_id'         => $parcel->id,
        'sequence'          => 1,
        'leg_type'          => 'rider',
        'from_label'        => 'A',
        'to_label'          => 'B',
        'carrier_reference' => null,
        'status'            => 'pending',
        'created_at'        => now(),
        'updated_at'        => now(),
    ]);

    $this->actingAs($user, 'sanctum')
        ->patchJson("/api/parcels/TRK-UPD-001/legs/{$legId}", [
            'carrier_reference' => 'BUS-12345',
        ])
        ->assertOk()
        ->assertJsonPath('data.carrier_reference', 'BUS-12345');
});

// ---------------------------------------------------------------------------
// Status transitions
// ---------------------------------------------------------------------------

test('legal status transition pending -> in_transit is accepted', function () {
    [$provider, $user] = makeProviderUser('provider-admin');
    $parcel = createParcel($provider->id, 'TRK-STATE-001');

    $legId = \DB::table('parcel_legs')->insertGetId([
        'provider_id' => $provider->id,
        'parcel_id'   => $parcel->id,
        'sequence'    => 1,
        'leg_type'    => 'rider',
        'from_label'  => 'A',
        'to_label'    => 'B',
        'status'      => 'pending',
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);

    $this->actingAs($user, 'sanctum')
        ->patchJson("/api/parcels/TRK-STATE-001/legs/{$legId}", ['status' => 'in_transit'])
        ->assertOk()
        ->assertJsonPath('data.status', 'in_transit');
});

test('legal status transition in_transit -> completed is accepted', function () {
    [$provider, $user] = makeProviderUser('provider-admin');
    $parcel = createParcel($provider->id, 'TRK-STATE-002');

    $legId = \DB::table('parcel_legs')->insertGetId([
        'provider_id' => $provider->id,
        'parcel_id'   => $parcel->id,
        'sequence'    => 1,
        'leg_type'    => 'matatu',
        'from_label'  => 'A',
        'to_label'    => 'B',
        'status'      => 'in_transit',
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);

    $this->actingAs($user, 'sanctum')
        ->patchJson("/api/parcels/TRK-STATE-002/legs/{$legId}", ['status' => 'completed'])
        ->assertOk()
        ->assertJsonPath('data.status', 'completed');
});

test('illegal status transition pending -> completed is rejected with 422', function () {
    [$provider, $user] = makeProviderUser('provider-admin');
    $parcel = createParcel($provider->id, 'TRK-STATE-003');

    $legId = \DB::table('parcel_legs')->insertGetId([
        'provider_id' => $provider->id,
        'parcel_id'   => $parcel->id,
        'sequence'    => 1,
        'leg_type'    => 'bus',
        'from_label'  => 'A',
        'to_label'    => 'B',
        'status'      => 'pending',
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);

    $this->actingAs($user, 'sanctum')
        ->patchJson("/api/parcels/TRK-STATE-003/legs/{$legId}", ['status' => 'completed'])
        ->assertUnprocessable();
});

test('illegal status transition completed -> in_transit is rejected with 422', function () {
    [$provider, $user] = makeProviderUser('provider-admin');
    $parcel = createParcel($provider->id, 'TRK-STATE-004');

    $legId = \DB::table('parcel_legs')->insertGetId([
        'provider_id' => $provider->id,
        'parcel_id'   => $parcel->id,
        'sequence'    => 1,
        'leg_type'    => 'rider',
        'from_label'  => 'A',
        'to_label'    => 'B',
        'status'      => 'completed',
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);

    $this->actingAs($user, 'sanctum')
        ->patchJson("/api/parcels/TRK-STATE-004/legs/{$legId}", ['status' => 'in_transit'])
        ->assertUnprocessable();
});

test('idempotent transition: same status is a no-op and returns 200', function () {
    [$provider, $user] = makeProviderUser('provider-admin');
    $parcel = createParcel($provider->id, 'TRK-IDEMPOTENT-001');

    $legId = \DB::table('parcel_legs')->insertGetId([
        'provider_id' => $provider->id,
        'parcel_id'   => $parcel->id,
        'sequence'    => 1,
        'leg_type'    => 'rider',
        'from_label'  => 'A',
        'to_label'    => 'B',
        'status'      => 'in_transit',
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);

    $this->actingAs($user, 'sanctum')
        ->patchJson("/api/parcels/TRK-IDEMPOTENT-001/legs/{$legId}", ['status' => 'in_transit'])
        ->assertOk()
        ->assertJsonPath('data.status', 'in_transit');
});

// ---------------------------------------------------------------------------
// Delete — DELETE /api/parcels/{code}/legs/{leg}
// ---------------------------------------------------------------------------

test('provider-admin can delete a leg', function () {
    [$provider, $user] = makeProviderUser('provider-admin');
    $parcel = createParcel($provider->id, 'TRK-DEL-001');

    $legId = \DB::table('parcel_legs')->insertGetId([
        'provider_id' => $provider->id,
        'parcel_id'   => $parcel->id,
        'sequence'    => 1,
        'leg_type'    => 'rider',
        'from_label'  => 'A',
        'to_label'    => 'B',
        'status'      => 'pending',
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);

    $this->actingAs($user, 'sanctum')
        ->deleteJson("/api/parcels/TRK-DEL-001/legs/{$legId}")
        ->assertNoContent();

    expect(\DB::table('parcel_legs')->where('id', $legId)->exists())->toBeFalse();
});

test('rider cannot delete a leg', function () {
    [$provider, $user] = makeProviderUser('rider');
    $parcel = createParcel($provider->id, 'TRK-DEL-RIDER-001');

    $legId = \DB::table('parcel_legs')->insertGetId([
        'provider_id' => $provider->id,
        'parcel_id'   => $parcel->id,
        'sequence'    => 1,
        'leg_type'    => 'rider',
        'from_label'  => 'A',
        'to_label'    => 'B',
        'status'      => 'pending',
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);

    $this->actingAs($user, 'sanctum')
        ->deleteJson("/api/parcels/TRK-DEL-RIDER-001/legs/{$legId}")
        ->assertForbidden();
});

// ---------------------------------------------------------------------------
// TENANT ISOLATION — the most important guarantee
// ---------------------------------------------------------------------------

test('provider A cannot list legs belonging to provider B', function () {
    // Set up provider A with a parcel + a leg
    [$providerA, $userA] = makeProviderUser('provider-admin');
    $parcelA = createParcel($providerA->id, 'TRK-ISO-A001');
    \DB::table('parcel_legs')->insert([
        'provider_id' => $providerA->id,
        'parcel_id'   => $parcelA->id,
        'sequence'    => 1,
        'leg_type'    => 'rider',
        'from_label'  => 'A-Origin',
        'to_label'    => 'A-Dest',
        'status'      => 'pending',
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);

    // Set up provider B with a separate parcel
    app(CurrentProvider::class)->set(null); // super-admin mode to create provider B

    $providerB = Provider::factory()->create();
    $userB     = User::factory()->create(['provider_id' => $providerB->id]);
    $userB->assignRole('provider-admin');

    app(CurrentProvider::class)->set($providerB->id);
    $parcelB = createParcel($providerB->id, 'TRK-ISO-B001');

    // Act as user A — try to access parcel B's legs
    // The Parcel query is scoped to provider A, so parcel B's tracking code is invisible → 404
    app(CurrentProvider::class)->set($providerA->id);

    $this->actingAs($userA, 'sanctum')
        ->getJson("/api/parcels/TRK-ISO-B001/legs")
        ->assertNotFound();
});

test('provider A cannot create a leg on provider B parcel', function () {
    [$providerA, $userA] = makeProviderUser('provider-admin');

    app(CurrentProvider::class)->set(null);
    $providerB = Provider::factory()->create();
    app(CurrentProvider::class)->set($providerB->id);
    $parcelB = createParcel($providerB->id, 'TRK-ISO-STORE-B001');

    // Switch back to provider A
    app(CurrentProvider::class)->set($providerA->id);

    $this->actingAs($userA, 'sanctum')
        ->postJson("/api/parcels/TRK-ISO-STORE-B001/legs", [
            'sequence'   => 1,
            'leg_type'   => 'rider',
            'from_label' => 'X',
            'to_label'   => 'Y',
        ])
        ->assertNotFound(); // parcel scoped to A; B's parcel is invisible
});

test('provider A cannot update a leg owned by provider B', function () {
    // Create provider B's parcel + leg (as super-admin/null scope to bypass)
    app(CurrentProvider::class)->set(null);
    $providerB = Provider::factory()->create();
    $parcelB   = createParcel($providerB->id, 'TRK-ISO-UPD-B001');
    $legBId    = \DB::table('parcel_legs')->insertGetId([
        'provider_id' => $providerB->id,
        'parcel_id'   => $parcelB->id,
        'sequence'    => 1,
        'leg_type'    => 'bus',
        'from_label'  => 'B-Origin',
        'to_label'    => 'B-Dest',
        'status'      => 'pending',
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);

    // Create provider A
    [$providerA, $userA] = makeProviderUser('provider-admin');

    // User A tries to update B's leg by id — the global scope will hide it → 404
    $this->actingAs($userA, 'sanctum')
        ->patchJson("/api/parcels/TRK-ISO-UPD-B001/legs/{$legBId}", [
            'carrier_reference' => 'HACKED',
        ])
        ->assertNotFound();
});

// ---------------------------------------------------------------------------
// LegStatus enum — pure PHP unit
// ---------------------------------------------------------------------------

test('LegStatus::pending allows transition to in_transit and cancelled only', function () {
    $pending = LegStatus::Pending;

    expect($pending->canTransitionTo(LegStatus::InTransit))->toBeTrue();
    expect($pending->canTransitionTo(LegStatus::Cancelled))->toBeTrue();
    expect($pending->canTransitionTo(LegStatus::Completed))->toBeFalse();
    expect($pending->canTransitionTo(LegStatus::Pending))->toBeFalse();
});

test('LegStatus::completed is a terminal state with no allowed transitions', function () {
    expect(LegStatus::Completed->allowedTransitions())->toBeEmpty();
});

test('LegStatus::cancelled is a terminal state with no allowed transitions', function () {
    expect(LegStatus::Cancelled->allowedTransitions())->toBeEmpty();
});
