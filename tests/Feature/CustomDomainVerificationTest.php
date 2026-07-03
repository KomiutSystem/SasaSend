<?php

use App\Models\Provider;
use App\Models\User;
use App\Services\Dns\DnsChecker;
use Database\Seeders\RoleSeeder;

/*
|--------------------------------------------------------------------------
| Custom-domain claim + verification flow
|--------------------------------------------------------------------------
|
| Covers the application-layer flow for a tenant claiming a custom domain and
| proving ownership via a DNS TXT record, plus the host-resolution gate that
| only serves a custom domain once it is verified.
|
| DNS is faked: a controllable DnsChecker is bound into the container in
| beforeEach. Because routes/modules/domain.php registers the real checker with
| bindIf(), binding the fake first wins (the route file's bindIf is a no-op).
|
*/

/**
 * An in-memory DnsChecker whose TXT records the test controls.
 */
if (! class_exists('FakeDnsChecker')) {
    class FakeDnsChecker implements DnsChecker
    {
        /** @var array<string, array<int, string>> host => TXT records */
        public array $records = [];

        public function txtRecords(string $host): array
        {
            return $this->records[$host] ?? [];
        }
    }
}

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    config()->set('tenancy.platform_domain', 'sasasend.app');

    // Bind the fake before the route module's bindIf() runs, so it wins.
    $this->fakeDns = new FakeDnsChecker();
    $this->app->instance(DnsChecker::class, $this->fakeDns);
});

/**
 * Create a provider + its provider-admin and authenticate as that admin.
 */
if (! function_exists('actAsProviderAdmin')) {
    function actAsProviderAdmin(array $providerAttributes = []): Provider
    {
        /** @var Tests\TestCase $test */
        $test = test();

        $provider = Provider::factory()->create($providerAttributes + ['subdomain' => 'acme']);

        $admin = User::factory()->create(['provider_id' => $provider->id]);
        $admin->assignRole('provider-admin');

        $test->actingAs($admin, 'sanctum');

        return $provider;
    }
}

// ---------------------------------------------------------------------------
// Claim
// ---------------------------------------------------------------------------

it('claims a custom domain and returns the TXT token and CNAME target', function () {
    $provider = actAsProviderAdmin();

    $response = $this->postJson('/api/tenant/domain', [
        'custom_domain' => 'track.acme.co.ke',
    ]);

    $response->assertCreated()
        ->assertJsonPath('custom_domain', 'track.acme.co.ke')
        ->assertJsonPath('verified', false)
        ->assertJsonPath('dns.cname.value', 'acme.sasasend.app')
        ->assertJsonPath('dns.txt.name', '_sasasend-verify.track.acme.co.ke');

    $token = $response->json('dns.txt.value');
    expect($token)->not->toBeEmpty();

    $provider->refresh();
    expect($provider->custom_domain)->toBe('track.acme.co.ke')
        ->and($provider->custom_domain_verification_token)->toBe($token)
        ->and($provider->custom_domain_verified_at)->toBeNull();
});

it('rejects a domain already used by another provider', function () {
    Provider::factory()->create([
        'subdomain'                 => 'other',
        'custom_domain'             => 'track.acme.co.ke',
        'custom_domain_verified_at' => now(),
    ]);

    actAsProviderAdmin();

    $this->postJson('/api/tenant/domain', [
        'custom_domain' => 'track.acme.co.ke',
    ])->assertUnprocessable()
      ->assertJsonValidationErrors('custom_domain');
});

it('rejects a platform subdomain as a custom domain', function () {
    actAsProviderAdmin();

    $this->postJson('/api/tenant/domain', [
        'custom_domain' => 'acme.sasasend.app',
    ])->assertUnprocessable()
      ->assertJsonValidationErrors('custom_domain');
});

it('rejects a host with a scheme or path', function () {
    actAsProviderAdmin();

    $this->postJson('/api/tenant/domain', [
        'custom_domain' => 'https://track.acme.co.ke/path',
    ])->assertUnprocessable()
      ->assertJsonValidationErrors('custom_domain');
});

// ---------------------------------------------------------------------------
// Verify
// ---------------------------------------------------------------------------

it('fails verification (422) when the TXT record is absent and stays unverified', function () {
    $provider = actAsProviderAdmin();

    $this->postJson('/api/tenant/domain', ['custom_domain' => 'track.acme.co.ke'])
        ->assertCreated();

    // Fake returns nothing for the verification host.
    $this->postJson('/api/tenant/domain/verify')
        ->assertUnprocessable()
        ->assertJsonPath('verified', false);

    $provider->refresh();
    expect($provider->custom_domain_verified_at)->toBeNull();
});

it('fails verification (422) when the TXT record holds the wrong token', function () {
    $provider = actAsProviderAdmin();

    $this->postJson('/api/tenant/domain', ['custom_domain' => 'track.acme.co.ke'])
        ->assertCreated();

    $this->fakeDns->records['_sasasend-verify.track.acme.co.ke'] = ['not-the-token'];

    $this->postJson('/api/tenant/domain/verify')->assertUnprocessable();

    $provider->refresh();
    expect($provider->custom_domain_verified_at)->toBeNull();
});

it('verifies the domain when the published TXT record matches the token', function () {
    $provider = actAsProviderAdmin();

    $token = $this->postJson('/api/tenant/domain', ['custom_domain' => 'track.acme.co.ke'])
        ->assertCreated()
        ->json('dns.txt.value');

    // Publish the correct record (alongside some unrelated TXT noise).
    $this->fakeDns->records['_sasasend-verify.track.acme.co.ke'] = [
        'v=spf1 -all',
        $token,
    ];

    $this->postJson('/api/tenant/domain/verify')
        ->assertOk()
        ->assertJsonPath('verified', true);

    $provider->refresh();
    expect($provider->custom_domain_verified_at)->not->toBeNull();
});

it('treats verify as idempotent once verified', function () {
    actAsProviderAdmin();

    $token = $this->postJson('/api/tenant/domain', ['custom_domain' => 'track.acme.co.ke'])
        ->json('dns.txt.value');

    $this->fakeDns->records['_sasasend-verify.track.acme.co.ke'] = [$token];

    $this->postJson('/api/tenant/domain/verify')->assertOk();

    // Even with the record now gone, an already-verified domain stays verified.
    $this->fakeDns->records = [];
    $this->postJson('/api/tenant/domain/verify')
        ->assertOk()
        ->assertJsonPath('verified', true);
});

// ---------------------------------------------------------------------------
// Show + destroy
// ---------------------------------------------------------------------------

it('shows the current domain, status and records to publish', function () {
    actAsProviderAdmin([
        'custom_domain'                    => 'track.acme.co.ke',
        'custom_domain_verification_token' => 'tok-show-123',
    ]);

    $this->getJson('/api/tenant/domain')
        ->assertOk()
        ->assertJsonPath('custom_domain', 'track.acme.co.ke')
        ->assertJsonPath('verified', false)
        ->assertJsonPath('dns.txt.value', 'tok-show-123')
        ->assertJsonPath('dns.cname.value', 'acme.sasasend.app');
});

it('removes the custom domain and its verification state', function () {
    $provider = actAsProviderAdmin([
        'custom_domain'                    => 'track.acme.co.ke',
        'custom_domain_verification_token' => 'tok-del',
        'custom_domain_verified_at'        => now(),
    ]);

    $this->deleteJson('/api/tenant/domain')->assertOk();

    $provider->refresh();
    expect($provider->custom_domain)->toBeNull()
        ->and($provider->custom_domain_verification_token)->toBeNull()
        ->and($provider->custom_domain_verified_at)->toBeNull();
});

// ---------------------------------------------------------------------------
// Host-resolution gate
// ---------------------------------------------------------------------------

it('does NOT resolve a tenant for an unverified custom domain (404)', function () {
    Provider::factory()->create([
        'subdomain'                 => 'acme',
        'custom_domain'             => 'track.acme.co.ke',
        'custom_domain_verified_at' => null,
    ]);

    $this->getJson('http://track.acme.co.ke/api/tenant/config')
        ->assertNotFound();
});

it('resolves a tenant for a verified custom domain (200)', function () {
    Provider::factory()->create([
        'subdomain'                 => 'acme',
        'custom_domain'             => 'track.acme.co.ke',
        'display_name'              => 'Acme Deliveries',
        'custom_domain_verified_at' => now(),
    ]);

    $this->getJson('http://track.acme.co.ke/api/tenant/config')
        ->assertOk()
        ->assertJsonPath('data.display_name', 'Acme Deliveries');
});

// ---------------------------------------------------------------------------
// Authorization
// ---------------------------------------------------------------------------

it('forbids a non-admin from claiming a domain', function () {
    $provider = Provider::factory()->create(['subdomain' => 'acme']);
    $agent = User::factory()->create(['provider_id' => $provider->id]);
    $agent->assignRole('agent');

    $this->actingAs($agent, 'sanctum')
        ->postJson('/api/tenant/domain', ['custom_domain' => 'track.acme.co.ke'])
        ->assertForbidden();
});

it('requires authentication', function () {
    $this->postJson('/api/tenant/domain', ['custom_domain' => 'track.acme.co.ke'])
        ->assertUnauthorized();
});
