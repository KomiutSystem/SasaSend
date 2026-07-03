<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Parcel;
use App\Models\Provider;
use App\Models\SmsMessage;
use App\Models\TillPayment;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * The platform console overview — what SasaSend staff see: every customer,
 * platform-wide money flow, delivery volume, SMS health and the things that
 * need attention (unmatched payments, failing SMS).
 *
 * Super-admin only (route middleware). All queries run withoutGlobalScopes —
 * this is the one place the whole platform is meant to be visible at once.
 * Money values are INTEGER MINOR UNITS.
 */
class PlatformOverviewController extends Controller
{
    /**
     * GET /admin/overview
     */
    public function show(): JsonResponse
    {
        return response()->json([
            'data' => [
                'customers'    => $this->customers(),
                'parcels'      => $this->parcels(),
                'transactions' => $this->transactions(),
                'sms'          => $this->sms(),
                'alerts'       => $this->alerts(),
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // Private aggregate builders
    // -------------------------------------------------------------------------

    /**
     * @return array<string,mixed>
     */
    private function customers(): array
    {
        $byStatus = Provider::query()
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'total'          => (int) $byStatus->sum(),
            'by_status'      => $byStatus,
            'new_this_month' => Provider::where('created_at', '>=', now()->startOfMonth())->count(),
        ];
    }

    /**
     * @return array<string,int>
     */
    private function parcels(): array
    {
        return [
            'total' => Parcel::withoutGlobalScopes()->count(),
            'today' => Parcel::withoutGlobalScopes()->where('created_at', '>=', today())->count(),
        ];
    }

    /**
     * Platform-wide till payments (customers' customers paying tills).
     *
     * @return array<string,int>
     */
    private function transactions(): array
    {
        $base = fn () => TillPayment::withoutGlobalScopes();

        return [
            'total_amount'    => (int) $base()->sum('amount'),
            'today_amount'    => (int) $base()->where('paid_at', '>=', today())->sum('amount'),
            'count'           => $base()->count(),
            'today_count'     => $base()->where('paid_at', '>=', today())->count(),
            'unmatched_count' => $base()->whereNull('till_id')->count(),
        ];
    }

    /**
     * @return array<string,int>
     */
    private function sms(): array
    {
        $base = fn () => SmsMessage::withoutGlobalScopes();

        return [
            'sent_today'   => $base()->where('status', 'sent')->where('created_at', '>=', today())->count(),
            'failed_today' => $base()->where('status', 'failed')->where('created_at', '>=', today())->count(),
            'total_sent'   => $base()->where('status', 'sent')->count(),
        ];
    }

    /**
     * Things platform staff should act on.
     *
     * @return array<string,mixed>
     */
    private function alerts(): array
    {
        return [
            'unmatched_payments' => TillPayment::withoutGlobalScopes()->whereNull('till_id')->count(),
            'failed_sms_today'   => SmsMessage::withoutGlobalScopes()
                ->where('status', 'failed')->where('created_at', '>=', today())->count(),
        ];
    }
}
