<?php

use App\Jobs\SendSmsJob;
use App\Models\Provider;
use App\Models\SmsMessage;
use App\Models\User;
use App\Support\CurrentProvider;
use App\Support\Sms\Sms;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

function makeSmsProviderAdmin(Provider $provider): User
{
    $user = User::factory()->create(['provider_id' => $provider->id]);
    $user->assignRole('provider-admin');
    return $user;
}

// ---------------------------------------------------------------------------
// SendSmsJob — records a message row and parses the Advanta response
// ---------------------------------------------------------------------------

test('SendSmsJob records an SmsMessage row on successful send', function () {
    Http::fake([
        '*/api/services/sendsms/*' => Http::response([
            'responses' => [
                ['response-code' => 200, 'messageid' => 'MSG-999', 'mobile' => '254712345678'],
            ],
        ], 200),
    ]);

    $provider = Provider::factory()->create([
        'sms_partner_id' => '111',
        'sms_apikey'     => 'testkey',
        'sms_shortcode'  => '12345',
        'sms_sender'     => 'ACME',
        'country'        => 'KE',
    ]);

    // Run the job synchronously (no real queue worker needed in tests).
    $job = new SendSmsJob($provider, '+254712345678', 'Hello from test');
    app()->call([$job, 'handle']);

    $this->assertDatabaseHas('sms_messages', [
        'provider_id'        => $provider->id,
        'to'                 => '+254712345678',
        'body'               => 'Hello from test',
        'gateway_message_id' => 'MSG-999',
        'status'             => 'sent',
    ]);
});

test('SendSmsJob records a failed SmsMessage row when gateway returns non-200', function () {
    Http::fake([
        '*/api/services/sendsms/*' => Http::response([
            'responses' => [
                ['response-code' => 1006, 'messageid' => null, 'description' => 'Insufficient balance'],
            ],
        ], 200),
    ]);

    $provider = Provider::factory()->create([
        'sms_partner_id' => '111',
        'sms_apikey'     => 'testkey',
        'sms_shortcode'  => '12345',
        'country'        => 'KE',
    ]);

    $job = new SendSmsJob($provider, '+254712345678', 'Fail body');
    app()->call([$job, 'handle']);

    $this->assertDatabaseHas('sms_messages', [
        'provider_id' => $provider->id,
        'to'          => '+254712345678',
        'status'      => 'failed',
    ]);
});

test('SendSmsJob posts the correct Advanta payload shape', function () {
    Http::fake([
        '*/api/services/sendsms/*' => Http::response([
            'responses' => [['response-code' => 200, 'messageid' => 'MSG-1']],
        ], 200),
    ]);

    $provider = Provider::factory()->create([
        'sms_partner_id' => 'P123',
        'sms_apikey'     => 'MYKEY',
        'sms_shortcode'  => '20555',
        'sms_sender'     => 'SASASEND',
        'country'        => 'KE',
    ]);

    $job = new SendSmsJob($provider, '+254700000001', 'Test message');
    app()->call([$job, 'handle']);

    Http::assertSent(function ($request) {
        return str_contains($request->url(), '/api/services/sendsms/')
            && $request['pass_type'] === 'plain'
            && $request['apikey'] === 'MYKEY'
            && $request['partnerID'] === 'P123'
            && $request['mobile'] === '254700000001'; // E.164 without '+'
    });
});

// ---------------------------------------------------------------------------
// Sms::queue helper — dispatches SendSmsJob onto the queue
// ---------------------------------------------------------------------------

test('Sms::queue dispatches SendSmsJob', function () {
    Queue::fake();

    $provider = Provider::factory()->create();

    Sms::queue($provider, '+254712345678', 'OTP: 4321');

    Queue::assertPushed(SendSmsJob::class, function (SendSmsJob $job) use ($provider) {
        return $job->provider->id === $provider->id
            && $job->to === '+254712345678'
            && $job->body === 'OTP: 4321';
    });
});

// ---------------------------------------------------------------------------
// GET /api/sms — provider-scoped log
// ---------------------------------------------------------------------------

test('provider-admin can list their SMS messages', function () {
    $provider = Provider::factory()->create();
    $admin    = makeSmsProviderAdmin($provider);

    // Create 3 messages for this provider.
    SmsMessage::factory()->count(3)->create(['provider_id' => $provider->id]);

    $this->actingAs($admin, 'sanctum')
        ->getJson('/api/sms')
        ->assertOk()
        ->assertJsonCount(3, 'data');
});

test('GET /api/sms returns correct resource shape', function () {
    $provider = Provider::factory()->create();
    $admin    = makeSmsProviderAdmin($provider);

    SmsMessage::factory()->sent()->create([
        'provider_id'        => $provider->id,
        'to'                 => '+254711000001',
        'body'               => 'Test body',
        'gateway_message_id' => 'MSG-111',
        'dlr_status'         => null,
    ]);

    $this->actingAs($admin, 'sanctum')
        ->getJson('/api/sms')
        ->assertOk()
        ->assertJsonPath('data.0.to', '+254711000001')
        ->assertJsonPath('data.0.body', 'Test body')
        ->assertJsonPath('data.0.gateway_message_id', 'MSG-111')
        ->assertJsonPath('data.0.status', 'sent')
        ->assertJsonStructure([
            'data' => [
                '*' => [
                    'id', 'provider_id', 'to', 'body',
                    'gateway_message_id', 'status', 'network_id',
                    'cost', 'dlr_status', 'sent_at', 'created_at', 'updated_at',
                ],
            ],
        ]);
});

test('GET /api/sms supports status filter', function () {
    $provider = Provider::factory()->create();
    $admin    = makeSmsProviderAdmin($provider);

    SmsMessage::factory()->sent()->create(['provider_id' => $provider->id]);
    SmsMessage::factory()->failed()->create(['provider_id' => $provider->id]);

    $this->actingAs($admin, 'sanctum')
        ->getJson('/api/sms?status=failed')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status', 'failed');
});

// ---------------------------------------------------------------------------
// Authorization
// ---------------------------------------------------------------------------

test('unauthenticated request to GET /api/sms is rejected', function () {
    $this->getJson('/api/sms')->assertUnauthorized();
});

test('a rider role user cannot access SMS log', function () {
    $provider   = Provider::factory()->create();
    $riderUser  = User::factory()->create(['provider_id' => $provider->id]);
    $riderUser->assignRole('rider');

    $this->actingAs($riderUser, 'sanctum')
        ->getJson('/api/sms')
        ->assertForbidden();
});

// ---------------------------------------------------------------------------
// Tenant isolation
// ---------------------------------------------------------------------------

test('provider A cannot see provider B SMS messages', function () {
    $providerA = Provider::factory()->create();
    $adminA    = makeSmsProviderAdmin($providerA);

    $providerB = Provider::factory()->create();

    // Create 2 messages directly for provider B (bypass scope).
    SmsMessage::factory()->count(2)->create(['provider_id' => $providerB->id]);

    // Admin A should see zero messages.
    $this->actingAs($adminA, 'sanctum')
        ->getJson('/api/sms')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

test('SendSmsJob clears tenant context after completion', function () {
    Http::fake([
        '*/api/services/sendsms/*' => Http::response([
            'responses' => [['response-code' => 200, 'messageid' => 'MSG-X']],
        ], 200),
    ]);

    $provider       = Provider::factory()->create(['country' => 'KE']);
    $currentProvider = app(CurrentProvider::class);

    // Before running the job, context should be null.
    expect($currentProvider->id())->toBeNull();

    $job = new SendSmsJob($provider, '+254700000002', 'Context test');
    app()->call([$job, 'handle']);

    // After the job, context must be cleared back to null.
    expect($currentProvider->id())->toBeNull();
});
