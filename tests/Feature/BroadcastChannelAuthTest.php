<?php

use App\Enums\ParcelState;
use App\Models\Parcel;
use App\Models\PickupPoint;
use App\Models\Provider;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\CurrentProvider;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Hash;

/**
 * Security fix (C): the live-GPS channel parcel.{id} is PRIVATE and may only be
 * joined by a same-tenant authenticated user while the parcel is live-trackable.
 *
 * These tests invoke the real channel-authorization callback registered in
 * routes/channels.php (resolved out of the bound broadcaster).
 */

if (! function_exists('parcelChannelAuthorizes')) {
    /**
     * Invoke the registered 'parcel.{id}' channel callback exactly as the
     * broadcaster would, returning whatever it returns (bool here).
     */
    function parcelChannelAuthorizes(User $user, int $parcelId): mixed
    {
        $broadcaster = Broadcast::driver();

        $ref = new ReflectionObject($broadcaster);
        $prop = $ref->getProperty('channels');
        $prop->setAccessible(true);
        $channels = $prop->getValue($broadcaster);

        // Resolve the callback registered for the 'parcel.{id}' pattern.
        $callback = $channels['parcel.{id}'] ?? null;
        expect($callback)->not->toBeNull('parcel.{id} channel is not registered');

        return $callback($user, $parcelId);
    }
}

if (! function_exists('bootstrapChannelTenant')) {
    /**
     * @return array{provider: Provider, user: User, pickup: PickupPoint}
     */
    function bootstrapChannelTenant(string $slug): array
    {
        $plan = SubscriptionPlan::factory()->create();

        $provider = Provider::factory()->create([
            'slug'                 => $slug,
            'country'              => 'KE',
            'currency'             => 'KES',
            'subscription_plan_id' => $plan->id,
        ]);

        $user = User::factory()->create([
            'provider_id' => $provider->id,
            'password'    => Hash::make('password'),
        ]);

        app(CurrentProvider::class)->set($provider->id);
        $pickup = PickupPoint::create([
            'name' => "Hub {$slug}", 'country' => 'KE', 'town' => 'Nairobi',
            'address' => 'CBD', 'status' => 'active',
        ]);
        app(CurrentProvider::class)->set(null);

        return compact('provider', 'user', 'pickup');
    }
}

if (! function_exists('makeChannelParcel')) {
    function makeChannelParcel(Provider $provider, PickupPoint $pickup, ParcelState $state): Parcel
    {
        app(CurrentProvider::class)->set($provider->id);
        $parcel = Parcel::factory()->doorDelivery()->create([
            'provider_id'            => $provider->id,
            'origin_pickup_point_id' => $pickup->id,
            'state'                  => $state,
        ]);
        app(CurrentProvider::class)->set(null);

        return $parcel;
    }
}

test('a same-provider user is authorized for a live parcel channel', function () {
    ['provider' => $p, 'user' => $user, 'pickup' => $pickup] = bootstrapChannelTenant('chan-co');
    $parcel = makeChannelParcel($p, $pickup, ParcelState::OutForDelivery);

    expect(parcelChannelAuthorizes($user, $parcel->id))->toBeTrue();
});

test('a different-provider user is denied a live parcel channel', function () {
    ['provider' => $pA, 'pickup' => $pickupA] = bootstrapChannelTenant('chan-a');
    ['user' => $userB] = bootstrapChannelTenant('chan-b');

    $parcelA = makeChannelParcel($pA, $pickupA, ParcelState::OutForDelivery);

    expect(parcelChannelAuthorizes($userB, $parcelA->id))->toBeFalse();
});

test('a non-live parcel channel is denied even for the owning provider', function () {
    ['provider' => $p, 'user' => $user, 'pickup' => $pickup] = bootstrapChannelTenant('chan-co');
    $parcel = makeChannelParcel($p, $pickup, ParcelState::Created);

    expect(parcelChannelAuthorizes($user, $parcel->id))->toBeFalse();
});

test('an unknown parcel id is denied', function () {
    ['user' => $user] = bootstrapChannelTenant('chan-co');

    expect(parcelChannelAuthorizes($user, 999999))->toBeFalse();
});
