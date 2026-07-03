<?php

use App\Models\Parcel;
use App\Models\Provider;
use App\Models\User;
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
// Test A — regression: deleting a provider CASCADES to its users.
//
// Previously the users.provider_id FK used nullOnDelete(), so deleting a
// provider left its provider-admins alive with provider_id = NULL. Combined
// with the role-less null-bypass in the tenant scope, that turned a former
// tenant user into an unscoped, cross-tenant account. The FK now cascades, so
// the users are removed with their provider.
// ---------------------------------------------------------------------------

test('deleting a provider cascades to its users instead of orphaning them', function () {
    $providerA = Provider::factory()->create();
    $providerB = Provider::factory()->create();

    $adminA = makeProviderAdmin($providerA);
    $adminB = makeProviderAdmin($providerB);

    // Tenant-owned data for each provider.
    $parcelA = Parcel::factory()->create(['provider_id' => $providerA->id]);
    $parcelB = Parcel::factory()->create(['provider_id' => $providerB->id]);

    // Delete provider A (same path the super-admin endpoint uses: $provider->delete()).
    $providerA->delete();

    // Provider A's user is GONE (cascade) — not orphaned with a null provider_id.
    expect(User::find($adminA->id))->toBeNull();
    $this->assertDatabaseMissing('users', ['id' => $adminA->id]);

    // No surviving user references the deleted provider.
    expect(User::where('provider_id', $providerA->id)->exists())->toBeFalse();

    // Provider B and its user/data are untouched.
    expect(User::find($adminB->id))->not->toBeNull();
    expect(Provider::find($providerB->id))->not->toBeNull();
    expect(Parcel::withoutGlobalScopes()->find($parcelB->id))->not->toBeNull();

    // Provider A's tenant data is removed too (parcels also cascadeOnDelete).
    expect(Parcel::withoutGlobalScopes()->find($parcelA->id))->toBeNull();
});

// ---------------------------------------------------------------------------
// Test B — defense in depth: an orphaned user (null provider_id WITHOUT the
// super-admin role) must NOT bypass tenant scoping. The ResolveProvider
// middleware aborts with 403 rather than leaving CurrentProvider unset (which
// would leak cross-tenant data).
// ---------------------------------------------------------------------------

test('a user with null provider_id but no super-admin role is forbidden from tenant endpoints', function () {
    // Seed cross-tenant data that an unscoped query would leak.
    $providerA = Provider::factory()->create();
    $providerB = Provider::factory()->create();
    Parcel::factory()->create(['provider_id' => $providerA->id]);
    Parcel::factory()->create(['provider_id' => $providerB->id]);

    // Orphaned account: null provider_id, holds provider-admin (NOT super-admin).
    $orphan = User::factory()->create(['provider_id' => null]);
    $orphan->assignRole('provider-admin');

    $this->actingAs($orphan, 'sanctum')
        ->getJson('/api/parcels')
        ->assertForbidden()
        ->assertJson(['message' => 'Account is not associated with a provider.']);
});

// ---------------------------------------------------------------------------
// Test C — the legitimate super-admin (null provider_id + role) still passes
// through the tenant middleware with no provider bound, so the bypass is
// genuinely role-gated and not broken by Fix 2.
// ---------------------------------------------------------------------------

test('a super-admin with null provider_id still passes the tenant middleware', function () {
    $superAdmin = User::factory()->create(['provider_id' => null]);
    $superAdmin->assignRole('super-admin');

    $this->actingAs($superAdmin, 'sanctum')
        ->getJson('/api/parcels')
        ->assertOk();
});
