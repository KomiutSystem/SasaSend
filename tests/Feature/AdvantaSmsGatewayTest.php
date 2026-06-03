<?php

use App\Services\Sms\SmsGateway;
use App\Services\Sms\SmsResult;
use Illuminate\Support\Facades\Http;

$creds = fn () => ['partnerID' => '111', 'apikey' => 'key', 'shortcode' => '12345', 'sender' => 'ACME'];

test('send posts to sendsms and returns a successful SmsResult', function () use ($creds) {
    // NOTE: the live Advanta API returns the key "respose-code" (sic — a typo
    // in their API) and "networkid" (lowercase), per the official collection.
    Http::fake([
        '*/api/services/sendsms/*' => Http::response([
            'responses' => [[
                'respose-code'         => 200,
                'response-description' => 'Success',
                'mobile'               => '254712345678',
                'messageid'            => 78726470,
                'networkid'            => '1',
            ]],
        ], 200),
    ]);

    $result = app(SmsGateway::class)->send('+254712345678', 'Hello', $creds());

    expect($result)->toBeInstanceOf(SmsResult::class)
        ->and($result->success)->toBeTrue()
        ->and($result->messageId)->toBe('78726470');

    Http::assertSent(function ($request) {
        return str_contains($request->url(), '/api/services/sendsms/')
            && $request['pass_type'] === 'plain'
            && $request['apikey'] === 'key'
            && $request['partnerID'] === '111'
            && $request['mobile'] === '254712345678'; // normalized E.164 without '+'
    });
});

test('balance posts to getbalance', function () use ($creds) {
    Http::fake(['*/api/services/getbalance/*' => Http::response(['balance' => '1000'], 200)]);

    expect(app(SmsGateway::class)->balance($creds()))->toMatchArray(['balance' => '1000']);
});

test('deliveryStatus posts to getdlr', function () use ($creds) {
    Http::fake(['*/api/services/getdlr/*' => Http::response(['status' => 'DeliveredToTerminal'], 200)]);

    expect(app(SmsGateway::class)->deliveryStatus('MSG-1', $creds()))
        ->toMatchArray(['status' => 'DeliveredToTerminal']);
});
