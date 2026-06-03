<?php

use App\Enums\ParcelState;
use App\Models\DeliveryOtp;
use App\Models\Parcel;
use App\Models\Provider;
use App\Models\User;
use App\Services\Otp\OtpService;
use App\Services\Sms\SmsGateway;
use App\Services\Sms\SmsResult;
use App\Support\CurrentProvider;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Hash;

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

/**
 * Create a provider + a user with the given role bound into CurrentProvider.
 *
 * @return array{provider: Provider, user: User}
 */
function otpMakeProviderWithUser(string $role): array
{
    $provider = Provider::factory()->create();
    $user     = User::factory()->create(['provider_id' => $provider->id]);
    $user->assignRole($role);

    app(CurrentProvider::class)->set($provider->id);

    return compact('provider', 'user');
}

/**
 * Stub the SmsGateway so no HTTP calls are made and return success.
 */
function stubSmsSend(): void
{
    $mock = Mockery::mock(SmsGateway::class);
    $mock->shouldReceive('send')
        ->andReturn(SmsResult::success('MOCK-MSG-001'));

    app()->instance(SmsGateway::class, $mock);
}

// ---------------------------------------------------------------------------
// POST /api/parcels/{code}/otp — issue
// ---------------------------------------------------------------------------

test('agent can issue an OTP for a ready_for_pickup parcel', function () {
    $this->seed(RoleSeeder::class);
    stubSmsSend();

    ['provider' => $provider, 'user' => $user] = otpMakeProviderWithUser('agent');
    $parcel = Parcel::factory()
        ->inState(ParcelState::ReadyForPickup)
        ->create(['provider_id' => $provider->id]);

    $response = $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/otp");

    $response->assertCreated()
        ->assertJsonStructure(['data' => [
            'id', 'parcel_id', 'recipient_phone', 'expires_at',
            'confirmed_at', 'attempts', 'is_expired', 'is_confirmed',
        ]]);

    expect(DeliveryOtp::where('parcel_id', $parcel->id)->count())->toBe(1);
});

test('rider can issue an OTP for an out_for_delivery parcel', function () {
    $this->seed(RoleSeeder::class);
    stubSmsSend();

    ['provider' => $provider, 'user' => $user] = otpMakeProviderWithUser('rider');
    $parcel = Parcel::factory()
        ->inState(ParcelState::OutForDelivery)
        ->create(['provider_id' => $provider->id]);

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/otp")
        ->assertCreated();
});

test('provider-admin can issue an OTP', function () {
    $this->seed(RoleSeeder::class);
    stubSmsSend();

    ['provider' => $provider, 'user' => $user] = otpMakeProviderWithUser('provider-admin');
    $parcel = Parcel::factory()
        ->inState(ParcelState::ReadyForPickup)
        ->create(['provider_id' => $provider->id]);

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/otp")
        ->assertCreated();
});

test('issuing OTP on parcel in wrong state returns 422', function () {
    $this->seed(RoleSeeder::class);
    stubSmsSend();

    ['provider' => $provider, 'user' => $user] = otpMakeProviderWithUser('agent');

    // InTransit is NOT a confirmable state.
    $parcel = Parcel::factory()
        ->inState(ParcelState::InTransit)
        ->create(['provider_id' => $provider->id]);

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/otp")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['state' => "Cannot issue OTP: parcel must be in 'ready_for_pickup' or 'out_for_delivery' (current: in_transit)."]);
});

test('cannot issue OTP for another tenant\'s parcel', function () {
    $this->seed(RoleSeeder::class);
    stubSmsSend();

    // Provider A's user
    ['user' => $userA] = otpMakeProviderWithUser('agent');

    // Provider B's parcel
    $providerB = Provider::factory()->create();
    $parcel    = Parcel::factory()
        ->inState(ParcelState::ReadyForPickup)
        ->create(['provider_id' => $providerB->id]);

    // actingAs provider A's user, with provider A's tenant context
    $this->actingAs($userA, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/otp")
        ->assertNotFound(); // BelongsToProvider global scope hides the parcel → 404
});

test('unauthenticated request to otp returns 401', function () {
    $this->seed(RoleSeeder::class);

    $provider = Provider::factory()->create();
    $parcel   = Parcel::factory()
        ->inState(ParcelState::ReadyForPickup)
        ->create(['provider_id' => $provider->id]);

    $this->postJson("/api/parcels/{$parcel->tracking_code}/otp")
        ->assertUnauthorized();
});

// ---------------------------------------------------------------------------
// POST /api/parcels/{code}/confirm — happy path
// ---------------------------------------------------------------------------

test('agent can confirm delivery with the correct OTP code', function () {
    $this->seed(RoleSeeder::class);
    stubSmsSend();

    ['provider' => $provider, 'user' => $user] = otpMakeProviderWithUser('agent');
    $parcel = Parcel::factory()
        ->inState(ParcelState::ReadyForPickup)
        ->create(['provider_id' => $provider->id]);

    // Manually create an OTP with a known plain-text code.
    $plainCode = '123456';
    DeliveryOtp::create([
        'provider_id'     => $provider->id,
        'parcel_id'       => $parcel->id,
        'recipient_phone' => $parcel->recipient_phone,
        'code_hash'       => Hash::make($plainCode),
        'expires_at'      => now()->addMinutes(30),
        'confirmed_at'    => null,
        'attempts'        => 0,
    ]);

    $response = $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/confirm", ['code' => $plainCode]);

    $response->assertOk()
        ->assertJsonPath('message', 'Delivery confirmed.')
        ->assertJsonPath('data.state', 'delivered');

    expect($parcel->fresh()->state)->toBe(ParcelState::Delivered);
});

test('confirm transitions the parcel to Delivered state', function () {
    $this->seed(RoleSeeder::class);
    stubSmsSend();

    ['provider' => $provider, 'user' => $user] = otpMakeProviderWithUser('rider');
    $parcel = Parcel::factory()
        ->inState(ParcelState::OutForDelivery)
        ->create(['provider_id' => $provider->id]);

    $plainCode = '654321';
    DeliveryOtp::create([
        'provider_id'     => $provider->id,
        'parcel_id'       => $parcel->id,
        'recipient_phone' => $parcel->recipient_phone,
        'code_hash'       => Hash::make($plainCode),
        'expires_at'      => now()->addMinutes(30),
        'confirmed_at'    => null,
        'attempts'        => 0,
    ]);

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/confirm", ['code' => $plainCode])
        ->assertOk();

    expect($parcel->fresh()->state)->toBe(ParcelState::Delivered);

    // confirmed_at should be stamped on the OTP record.
    $otp = DeliveryOtp::where('parcel_id', $parcel->id)->latest('id')->first();
    expect($otp->confirmed_at)->not->toBeNull();
});

// ---------------------------------------------------------------------------
// POST /api/parcels/{code}/confirm — failure scenarios
// ---------------------------------------------------------------------------

test('wrong OTP code returns 422 and increments attempts', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $provider, 'user' => $user] = otpMakeProviderWithUser('agent');
    $parcel = Parcel::factory()
        ->inState(ParcelState::ReadyForPickup)
        ->create(['provider_id' => $provider->id]);

    DeliveryOtp::create([
        'provider_id'     => $provider->id,
        'parcel_id'       => $parcel->id,
        'recipient_phone' => $parcel->recipient_phone,
        'code_hash'       => Hash::make('999999'),
        'expires_at'      => now()->addMinutes(30),
        'confirmed_at'    => null,
        'attempts'        => 0,
    ]);

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/confirm", ['code' => '000000'])
        ->assertUnprocessable()
        ->assertJsonStructure(['errors' => ['otp']]);

    $otp = DeliveryOtp::where('parcel_id', $parcel->id)->latest('id')->first();
    expect($otp->attempts)->toBe(1);

    // Parcel should NOT have moved to Delivered.
    expect($parcel->fresh()->state)->toBe(ParcelState::ReadyForPickup);
});

test('expired OTP returns 422', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $provider, 'user' => $user] = otpMakeProviderWithUser('agent');
    $parcel = Parcel::factory()
        ->inState(ParcelState::ReadyForPickup)
        ->create(['provider_id' => $provider->id]);

    $plainCode = '112233';
    DeliveryOtp::create([
        'provider_id'     => $provider->id,
        'parcel_id'       => $parcel->id,
        'recipient_phone' => $parcel->recipient_phone,
        'code_hash'       => Hash::make($plainCode),
        'expires_at'      => now()->subMinutes(1), // already expired
        'confirmed_at'    => null,
        'attempts'        => 0,
    ]);

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/confirm", ['code' => $plainCode])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['otp' => 'The OTP has expired. Please request a new code.']);
});

test('exceeding attempt limit returns 422 and does not allow further tries', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $provider, 'user' => $user] = otpMakeProviderWithUser('agent');
    $parcel = Parcel::factory()
        ->inState(ParcelState::ReadyForPickup)
        ->create(['provider_id' => $provider->id]);

    $plainCode = '445566';
    DeliveryOtp::create([
        'provider_id'     => $provider->id,
        'parcel_id'       => $parcel->id,
        'recipient_phone' => $parcel->recipient_phone,
        'code_hash'       => Hash::make($plainCode),
        'expires_at'      => now()->addMinutes(30),
        'confirmed_at'    => null,
        'attempts'        => OtpService::MAX_ATTEMPTS, // already maxed out
    ]);

    // Submitting the CORRECT code should still fail because attempts are maxed.
    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/confirm", ['code' => $plainCode])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['otp' => 'Maximum verification attempts exceeded. Please request a new code.']);
});

test('confirm returns 422 when no OTP exists for the parcel', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $provider, 'user' => $user] = otpMakeProviderWithUser('agent');
    $parcel = Parcel::factory()
        ->inState(ParcelState::ReadyForPickup)
        ->create(['provider_id' => $provider->id]);

    // No OTP row created.
    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/confirm", ['code' => '000000'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['otp' => 'No active OTP found for this parcel. Please request a new code.']);
});

test('confirm returns 422 when code field is missing', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $provider, 'user' => $user] = otpMakeProviderWithUser('agent');
    $parcel = Parcel::factory()
        ->inState(ParcelState::ReadyForPickup)
        ->create(['provider_id' => $provider->id]);

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/parcels/{$parcel->tracking_code}/confirm", [])
        ->assertUnprocessable()
        ->assertJsonStructure(['errors' => ['code']]);
});

// ---------------------------------------------------------------------------
// Tenant isolation — Provider A cannot access Provider B's parcel OTPs
// ---------------------------------------------------------------------------

test('provider A agent cannot confirm delivery for provider B parcel', function () {
    $this->seed(RoleSeeder::class);

    // Provider A's user
    ['user' => $userA] = otpMakeProviderWithUser('agent');

    // Provider B's parcel + OTP
    $providerB = Provider::factory()->create();
    $parcelB   = Parcel::factory()
        ->inState(ParcelState::ReadyForPickup)
        ->create(['provider_id' => $providerB->id]);

    $plainCode = '777888';
    DeliveryOtp::create([
        'provider_id'     => $providerB->id,
        'parcel_id'       => $parcelB->id,
        'recipient_phone' => $parcelB->recipient_phone,
        'code_hash'       => Hash::make($plainCode),
        'expires_at'      => now()->addMinutes(30),
        'confirmed_at'    => null,
        'attempts'        => 0,
    ]);

    // Provider A's user hits provider B's parcel → 404 (BelongsToProvider global scope)
    $this->actingAs($userA, 'sanctum')
        ->postJson("/api/parcels/{$parcelB->tracking_code}/confirm", ['code' => $plainCode])
        ->assertNotFound();

    // Provider B's parcel must still be in ReadyForPickup (not delivered).
    expect($parcelB->fresh()->state)->toBe(ParcelState::ReadyForPickup);
});

test('provider B parcel rows are invisible to provider A queries', function () {
    $this->seed(RoleSeeder::class);

    ['provider' => $providerA, 'user' => $userA] = otpMakeProviderWithUser('agent');
    $providerB = Provider::factory()->create();

    // Create OTP rows for both providers.
    $parcelA = Parcel::factory()
        ->inState(ParcelState::ReadyForPickup)
        ->create(['provider_id' => $providerA->id]);

    $parcelB = Parcel::factory()
        ->inState(ParcelState::ReadyForPickup)
        ->create(['provider_id' => $providerB->id]);

    // Create OTPs with CurrentProvider unset so no global scope conflict.
    app(CurrentProvider::class)->set(null);

    DeliveryOtp::create([
        'provider_id'  => $providerA->id,
        'parcel_id'    => $parcelA->id,
        'recipient_phone' => $parcelA->recipient_phone,
        'code_hash'    => Hash::make('111111'),
        'expires_at'   => now()->addMinutes(30),
        'confirmed_at' => null,
        'attempts'     => 0,
    ]);

    DeliveryOtp::create([
        'provider_id'  => $providerB->id,
        'parcel_id'    => $parcelB->id,
        'recipient_phone' => $parcelB->recipient_phone,
        'code_hash'    => Hash::make('222222'),
        'expires_at'   => now()->addMinutes(30),
        'confirmed_at' => null,
        'attempts'     => 0,
    ]);

    // Set provider A's scope.
    app(CurrentProvider::class)->set($providerA->id);

    // The global scope must only return provider A's OTPs.
    $visibleOtps = DeliveryOtp::all();
    expect($visibleOtps)->toHaveCount(1);
    expect($visibleOtps->first()->provider_id)->toBe($providerA->id);
});

// ---------------------------------------------------------------------------
// OtpService unit-level tests (via service, no HTTP)
// ---------------------------------------------------------------------------

test('OtpService::issue generates a code and creates a DeliveryOtp row', function () {
    $this->seed(RoleSeeder::class);
    stubSmsSend();

    $provider = Provider::factory()->create();
    app(CurrentProvider::class)->set($provider->id);

    $parcel = Parcel::factory()
        ->inState(ParcelState::ReadyForPickup)
        ->create(['provider_id' => $provider->id]);

    $otpService = app(OtpService::class);
    $otp        = $otpService->issue($parcel);

    expect($otp)->toBeInstanceOf(DeliveryOtp::class);
    expect($otp->parcel_id)->toBe($parcel->id);
    expect($otp->provider_id)->toBe($provider->id);
    expect($otp->code_hash)->not->toBeNull();
    expect($otp->confirmed_at)->toBeNull();
    expect($otp->attempts)->toBe(0);
    expect($otp->expires_at->isFuture())->toBeTrue();
});

test('OtpService::verify returns the OTP on success', function () {
    $this->seed(RoleSeeder::class);

    $provider = Provider::factory()->create();
    app(CurrentProvider::class)->set($provider->id);

    $parcel    = Parcel::factory()
        ->inState(ParcelState::ReadyForPickup)
        ->create(['provider_id' => $provider->id]);

    $plainCode = '987654';

    app(CurrentProvider::class)->set(null); // bypass scope for direct insert
    DeliveryOtp::create([
        'provider_id'     => $provider->id,
        'parcel_id'       => $parcel->id,
        'recipient_phone' => $parcel->recipient_phone,
        'code_hash'       => Hash::make($plainCode),
        'expires_at'      => now()->addMinutes(30),
        'confirmed_at'    => null,
        'attempts'        => 0,
    ]);
    app(CurrentProvider::class)->set($provider->id);

    $otpService = app(OtpService::class);
    $result     = $otpService->verify($parcel, $plainCode);

    expect($result)->toBeInstanceOf(DeliveryOtp::class);
    expect($result->confirmed_at)->not->toBeNull();
});
