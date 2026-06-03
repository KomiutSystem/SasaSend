<?php

namespace App\Services\Billing;

use Illuminate\Support\Facades\DB;

/**
 * Computes usage for a provider in a given billing period.
 *
 * Counts are derived directly from the database tables (no observer coupling):
 *   - parcels      : by provider_id + created_at within the calendar month
 *   - sms_messages : by provider_id + created_at within the calendar month
 *
 * No model dependencies on other modules — queries use the table names directly
 * so the billing module stays decoupled from the parcels/SMS modules.
 */
class UsageCalculator
{
    /**
     * Count parcels created for a provider in the given period.
     *
     * @param  int    $providerId
     * @param  string $period  YYYY-MM (e.g. "2026-06")
     * @return int
     */
    public function countParcels(int $providerId, string $period): int
    {
        [$year, $month] = $this->parsePeriod($period);

        return (int) DB::table('parcels')
            ->where('provider_id', $providerId)
            ->whereYear('created_at', $year)
            ->whereMonth('created_at', $month)
            ->count();
    }

    /**
     * Count SMS messages sent for a provider in the given period.
     *
     * @param  int    $providerId
     * @param  string $period  YYYY-MM (e.g. "2026-06")
     * @return int
     */
    public function countSms(int $providerId, string $period): int
    {
        [$year, $month] = $this->parsePeriod($period);

        return (int) DB::table('sms_messages')
            ->where('provider_id', $providerId)
            ->whereYear('created_at', $year)
            ->whereMonth('created_at', $month)
            ->count();
    }

    /**
     * Compute both counts for a provider+period in a single call.
     *
     * @param  int    $providerId
     * @param  string $period  YYYY-MM
     * @return array{parcels_count: int, sms_count: int}
     */
    public function compute(int $providerId, string $period): array
    {
        return [
            'parcels_count' => $this->countParcels($providerId, $period),
            'sms_count'     => $this->countSms($providerId, $period),
        ];
    }

    /**
     * Calculate overage amount in minor units.
     *
     * overage = max(0, parcels_count - parcel_quota) * overage_unit_price
     *
     * @param  int $parcelsCount
     * @param  int $parcelQuota        from SubscriptionPlan
     * @param  int $overageUnitPrice   minor units, from SubscriptionPlan
     * @return int  minor units
     */
    public function calculateOverage(int $parcelsCount, int $parcelQuota, int $overageUnitPrice): int
    {
        $overage = max(0, $parcelsCount - $parcelQuota);

        return $overage * $overageUnitPrice;
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Parse a YYYY-MM period string into [year, month] integers.
     *
     * @param  string $period
     * @return array{0: int, 1: int}
     *
     * @throws \InvalidArgumentException
     */
    private function parsePeriod(string $period): array
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            throw new \InvalidArgumentException(
                "Invalid period format '{$period}'. Expected YYYY-MM."
            );
        }

        [$year, $month] = explode('-', $period);

        return [(int) $year, (int) $month];
    }
}
