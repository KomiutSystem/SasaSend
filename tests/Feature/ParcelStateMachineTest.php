<?php

use App\Enums\ParcelState;
use App\Models\Parcel;
use App\Models\Provider;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Validation\ValidationException;

// Helper: create a provider-admin user attached to a provider.
if (! function_exists('makeProviderAdmin')) {
    function makeProviderAdmin(Provider $provider): User
    {
        $user = User::factory()->create(['provider_id' => $provider->id]);
        $user->assignRole('provider-admin');
        return $user;
    }
}

if (! function_exists('makeAgent')) {
    function makeAgent(Provider $provider): User
    {
        $user = User::factory()->create(['provider_id' => $provider->id]);
        $user->assignRole('agent');
        return $user;
    }
}

// ---------------------------------------------------------------------------
// State transitions — unit-level (no HTTP, direct model methods)
// ---------------------------------------------------------------------------

it('starts in Created state', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $parcel = Parcel::factory()->create(['provider_id' => $provider->id]);

    expect($parcel->state)->toBe(ParcelState::Created);
});

it('generates a tracking code on create', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $parcel = Parcel::factory()->create(['provider_id' => $provider->id, 'tracking_code' => null]);

    expect($parcel->tracking_code)->toMatch('/^SS-[A-Z0-9]{8}$/');
});

it('transitions through the happy path', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $parcel = Parcel::factory()->create(['provider_id' => $provider->id]);

    // created → received_at_origin
    $parcel->transitionTo(ParcelState::ReceivedAtOrigin);
    expect($parcel->fresh()->state)->toBe(ParcelState::ReceivedAtOrigin);

    // received_at_origin → in_transit
    $parcel->transitionTo(ParcelState::InTransit);
    expect($parcel->fresh()->state)->toBe(ParcelState::InTransit);

    // in_transit → arrived_at_destination
    $parcel->transitionTo(ParcelState::ArrivedAtDestination);
    expect($parcel->fresh()->state)->toBe(ParcelState::ArrivedAtDestination);

    // arrived_at_destination → ready_for_pickup
    $parcel->transitionTo(ParcelState::ReadyForPickup);
    expect($parcel->fresh()->state)->toBe(ParcelState::ReadyForPickup);
});

it('allows created -> ready_for_pickup directly (collapsed operational flow)', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $parcel = Parcel::factory()->create(['provider_id' => $provider->id]);

    // The collapsed flow skips the intermediate milestones entirely.
    $result = $parcel->transitionTo(ParcelState::ReadyForPickup);
    expect($result)->toBeTrue();
    expect($parcel->fresh()->state)->toBe(ParcelState::ReadyForPickup);
});

it('transitions to out_for_delivery path', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $parcel = Parcel::factory()->inState(ParcelState::ArrivedAtDestination)->create(['provider_id' => $provider->id]);

    $parcel->transitionTo(ParcelState::OutForDelivery);
    expect($parcel->fresh()->state)->toBe(ParcelState::OutForDelivery);
});

it('writes a tracking event on each transition', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $parcel = Parcel::factory()->create(['provider_id' => $provider->id]);

    $parcel->transitionTo(ParcelState::ReceivedAtOrigin);
    $parcel->transitionTo(ParcelState::InTransit);

    // 1 event for parcel_created (from factory create in the model boot is not automatic here;
    // transitions write their own events), plus 2 state_changed events.
    $events = $parcel->trackingEvents()->where('type', 'state_changed')->get();
    expect($events)->toHaveCount(2);
});

it('rejects illegal transitions with a 422 ValidationException', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $parcel = Parcel::factory()->create(['provider_id' => $provider->id]);

    // created → in_transit is not allowed.
    expect(fn () => $parcel->transitionTo(ParcelState::InTransit))
        ->toThrow(ValidationException::class);
});

it('prevents direct transition to Delivered via transitionTo', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $parcel = Parcel::factory()->inState(ParcelState::ReadyForPickup)->create(['provider_id' => $provider->id]);

    expect(fn () => $parcel->transitionTo(ParcelState::Delivered))
        ->toThrow(ValidationException::class);
});

it('allows confirmDelivery from ready_for_pickup', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $parcel = Parcel::factory()->inState(ParcelState::ReadyForPickup)->create(['provider_id' => $provider->id]);

    $result = $parcel->confirmDelivery();
    expect($result)->toBeTrue();
    expect($parcel->fresh()->state)->toBe(ParcelState::Delivered);
});

it('allows confirmDelivery from out_for_delivery', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $parcel = Parcel::factory()->inState(ParcelState::OutForDelivery)->create(['provider_id' => $provider->id]);

    $result = $parcel->confirmDelivery();
    expect($result)->toBeTrue();
    expect($parcel->fresh()->state)->toBe(ParcelState::Delivered);
});

it('confirmDelivery is idempotent when already delivered', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $parcel = Parcel::factory()->inState(ParcelState::Delivered)->create(['provider_id' => $provider->id]);

    $result = $parcel->confirmDelivery();
    expect($result)->toBeFalse();
    expect($parcel->fresh()->state)->toBe(ParcelState::Delivered);
});

it('confirmDelivery throws from invalid states', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $parcel = Parcel::factory()->inState(ParcelState::InTransit)->create(['provider_id' => $provider->id]);

    expect(fn () => $parcel->confirmDelivery())
        ->toThrow(ValidationException::class);
});

it('transitionTo is idempotent when already in target state', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $parcel = Parcel::factory()->inState(ParcelState::ReceivedAtOrigin)->create(['provider_id' => $provider->id]);

    $result = $parcel->transitionTo(ParcelState::ReceivedAtOrigin);
    expect($result)->toBeFalse();
    // No additional state_changed event should be written.
    expect($parcel->trackingEvents()->where('type', 'state_changed')->count())->toBe(0);
});

it('terminal states cannot be transitioned', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();

    foreach ([ParcelState::Delivered, ParcelState::Returned, ParcelState::Lost, ParcelState::Cancelled] as $terminal) {
        $parcel = Parcel::factory()->inState($terminal)->create(['provider_id' => $provider->id]);

        expect(fn () => $parcel->transitionTo(ParcelState::InTransit))
            ->toThrow(ValidationException::class);
    }
});

it('allows exception transitions: returned and lost', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();

    $parcel = Parcel::factory()->inState(ParcelState::InTransit)->create(['provider_id' => $provider->id]);
    $parcel->transitionTo(ParcelState::Returned);
    expect($parcel->fresh()->state)->toBe(ParcelState::Returned);

    $parcel2 = Parcel::factory()->inState(ParcelState::InTransit)->create(['provider_id' => $provider->id]);
    $parcel2->transitionTo(ParcelState::Lost);
    expect($parcel2->fresh()->state)->toBe(ParcelState::Lost);
});

it('confirmDelivery writes a state_changed tracking event', function () {
    $this->seed(RoleSeeder::class);
    $provider = Provider::factory()->create();
    $parcel = Parcel::factory()->inState(ParcelState::ReadyForPickup)->create(['provider_id' => $provider->id]);

    $parcel->confirmDelivery(['note' => 'OTP verified', 'location' => 'Main Branch']);

    $event = $parcel->trackingEvents()->where('type', 'state_changed')->first();
    expect($event)->not->toBeNull();
    expect($event->note)->toBe('OTP verified');
    expect($event->location)->toBe('Main Branch');
});
