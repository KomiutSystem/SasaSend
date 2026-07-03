<?php

use App\Models\Provider;

/*
|--------------------------------------------------------------------------
| Public tenant config endpoint tests
|--------------------------------------------------------------------------
|
| GET /api/tenant/config — no auth. The provider is resolved purely from the
| request Host header by the ResolveTenantFromHost ('tenant.host') middleware.
| Covers:
|   1. Subdomain resolution: "acme.sasasend.app" -> provider with subdomain.
|   2. Unknown subdomain -> 404.
|   3. Custom domain resolution: "track.acme.co.ke" -> the same provider.
|
*/

// Keep the platform domain deterministic regardless of the environment.
beforeEach(function () {
    config()->set('tenancy.platform_domain', 'sasasend.app');
});

// ---------------------------------------------------------------------------
// Subdomain resolution
// ---------------------------------------------------------------------------

it('resolves a tenant by subdomain Host and returns its branding', function () {
    Provider::factory()->create([
        'name'          => 'Acme Legal Name',
        'subdomain'     => 'acme',
        'display_name'  => 'Acme Deliveries',
        'logo_url'      => 'https://cdn.example.com/acme.png',
        'brand_color'   => '#FF6600',
        'theme'         => ['mode' => 'dark'],
        'support_phone' => '+254700000000',
        'currency'      => 'KES',
    ]);

    // The Host must come from the request URL itself: Laravel's test client
    // resolves a relative URI against app.url and Symfony's Request::create()
    // then derives the host from that URL, clobbering any Host header. A fully
    // qualified URL is the reliable way to exercise host-based resolution.
    $response = $this->getJson('http://acme.sasasend.app/api/tenant/config');

    $response->assertOk()
        ->assertJsonPath('data.display_name', 'Acme Deliveries')
        ->assertJsonPath('data.brand_color', '#FF6600')
        ->assertJsonPath('data.currency', 'KES')
        ->assertJsonPath('data.subdomain', 'acme')
        ->assertJsonPath('data.theme.mode', 'dark')
        ->assertJsonPath('data.support_phone', '+254700000000');
});

// ---------------------------------------------------------------------------
// display_name falls back to name when null
// ---------------------------------------------------------------------------

it('falls back to the provider name when display_name is null', function () {
    Provider::factory()->create([
        'name'         => 'Bolt Couriers',
        'subdomain'    => 'bolt',
        'display_name' => null,
    ]);

    $this->getJson('http://bolt.sasasend.app/api/tenant/config')
        ->assertOk()
        ->assertJsonPath('data.display_name', 'Bolt Couriers');
});

// ---------------------------------------------------------------------------
// Unknown subdomain -> 404
// ---------------------------------------------------------------------------

it('returns 404 for an unknown subdomain Host', function () {
    $this->getJson('http://nobody.sasasend.app/api/tenant/config')
        ->assertNotFound();
});

// ---------------------------------------------------------------------------
// Custom domain resolution
// ---------------------------------------------------------------------------

it('resolves the same tenant by its custom domain Host', function () {
    Provider::factory()->create([
        'name'          => 'Acme Legal Name',
        'subdomain'     => 'acme',
        'custom_domain' => 'track.acme.co.ke',
        // A custom domain only resolves once ownership is verified.
        'custom_domain_verified_at' => now(),
        'display_name'  => 'Acme Deliveries',
    ]);

    $this->getJson('http://track.acme.co.ke/api/tenant/config')
        ->assertOk()
        ->assertJsonPath('data.display_name', 'Acme Deliveries')
        ->assertJsonPath('data.subdomain', 'acme');
});

// ---------------------------------------------------------------------------
// Brand-safe shape — no sensitive fields leak
// ---------------------------------------------------------------------------

it('does not expose sensitive provider fields', function () {
    Provider::factory()->create([
        'subdomain' => 'acme',
    ]);

    $data = $this->getJson('http://acme.sasasend.app/api/tenant/config')
        ->assertOk()
        ->json('data');

    expect($data)->not->toHaveKey('id')
        ->and($data)->not->toHaveKey('status')
        ->and($data)->not->toHaveKey('sms_apikey')
        ->and($data)->not->toHaveKey('sms_partner_id')
        ->and($data)->not->toHaveKey('sms_shortcode')
        ->and($data)->not->toHaveKey('subscription_plan_id');
});
