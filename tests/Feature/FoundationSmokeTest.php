<?php

use App\Models\Provider;
use App\Models\SubscriptionPlan;
use App\Support\CurrentProvider;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Spatie\Permission\Models\Role;
use Tests\Fixtures\TenantThing;

beforeEach(function () {
    Schema::create('tenant_things', function (Blueprint $table) {
        $table->id();
        $table->foreignId('provider_id')->nullable();
        $table->string('name');
        $table->timestamps();
    });
});

test('the health endpoint responds', function () {
    $this->get('/up')->assertOk();
});

test('the base api ping route responds', function () {
    $this->getJson('/api/ping')->assertOk()->assertJson(['ok' => true]);
});

test('the four V1 roles seed', function () {
    $this->seed(\Database\Seeders\RoleSeeder::class);

    foreach (\Database\Seeders\RoleSeeder::ROLES as $role) {
        expect(Role::where('name', $role)->where('guard_name', 'web')->exists())->toBeTrue();
    }
});

test('the Provider sms_apikey is encrypted at rest and decrypts on read', function () {
    $provider = Provider::create([
        'name' => 'Acme', 'slug' => 'acme', 'country' => 'KE', 'currency' => 'KES',
        'status' => 'active', 'sms_shortcode' => '12345', 'sms_partner_id' => '111',
        'sms_apikey' => 'super-secret', 'sms_sender' => 'ACME',
    ]);

    expect($provider->fresh()->sms_apikey)->toBe('super-secret');

    $rawValue = \DB::table('providers')->where('id', $provider->id)->value('sms_apikey');
    expect($rawValue)->not->toBe('super-secret'); // stored ciphertext

    expect($provider->smsCredentials())->toMatchArray([
        'partnerID' => '111', 'apikey' => 'super-secret', 'shortcode' => '12345', 'sender' => 'ACME',
    ]);
});

test('the BelongsToProvider global scope isolates tenants and auto-sets provider_id', function () {
    $current = app(CurrentProvider::class);

    $providerA = Provider::create([
        'name' => 'A', 'slug' => 'a', 'country' => 'KE', 'currency' => 'KES', 'status' => 'active',
    ]);
    $providerB = Provider::create([
        'name' => 'B', 'slug' => 'b', 'country' => 'KE', 'currency' => 'KES', 'status' => 'active',
    ]);

    // As provider A: create auto-sets provider_id.
    $current->set($providerA->id);
    $thingA = TenantThing::create(['name' => 'A-thing']);
    expect($thingA->provider_id)->toBe($providerA->id);
    expect(TenantThing::query()->count())->toBe(1);

    // As provider B: cannot see A's row; creates its own.
    $current->set($providerB->id);
    expect(TenantThing::query()->count())->toBe(0);
    $thingB = TenantThing::create(['name' => 'B-thing']);
    expect($thingB->provider_id)->toBe($providerB->id);
    expect(TenantThing::query()->count())->toBe(1);

    // Super-admin (null) bypasses the scope and sees everything.
    $current->set(null);
    expect(TenantThing::query()->count())->toBe(2);
});

test('a plan stores money as integer minor units', function () {
    $plan = SubscriptionPlan::create([
        'name' => 'Starter', 'monthly_price' => 500000, 'currency' => 'KES',
        'parcel_quota' => 1000, 'overage_unit_price' => 5000,
    ]);

    expect($plan->monthly_price)->toBe(500000)
        ->and($plan->overage_unit_price)->toBe(5000)
        ->and($plan->parcel_quota)->toBe(1000);
});
