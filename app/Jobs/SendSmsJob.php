<?php

namespace App\Jobs;

use App\Models\Provider;
use App\Models\SmsMessage;
use App\Services\Sms\SmsGateway;
use App\Support\CurrentProvider;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Queued job that sends a single SMS via the provider's gateway credentials
 * and persists the result to sms_messages.
 *
 * Usage (prefer App\Support\Sms\Sms::queue() for convenience):
 *
 *     SendSmsJob::dispatch($provider, '+254712345678', 'Your OTP is 1234');
 *
 * The job:
 *   1. Resolves the SmsGateway from the container.
 *   2. Calls gateway->send() with the provider's own credentials.
 *   3. Writes/updates an SmsMessage row with the gateway response.
 *
 * On failure (gateway error) the row is written with status=failed so billing
 * can still count attempts and operators can audit failures.
 */
class SendSmsJob implements ShouldQueue
{
    use Queueable;

    /**
     * Number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * Number of seconds to wait before retrying.
     *
     * @var array<int,int>
     */
    public array $backoff = [30, 120];

    public function __construct(
        public readonly Provider $provider,
        public readonly string $to,
        public readonly string $body,
    ) {}

    public function handle(SmsGateway $gateway, CurrentProvider $currentProvider): void
    {
        // Bind tenant context so BelongsToProvider auto-fills provider_id.
        $currentProvider->set($this->provider->id);

        try {
            // Stable across retries of the SAME queued job, so a retry resolves
            // the row written by the first attempt instead of sending again.
            $key = $this->idempotencyKey();

            // Ensure the audit row exists BEFORE we touch the gateway, so a
            // timeout can never lose it. firstOrCreate is keyed on the unique
            // idempotency_key, so a retry reuses the existing row.
            $message = SmsMessage::firstOrCreate(
                ['idempotency_key' => $key],
                [
                    'provider_id' => $this->provider->id,
                    'to'          => $this->to,
                    'body'        => $this->body,
                    'status'      => 'pending',
                ],
            );

            // Already delivered to the gateway on a previous attempt — a retry
            // must NOT double-send. Treat as a no-op.
            if ($message->status === 'sent') {
                return;
            }

            $creds = array_merge(
                $this->provider->smsCredentials(),
                ['country' => $this->provider->country],
            );

            try {
                $result = $gateway->send($this->to, $this->body, $creds);
            } catch (Throwable $e) {
                // Connection failure / timeout: keep the row as 'failed' and
                // rethrow so the queue retries. The next attempt finds the row
                // by key; since it is not 'sent', it retries cleanly without
                // double-sending.
                $message->update(['status' => 'failed']);

                throw $e;
            }

            $message->update([
                'gateway_message_id' => $result->messageId,
                'status'             => $result->success ? 'sent' : 'failed',
                'network_id'         => $result->raw['responses'][0]['networkid']
                                        ?? $result->raw['responses'][0]['networkID']
                                        ?? $result->raw['networkid']
                                        ?? $result->raw['networkID']
                                        ?? null,
                'cost'               => null, // populated later via DLR if provided
                'sent_at'            => $result->success ? now() : null,
            ]);
        } finally {
            // Always clear the tenant context after the job finishes.
            $currentProvider->set(null);
        }
    }

    /**
     * Handle a job that has exhausted its retries. Ensures the audit row is
     * marked 'failed' (it may already exist from an earlier attempt).
     */
    public function failed(?Throwable $exception): void
    {
        $key = $this->idempotencyKey();

        $message = SmsMessage::withoutGlobalScopes()
            ->where('idempotency_key', $key)
            ->first();

        if ($message === null) {
            // Job died before any row was written — record the failure now.
            SmsMessage::firstOrCreate(
                ['idempotency_key' => $key],
                [
                    'provider_id' => $this->provider->id,
                    'to'          => $this->to,
                    'body'        => $this->body,
                    'status'      => 'failed',
                ],
            );

            return;
        }

        if ($message->status !== 'sent') {
            $message->update(['status' => 'failed']);
        }
    }

    /**
     * A retry-stable idempotency key. Uses the queued job's uuid (constant
     * across that job's retries); falls back to a deterministic hash of the
     * send identity when there is no queue context (e.g. sync dispatch).
     */
    protected function idempotencyKey(): string
    {
        return $this->job?->uuid()
            ?? hash('sha256', $this->provider->id.'|'.$this->to.'|'.$this->body);
    }
}
