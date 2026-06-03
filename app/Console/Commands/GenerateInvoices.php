<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\Provider;
use App\Models\UsageMeter;
use App\Services\Billing\UsageCalculator;
use App\Support\CurrentProvider;
use Illuminate\Console\Command;

/**
 * Monthly billing command: for each active provider, snapshot usage into a
 * UsageMeter row and generate an Invoice.
 *
 * Usage:
 *   php artisan billing:generate-invoices [--period=YYYY-MM]
 *
 * If --period is omitted, the previous calendar month is used (the normal
 * cron use-case: run on the 1st of each month to bill the prior month).
 *
 * Money math:
 *   subscription_amount = plan.monthly_price  (integer minor units)
 *   overage_amount      = max(0, parcels - plan.parcel_quota) * plan.overage_unit_price
 *   total               = subscription_amount + overage_amount
 *
 * Idempotent: upserts UsageMeter and Invoice rows (provider_id + period unique).
 * Running it twice for the same period updates the rows in place.
 */
class GenerateInvoices extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'billing:generate-invoices
                            {--period= : The billing period in YYYY-MM format (defaults to previous month)}';

    /**
     * The console command description.
     */
    protected $description = 'Generate monthly usage meters and invoices for all active providers';

    public function __construct(private readonly UsageCalculator $calculator)
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $period = $this->resolvePeriod();

        $this->info("Generating invoices for period: {$period}");

        // Run as super-admin context: bypass BelongsToProvider global scope.
        app(CurrentProvider::class)->set(null);

        $providers = Provider::with('subscriptionPlan')
            ->where('status', 'active')
            ->get();

        if ($providers->isEmpty()) {
            $this->info('No active providers found.');
            return self::SUCCESS;
        }

        $generated = 0;
        $skipped   = 0;

        foreach ($providers as $provider) {
            $plan = $provider->subscriptionPlan;

            if ($plan === null) {
                $this->warn("  Skipping provider #{$provider->id} ({$provider->name}): no subscription plan.");
                $skipped++;
                continue;
            }

            // 1. Snapshot usage ------------------------------------------------
            $usage = $this->calculator->compute($provider->id, $period);

            UsageMeter::updateOrCreate(
                ['provider_id' => $provider->id, 'period' => $period],
                [
                    'parcels_count' => $usage['parcels_count'],
                    'sms_count'     => $usage['sms_count'],
                ]
            );

            // 2. Compute amounts (integer minor units) -------------------------
            $subscriptionAmount = $plan->monthly_price;

            $overageAmount = $this->calculator->calculateOverage(
                $usage['parcels_count'],
                $plan->parcel_quota,
                $plan->overage_unit_price
            );

            $total = $subscriptionAmount + $overageAmount;

            // Currency follows the provider's plan (not hardcoded).
            $currency = $plan->currency;

            // 3. Upsert invoice ------------------------------------------------
            Invoice::updateOrCreate(
                ['provider_id' => $provider->id, 'period' => $period],
                [
                    'subscription_amount' => $subscriptionAmount,
                    'overage_amount'      => $overageAmount,
                    'total'               => $total,
                    'currency'            => $currency,
                    'status'              => 'draft',
                ]
            );

            $this->line(sprintf(
                "  Provider #%d %s: parcels=%d, sms=%d, subscription=%d, overage=%d, total=%d %s",
                $provider->id,
                $provider->name,
                $usage['parcels_count'],
                $usage['sms_count'],
                $subscriptionAmount,
                $overageAmount,
                $total,
                $currency
            ));

            $generated++;
        }

        $this->info("Done. Generated: {$generated}, Skipped: {$skipped}.");

        return self::SUCCESS;
    }

    /**
     * Resolve the target billing period.
     *
     * Defaults to the previous calendar month (normal cron use-case).
     */
    private function resolvePeriod(): string
    {
        $option = $this->option('period');

        if ($option !== null) {
            if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $option)) {
                $this->error("Invalid period format '{$option}'. Use YYYY-MM.");
                exit(self::FAILURE);
            }

            return $option;
        }

        // Default: previous calendar month
        return now()->subMonth()->format('Y-m');
    }
}
