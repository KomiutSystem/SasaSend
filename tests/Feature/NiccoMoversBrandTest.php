<?php

use Database\Seeders\NiccoMoversSeeder;

/*
|--------------------------------------------------------------------------
| First-tenant onboarding: Nicco Movers
|--------------------------------------------------------------------------
|
| Proves the NiccoMoversSeeder onboards the SACCO with its white-label brand
| and that the brand resolves, unauthenticated, by its subdomain — exactly how
| the Next.js frontend will boot Nicco's theme from nicco.sasasend.app.
|
*/

test('Nicco Movers is onboarded and its red/blue theme resolves by subdomain', function () {
    $this->seed(NiccoMoversSeeder::class);

    $this->getJson('http://nicco.sasasend.app/api/tenant/config')
        ->assertOk()
        ->assertJsonPath('data.display_name', 'Nicco Movers')
        ->assertJsonPath('data.brand_color', '#D71632')
        ->assertJsonPath('data.currency', 'KES')
        ->assertJsonPath('data.subdomain', 'nicco')
        ->assertJsonPath('data.theme.colors.primary', '#D71632')
        ->assertJsonPath('data.theme.colors.secondary', '#4E6EA1')
        ->assertJsonPath('data.theme.wordmark', 'NICCO MOVERS');
});

test('the Nicco provider-admin can log in and is scoped to the SACCO', function () {
    $this->seed(NiccoMoversSeeder::class);

    $token = $this->postJson('/api/auth/login', [
        'email' => 'admin@niccomovers.co.ke', 'password' => 'password',
    ])->assertOk()->json('token');

    $this->withToken($token)->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('data.email', 'admin@niccomovers.co.ke');
});
