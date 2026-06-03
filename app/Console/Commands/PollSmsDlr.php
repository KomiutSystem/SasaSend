<?php

namespace App\Console\Commands;

use App\Models\Provider;
use App\Models\SmsMessage;
use App\Services\Sms\SmsGateway;
use App\Support\CurrentProvider;
use Illuminate\Console\Command;

/**
 * Polls Advanta's getdlr endpoint for SMS messages that have been sent but
 * whose delivery receipt (DLR) has not yet been recorded.
 *
 * Schedule this command in your scheduler (e.g. every 5 minutes):
 *
 *     $schedule->command('sms:poll-dlr')->everyFiveMinutes();
 *
 * The command iterates over all providers that have pending-DLR messages,
 * binds each provider's tenant context, and calls deliveryStatus() with that
 * provider's own credentials (since credentials are per-tenant).
 *
 * Integration note: register the schedule in your App\Console\Kernel or
 * routes/console.php (Laravel 11+ closure schedules):
 *
 *     use Illuminate\Support\Facades\Schedule;
 *     Schedule::command('sms:poll-dlr')->everyFiveMinutes();
 */
class PollSmsDlr extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sms:poll-dlr
                            {--limit=100 : Max messages to poll per run (prevents timeouts)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Poll Advanta getdlr for pending SMS delivery receipts and update dlr_status.';

    public function handle(SmsGateway $gateway, CurrentProvider $currentProvider): int
    {
        $limit = (int) $this->option('limit');

        // Fetch pending-DLR messages grouped by provider so we can use each
        // provider's own credentials. Super-admin context (null) sees all tenants.
        $currentProvider->set(null);

        $messages = SmsMessage::query()
            ->pendingDlr()
            ->with('provider')
            ->limit($limit)
            ->get();

        if ($messages->isEmpty()) {
            $this->info('No pending DLR messages found.');
            return self::SUCCESS;
        }

        $updated = 0;
        $failed  = 0;

        // Group by provider so we reuse creds per provider.
        $byProvider = $messages->groupBy('provider_id');

        foreach ($byProvider as $providerId => $providerMessages) {
            /** @var \App\Models\Provider $provider */
            $provider = $providerMessages->first()->provider;

            if (! $provider) {
                $this->warn("Provider {$providerId} not found — skipping.");
                continue;
            }

            $creds = array_merge(
                $provider->smsCredentials(),
                ['country' => $provider->country],
            );

            foreach ($providerMessages as $message) {
                /** @var SmsMessage $message */
                try {
                    $dlr = $gateway->deliveryStatus($message->gateway_message_id, $creds);

                    // Advanta wraps the status in "responses":[{"status":...}] or at top level.
                    $status = $dlr['responses'][0]['status']
                        ?? $dlr['status']
                        ?? null;

                    if ($status !== null) {
                        $message->update(['dlr_status' => (string) $status]);
                        $updated++;

                        $this->line(
                            "Message {$message->gateway_message_id}: {$status}"
                        );
                    } else {
                        $this->line(
                            "Message {$message->gateway_message_id}: no status returned yet."
                        );
                    }
                } catch (\Throwable $e) {
                    $failed++;
                    $this->error(
                        "Failed to poll DLR for {$message->gateway_message_id}: {$e->getMessage()}"
                    );
                }
            }
        }

        $this->info("Done — updated: {$updated}, errors: {$failed}.");

        return self::SUCCESS;
    }
}
