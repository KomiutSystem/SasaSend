<?php

use App\Enums\ParcelState;
use App\Models\Parcel;
use App\Models\Provider;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

/*
|--------------------------------------------------------------------------
| Rate limiting (route-level named limiters)
|--------------------------------------------------------------------------
|
| Limiters are defined in AppServiceProvider::boot() and applied at the
| route level:
|   - login            → 6/min keyed by (email|ip)
|   - public-tracking  → 30/min keyed by ip
|   - rider-ping       → 60/min keyed by (token ?? ip)
|
| Each test clears the limiter buckets it touches so the in-memory cache
| store does not leak hits across tests.
|
*/

beforeEach(function () {
    // Throttle hit counters live in the cache store (array driver in tests).
    // The ThrottleRequests middleware hashes its own cache keys, so flushing
    // the store is the deterministic way to guarantee a clean budget — this
    // prevents logins from other suites (within the same process) from
    // pre-consuming this test's allowance.
    Cache::flush();
});

// ---------------------------------------------------------------------------
// login: 6 attempts/minute, then 429
// ---------------------------------------------------------------------------

test('login is throttled after 6 bad attempts in a minute', function () {
    $this->seed(RoleSeeder::class);

    $credentials = [
        'email'    => 'nobody@example.com', // non-existent user
        'password' => 'wrong-password',
    ];

    // The first 6 attempts pass through to the controller (401 invalid creds).
    for ($i = 0; $i < 6; $i++) {
        $this->postJson('/api/auth/login', $credentials)
            ->assertStatus(401);
    }

    // The 7th attempt is rejected by the throttle middleware before it reaches
    // the controller.
    $this->postJson('/api/auth/login', $credentials)
        ->assertStatus(429);
});

test('login throttle is keyed per email so a different account is unaffected', function () {
    $this->seed(RoleSeeder::class);

    $user = User::factory()->create([
        'password' => Hash::make('correct-password'),
    ]);

    // Exhaust the budget for one (email|ip) bucket.
    for ($i = 0; $i < 7; $i++) {
        $this->postJson('/api/auth/login', [
            'email'    => 'attacker-target@example.com',
            'password' => 'wrong-password',
        ]);
    }

    // A genuine login for a *different* email from the same IP still works.
    $this->postJson('/api/auth/login', [
        'email'    => $user->email,
        'password' => 'correct-password',
    ])->assertOk();
});

// ---------------------------------------------------------------------------
// public-tracking: 30 requests/minute, then 429
// ---------------------------------------------------------------------------

test('public tracking is throttled after 30 requests in a minute', function () {
    $provider = Provider::factory()->create();

    Parcel::withoutGlobalScopes()->create([
        'provider_id'     => $provider->id,
        'tracking_code'   => 'SS-RATELIM1',
        'sender_name'     => 'Sender',
        'sender_phone'    => '+254711000000',
        'recipient_name'  => 'Recipient',
        'recipient_phone' => '+254722000000',
        'delivery_type'   => 'pickup',
        'state'           => ParcelState::InTransit,
        'declared_value'  => 0,
    ]);

    // First 30 requests are allowed.
    for ($i = 0; $i < 30; $i++) {
        $this->getJson('/api/track/SS-RATELIM1')
            ->assertOk();
    }

    // The 31st request from the same IP trips the limiter.
    $this->getJson('/api/track/SS-RATELIM1')
        ->assertStatus(429);
});

test('the public location endpoint shares the public-tracking limiter', function () {
    // Hitting the limit on /track/{code} should also block /track/{code}/location
    // for the same IP, since both use the IP-keyed public-tracking limiter.
    $provider = Provider::factory()->create();

    Parcel::withoutGlobalScopes()->create([
        'provider_id'     => $provider->id,
        'tracking_code'   => 'SS-RATELIM2',
        'sender_name'     => 'Sender',
        'sender_phone'    => '+254711000000',
        'recipient_name'  => 'Recipient',
        'recipient_phone' => '+254722000000',
        'delivery_type'   => 'pickup',
        'state'           => ParcelState::InTransit,
        'declared_value'  => 0,
    ]);

    // Exhaust the 30/min budget via the show endpoint.
    for ($i = 0; $i < 30; $i++) {
        $this->getJson('/api/track/SS-RATELIM2')->assertOk();
    }

    // The location endpoint (same limiter, same IP) is now throttled too.
    $this->getJson('/api/track/SS-RATELIM2/location')
        ->assertStatus(429);
});
