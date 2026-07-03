<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Fake the Daraja OAuth + STK push endpoints with an accepted push.
 * Shared by MpesaPaymentTest (invoices) and ParcelPaymentTest (delivery fees).
 */
function fakeDarajaAccepted(string $checkoutId = 'ws_CO_TEST_123'): void
{
    \Illuminate\Support\Facades\Http::fake([
        '*/oauth/v1/generate*' => \Illuminate\Support\Facades\Http::response([
            'access_token' => 'fake-token',
            'expires_in'   => '3599',
        ], 200),
        '*/mpesa/stkpush/v1/processrequest' => \Illuminate\Support\Facades\Http::response([
            'MerchantRequestID'   => 'mr-1',
            'CheckoutRequestID'   => $checkoutId,
            'ResponseCode'        => '0',
            'ResponseDescription' => 'Success. Request accepted for processing',
            'CustomerMessage'     => 'Success. Request accepted for processing',
        ], 200),
    ]);
}

/** Build a Daraja stkCallback body (ResultCode 0 = success). */
function stkCallback(string $checkoutId, int $resultCode, array $metadata = []): array
{
    $stk = [
        'MerchantRequestID' => 'mr-1',
        'CheckoutRequestID' => $checkoutId,
        'ResultCode'        => $resultCode,
        'ResultDesc'        => $resultCode === 0 ? 'The service request is processed successfully.' : 'Request cancelled by user',
    ];

    if ($resultCode === 0) {
        $items = [];
        foreach ($metadata as $name => $value) {
            $items[] = ['Name' => $name, 'Value' => $value];
        }
        $stk['CallbackMetadata'] = ['Item' => $items];
    }

    return ['Body' => ['stkCallback' => $stk]];
}
