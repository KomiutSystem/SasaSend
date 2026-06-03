<?php

use App\Enums\ParcelState;
use App\Models\Parcel;
use App\Models\Provider;
use App\Models\TrackingEvent;
use App\Support\CurrentProvider;
use Database\Seeders\RoleSeeder;

/*
|--------------------------------------------------------------------------
| Public tracking endpoint tests
|--------------------------------------------------------------------------
|
| GET /api/track/{code} — no auth, no tenant middleware.
| Covers:
|   1. Happy path: valid code returns status + timeline.
|   2. Unknown code returns 404.
|   3. No PII leak (phones never present; names are masked).
|   4. Cross-tenant: a parcel from Provider B is visible when looking up
|      by tracking code (the public endpoint is intentionally cross-tenant,
|      that is the point of the public tracker). What matters is that the
|      data is NOT further filtered by the caller's (absent) provider context.
|
*/

// ---------------------------------------------------------------------------
// Happy path
// ---------------------------------------------------------------------------

it('returns parcel status and tracking events for a valid code', function () {
    $provider = Provider::factory()->create();

    // Create the parcel directly, bypassing global scope (no CurrentProvider set).
    $parcel = Parcel::withoutGlobalScopes()->create([
        'provider_id'    => $provider->id,
        'tracking_code'  => 'SS-TESTCODE',
        'sender_name'    => 'Alice Sender',
        'sender_phone'   => '+254712345678',
        'recipient_name' => 'Bob Recipient',
        'recipient_phone' => '+254798765432',
        'delivery_type'  => 'pickup',
        'state'          => ParcelState::InTransit,
        'declared_value' => 5000,
    ]);

    // Add a tracking event.
    TrackingEvent::withoutGlobalScopes()->create([
        'provider_id' => $provider->id,
        'parcel_id'   => $parcel->id,
        'type'        => 'state_changed',
        'location'    => 'Nairobi Hub',
        'note'        => 'Parcel picked up from origin',
        'occurred_at' => now()->subMinutes(30),
    ]);

    $response = $this->getJson('/api/track/SS-TESTCODE');

    $response->assertOk()
        ->assertJsonPath('data.tracking_code', 'SS-TESTCODE')
        ->assertJsonPath('data.state', 'in_transit')
        ->assertJsonPath('data.state_label', 'In Transit')
        ->assertJsonPath('data.delivery_type', 'pickup');

    // Timeline should include the event.
    $response->assertJsonCount(1, 'data.events');
    $response->assertJsonPath('data.events.0.type', 'state_changed')
        ->assertJsonPath('data.events.0.location', 'Nairobi Hub');
});

// ---------------------------------------------------------------------------
// 404 for unknown code
// ---------------------------------------------------------------------------

it('returns 404 for an unknown tracking code', function () {
    $this->getJson('/api/track/SS-DOESNOTEX')
        ->assertNotFound();
});

// ---------------------------------------------------------------------------
// PII check — phones must never appear; names must be masked
// ---------------------------------------------------------------------------

it('does not expose phone numbers in the public tracking response', function () {
    $provider = Provider::factory()->create();

    Parcel::withoutGlobalScopes()->create([
        'provider_id'     => $provider->id,
        'tracking_code'   => 'SS-PRIVACY1',
        'sender_name'     => 'John Doe',
        'sender_phone'    => '+254712000001',
        'recipient_name'  => 'Jane Smith',
        'recipient_phone' => '+254798000002',
        'delivery_type'   => 'door',
        'state'           => ParcelState::Created,
        'declared_value'  => 0,
    ]);

    $response = $this->getJson('/api/track/SS-PRIVACY1')->assertOk();

    $body = $response->getContent();

    // Phones must not appear anywhere in the payload.
    expect($body)->not->toContain('+254712000001');
    expect($body)->not->toContain('+254798000002');
    expect($body)->not->toContain('712000001');
    expect($body)->not->toContain('798000002');

    // Names must be masked (first char preserved, rest asterisks).
    $response->assertJsonPath('data.sender_name', 'J*** D**');
    $response->assertJsonPath('data.recipient_name', 'J*** S****');
});

// ---------------------------------------------------------------------------
// Cross-tenant visibility — tracking codes are globally unique
// ---------------------------------------------------------------------------

it('can resolve a parcel from any provider without auth', function () {
    $providerA = Provider::factory()->create();
    $providerB = Provider::factory()->create();

    // Parcel belonging to provider A.
    Parcel::withoutGlobalScopes()->create([
        'provider_id'    => $providerA->id,
        'tracking_code'  => 'SS-CROSS111',
        'sender_name'    => 'Sender A',
        'sender_phone'   => '+254711111111',
        'recipient_name' => 'Recip A',
        'recipient_phone' => '+254722222222',
        'delivery_type'  => 'pickup',
        'state'          => ParcelState::ReceivedAtOrigin,
        'declared_value' => 0,
    ]);

    // Parcel belonging to provider B.
    Parcel::withoutGlobalScopes()->create([
        'provider_id'    => $providerB->id,
        'tracking_code'  => 'SS-CROSS222',
        'sender_name'    => 'Sender B',
        'sender_phone'   => '+254733333333',
        'recipient_name' => 'Recip B',
        'recipient_phone' => '+254744444444',
        'delivery_type'  => 'pickup',
        'state'          => ParcelState::Delivered,
        'declared_value' => 0,
    ]);

    // Both must resolve without auth.
    $this->getJson('/api/track/SS-CROSS111')
        ->assertOk()
        ->assertJsonPath('data.state', 'received_at_origin');

    $this->getJson('/api/track/SS-CROSS222')
        ->assertOk()
        ->assertJsonPath('data.state', 'delivered');
});

// ---------------------------------------------------------------------------
// No authentication required — unauthenticated caller can track
// ---------------------------------------------------------------------------

it('does not require authentication to track a parcel', function () {
    $provider = Provider::factory()->create();

    Parcel::withoutGlobalScopes()->create([
        'provider_id'    => $provider->id,
        'tracking_code'  => 'SS-NOAUTH01',
        'sender_name'    => 'Sender',
        'sender_phone'   => '+254711000000',
        'recipient_name' => 'Recipient',
        'recipient_phone' => '+254722000000',
        'delivery_type'  => 'pickup',
        'state'          => ParcelState::Created,
        'declared_value' => 0,
    ]);

    // No actingAs() — purely unauthenticated request.
    $this->getJson('/api/track/SS-NOAUTH01')
        ->assertOk()
        ->assertJsonPath('data.tracking_code', 'SS-NOAUTH01');
});

// ---------------------------------------------------------------------------
// Event actor PII: actor_type / actor_id must not appear in public response
// ---------------------------------------------------------------------------

it('does not expose actor identity in public tracking events', function () {
    $provider = Provider::factory()->create();

    $parcel = Parcel::withoutGlobalScopes()->create([
        'provider_id'    => $provider->id,
        'tracking_code'  => 'SS-ACTOR01',
        'sender_name'    => 'Sender',
        'sender_phone'   => '+254711001001',
        'recipient_name' => 'Recip',
        'recipient_phone' => '+254722001001',
        'delivery_type'  => 'pickup',
        'state'          => ParcelState::InTransit,
        'declared_value' => 0,
    ]);

    TrackingEvent::withoutGlobalScopes()->create([
        'provider_id' => $provider->id,
        'parcel_id'   => $parcel->id,
        'type'        => 'state_changed',
        'actor_type'  => 'App\\Models\\User',
        'actor_id'    => 99,
        'location'    => 'Mombasa',
        'note'        => null,
        'occurred_at' => now(),
    ]);

    $response = $this->getJson('/api/track/SS-ACTOR01')->assertOk();

    $event = $response->json('data.events.0');

    // actor_type and actor_id must not be present in the public shape.
    expect($event)->not->toHaveKey('actor_type');
    expect($event)->not->toHaveKey('actor_id');
});
