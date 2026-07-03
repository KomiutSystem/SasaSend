<?php

use App\Models\Branch;
use App\Models\PickupPoint;
use App\Models\Provider;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\CurrentProvider;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * A branch manager runs day-to-day operations, so the operational dashboard
 * (parcels, riders, pickup points) must NOT 403 for them — regression guard
 * for the "This action is unauthorized" bug where the manager role was absent
 * from the operational policies.
 */

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    $plan = SubscriptionPlan::factory()->create();
    $this->provider = Provider::factory()->create(['subscription_plan_id' => $plan->id]);
    $branch = Branch::factory()->create(['provider_id' => $this->provider->id]);

    $this->manager = User::factory()->create([
        'provider_id' => $this->provider->id,
        'branch_id'   => $branch->id,
        'email'       => 'manager@courier.test',
        'password'    => Hash::make('password'),
    ]);
    $this->manager->assignRole('manager');

    $this->token = $this->postJson('/api/auth/login', [
        'email' => 'manager@courier.test', 'password' => 'password',
    ])->assertOk()->json('token');

    // A pickup point in the manager's tenant, for creating parcels.
    app(CurrentProvider::class)->set($this->provider->id);
    $this->pickup = PickupPoint::create([
        'name' => 'Hub', 'country' => 'KE', 'town' => 'Nairobi',
        'address' => 'CBD', 'status' => 'active',
    ]);
    app(CurrentProvider::class)->set(null);
});

test('a manager can list parcels, riders and pickup points without a 403', function () {
    $this->withToken($this->token)->getJson('/api/parcels')->assertOk();
    $this->withToken($this->token)->getJson('/api/riders')->assertOk();
    $this->withToken($this->token)->getJson('/api/pickup-points')->assertOk();
});

test('a manager can book and drive a parcel through its milestones', function () {
    $code = $this->withToken($this->token)->postJson('/api/parcels', [
        'sender_name' => 'Alice', 'sender_phone' => '+254712000010',
        'recipient_name' => 'Bob', 'recipient_phone' => '+254712000011',
        'origin_pickup_point_id' => $this->pickup->id, 'delivery_type' => 'pickup',
        'destination_pickup_point_id' => $this->pickup->id,
    ])->assertCreated()->json('data.tracking_code');

    $this->withToken($this->token)->postJson("/api/parcels/{$code}/receive")->assertOk();
    $this->withToken($this->token)->postJson("/api/parcels/{$code}/handover")->assertOk();
    $this->withToken($this->token)->postJson("/api/parcels/{$code}/arrive")->assertOk();
    $this->withToken($this->token)->postJson("/api/parcels/{$code}/ready")->assertOk();
});

test('a manager still cannot reach admin-only surfaces', function () {
    // Branch/staff/admin dashboard remain provider-admin only.
    $this->withToken($this->token)->getJson('/api/branches')->assertForbidden();
    $this->withToken($this->token)->getJson('/api/staff')->assertForbidden();
    $this->withToken($this->token)->getJson('/api/dashboard/admin')->assertForbidden();
});
