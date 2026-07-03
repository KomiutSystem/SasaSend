<?php

use App\Enums\ParcelState;
use App\Models\Parcel;
use App\Models\PickupPoint;
use App\Models\Provider;
use App\Models\Rider;
use App\Models\SubscriptionPlan;
use App\Support\CurrentProvider;

/**
 * Security fix (A): the rider delivery token is a capability — it must never be
 * stored in plaintext, must be revoked on delivery, and rotated on reassignment.
 */

if (! function_exists('makeTokenTenant')) {
    /**
     * @return array{provider: Provider, rider: Rider, pickup: PickupPoint}
     */
    function makeTokenTenant(string $slug): array
    {
        $plan = SubscriptionPlan::factory()->create();

        $provider = Provider::factory()->create([
            'slug'                 => $slug,
            'country'              => 'KE',
            'currency'             => 'KES',
            'subscription_plan_id' => $plan->id,
        ]);

        app(CurrentProvider::class)->set($provider->id);
        $pickup = PickupPoint::create([
            'name' => "Hub {$slug}", 'country' => 'KE', 'town' => 'Nairobi',
            'address' => 'CBD', 'status' => 'active',
        ]);
        $rider = Rider::create([
            'name' => "Rider {$slug}", 'phone' => '+254712345678', 'status' => 'active',
        ]);
        app(CurrentProvider::class)->set(null);

        return compact('provider', 'rider', 'pickup');
    }
}

if (! function_exists('makeTokenParcel')) {
    function makeTokenParcel(Provider $provider, PickupPoint $pickup): Parcel
    {
        app(CurrentProvider::class)->set($provider->id);
        $parcel = Parcel::factory()->doorDelivery()->create([
            'provider_id'            => $provider->id,
            'origin_pickup_point_id' => $pickup->id,
            'state'                  => ParcelState::OutForDelivery,
        ]);
        app(CurrentProvider::class)->set(null);

        return $parcel;
    }
}

test('assignRider returns plaintext but persists only the sha256 hash', function () {
    ['provider' => $p, 'rider' => $rider, 'pickup' => $pickup] = makeTokenTenant('hash-co');
    $parcel = makeTokenParcel($p, $pickup);

    app(CurrentProvider::class)->set($p->id);
    $token = $parcel->assignRider($rider);
    app(CurrentProvider::class)->set(null);

    // The plaintext is a fresh 48-char random string and is NOT in the DB.
    expect($token)->toHaveLength(48);

    $fresh = $parcel->fresh();
    expect($fresh->delivery_token_hash)->toBe(hash('sha256', $token));

    // The plaintext never appears in any parcels column.
    $this->assertDatabaseMissing('parcels', ['delivery_token_hash' => $token]);
});

test('a fresh token hash is minted even when one already exists', function () {
    ['provider' => $p, 'rider' => $rider, 'pickup' => $pickup] = makeTokenTenant('hash-co');
    $parcel = makeTokenParcel($p, $pickup);

    app(CurrentProvider::class)->set($p->id);
    $first  = $parcel->assignRider($rider);
    $firstHash = $parcel->fresh()->delivery_token_hash;

    $second = $parcel->assignRider($rider);
    $secondHash = $parcel->fresh()->delivery_token_hash;
    app(CurrentProvider::class)->set(null);

    expect($second)->not->toBe($first);
    expect($secondHash)->not->toBe($firstHash);
});

test('confirmDelivery revokes the token hash', function () {
    ['provider' => $p, 'rider' => $rider, 'pickup' => $pickup] = makeTokenTenant('hash-co');
    $parcel = makeTokenParcel($p, $pickup);

    app(CurrentProvider::class)->set($p->id);
    $parcel->assignRider($rider);
    expect($parcel->fresh()->delivery_token_hash)->not->toBeNull();

    $parcel->confirmDelivery();
    app(CurrentProvider::class)->set(null);

    expect($parcel->fresh()->delivery_token_hash)->toBeNull();
});
