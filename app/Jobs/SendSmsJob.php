<?php

namespace App\Jobs;

use App\Models\Provider;
use App\Models\SmsMessage;
use App\Services\Sms\SmsGateway;
use App\Support\CurrentProvider;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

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
            $creds = array_merge(
                $this->provider->smsCredentials(),
                ['country' => $this->provider->country],
            );

            $result = $gateway->send($this->to, $this->body, $creds);

            SmsMessage::create([
                'provider_id'        => $this->provider->id,
                'to'                 => $this->to,
                'body'               => $this->body,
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
}
