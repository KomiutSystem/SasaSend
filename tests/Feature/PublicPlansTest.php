<?php

use App\Models\SubscriptionPlan;

test('the public plans endpoint lists only public plans', function () {
    $public  = SubscriptionPlan::factory()->create(['name' => 'Starter', 'is_public' => true]);
    $private = SubscriptionPlan::factory()->create(['name' => 'Enterprise', 'is_public' => false]);

    $response = $this->getJson('/api/plans')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [[
                'id', 'name', 'monthly_price', 'currency',
                'parcel_quota', 'overage_unit_price', 'trial_days',
            ]],
        ]);

    $ids = collect($response->json('data'))->pluck('id');
    expect($ids)->toContain($public->id)
        ->not->toContain($private->id);

    $response->assertJsonFragment(['name' => 'Starter'])
        ->assertJsonMissing(['name' => 'Enterprise']);
});

test('the public plans endpoint requires no authentication', function () {
    SubscriptionPlan::factory()->create(['is_public' => true]);

    $this->getJson('/api/plans')->assertOk();
});

test('the public plans resource does not leak internal fields', function () {
    SubscriptionPlan::factory()->create(['is_public' => true]);

    $this->getJson('/api/plans')
        ->assertOk()
        ->assertJsonMissingPath('data.0.is_public')
        ->assertJsonMissingPath('data.0.created_at');
});
