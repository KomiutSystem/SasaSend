<?php

use App\Jobs\SendSmsJob;
use App\Models\Provider;
use App\Models\SmsMessage;
use App\Support\CurrentProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Reliability fix (B): the SMS send path must not lose an audit row on a
 * gateway timeout, and a retried job must not double-send.
 */

// ---------------------------------------------------------------------------
// A thrown connection error / timeout still leaves a 'failed' audit row.
// ---------------------------------------------------------------------------

test('a thrown ConnectionException leaves a failed sms_messages row and rethrows', function () {
    Http::fake(function () {
        throw new ConnectionException('cURL error 28: timed out');
    });

    $provider = Provider::factory()->create([
        'sms_partner_id' => '111',
        'sms_apikey'     => 'testkey',
        'sms_shortcode'  => '12345',
        'country'        => 'KE',
    ]);

    $job = new SendSmsJob($provider, '+254712345678', 'Timeout body');

    expect(fn () => app()->call([$job, 'handle']))
        ->toThrow(ConnectionException::class);

    // The audit row exists and is marked failed (not lost).
    $this->assertDatabaseHas('sms_messages', [
        'provider_id' => $provider->id,
        'to'          => '+254712345678',
        'body'        => 'Timeout body',
        'status'      => 'failed',
    ]);
    $this->assertDatabaseCount('sms_messages', 1);

    // Tenant context is cleared even on the failure path.
    expect(app(CurrentProvider::class)->id())->toBeNull();
});

// ---------------------------------------------------------------------------
// A retry with the same idempotency key does not produce a second 'sent' send.
// ---------------------------------------------------------------------------

test('a retried job with the same idempotency key does not create a second sent send', function () {
    Http::fake([
        '*/api/services/sendsms/*' => Http::response([
            'responses' => [['response-code' => 200, 'messageid' => 'MSG-IDEMP']],
        ], 200),
    ]);

    $provider = Provider::factory()->create([
        'sms_partner_id' => '111',
        'sms_apikey'     => 'testkey',
        'sms_shortcode'  => '12345',
        'country'        => 'KE',
    ]);

    // Same provider/to/body => deterministic idempotency key in sync context.
    $job = new SendSmsJob($provider, '+254712345678', 'Idempotent body');

    // First attempt sends and marks the row 'sent'.
    app()->call([$job, 'handle']);

    // Second attempt (a retry) finds the 'sent' row by key and returns early.
    app()->call([$job, 'handle']);

    // Exactly one row, status sent — no duplicate send.
    $this->assertDatabaseCount('sms_messages', 1);
    $this->assertDatabaseHas('sms_messages', [
        'provider_id'        => $provider->id,
        'to'                 => '+254712345678',
        'body'               => 'Idempotent body',
        'status'             => 'sent',
        'gateway_message_id' => 'MSG-IDEMP',
    ]);

    // Gateway was only hit once.
    Http::assertSentCount(1);
});

// ---------------------------------------------------------------------------
// The failed() hook marks an exhausted job's row as failed.
// ---------------------------------------------------------------------------

test('failed() marks the audit row failed when retries are exhausted', function () {
    $provider = Provider::factory()->create(['country' => 'KE']);

    $job = new SendSmsJob($provider, '+254712345678', 'Exhausted body');
    $job->failed(new ConnectionException('gave up'));

    $this->assertDatabaseHas('sms_messages', [
        'provider_id' => $provider->id,
        'to'          => '+254712345678',
        'status'      => 'failed',
    ]);
});

// ---------------------------------------------------------------------------
// pendingDlr scope stops re-polling stuck/old messages.
// ---------------------------------------------------------------------------

test('pendingDlr excludes messages older than 48h or polled 10+ times', function () {
    $provider = Provider::factory()->create();

    // Eligible: recently sent, no DLR, few attempts.
    SmsMessage::factory()->sent()->create([
        'provider_id'  => $provider->id,
        'dlr_status'   => null,
        'dlr_attempts' => 2,
    ]);

    // Too old.
    SmsMessage::factory()->sent()->create([
        'provider_id'  => $provider->id,
        'dlr_status'   => null,
        'dlr_attempts' => 0,
        'created_at'   => now()->subHours(72),
    ]);

    // Too many attempts.
    SmsMessage::factory()->sent()->create([
        'provider_id'  => $provider->id,
        'dlr_status'   => null,
        'dlr_attempts' => 10,
    ]);

    app(CurrentProvider::class)->set($provider->id);
    $pending = SmsMessage::query()->pendingDlr()->get();
    app(CurrentProvider::class)->set(null);

    expect($pending)->toHaveCount(1);
});
