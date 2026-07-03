<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Parcel;
use App\Models\TillPayment;
use App\Models\User;
use App\Support\CurrentProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Aggregates for the provider-admin dashboard — the tenant-wide view the
 * admin gets that branch managers do not:
 *
 *   - revenue: every branch's till takings (total + today)
 *   - parcels: counts by state, total, today
 *   - branches: per-branch breakdown (tills, staff, takings)
 *   - staff: headcount by role
 *
 * All money values are INTEGER MINOR UNITS.
 */
class AdminDashboardController extends Controller
{
    /**
     * GET /dashboard/admin
     */
    public function summary(): JsonResponse
    {
        return response()->json([
            'data' => [
                'revenue'  => $this->revenue(),
                'parcels'  => $this->parcels(),
                'branches' => $this->branches(),
                'staff'    => $this->staff(),
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // Private aggregate builders (all tenant-scoped by BelongsToProvider)
    // -------------------------------------------------------------------------

    /**
     * @return array<string,int>
     */
    private function revenue(): array
    {
        return [
            'total_amount'   => (int) TillPayment::sum('amount'),
            'today_amount'   => (int) TillPayment::where('paid_at', '>=', today())->sum('amount'),
            'payments_count' => TillPayment::count(),
            'payments_today' => TillPayment::where('paid_at', '>=', today())->count(),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function parcels(): array
    {
        $byState = Parcel::query()
            ->select('state', DB::raw('count(*) as total'))
            ->groupBy('state')
            ->pluck('total', 'state');

        return [
            'total'    => (int) $byState->sum(),
            'today'    => Parcel::where('created_at', '>=', today())->count(),
            'by_state' => $byState,
        ];
    }

    /**
     * Per-branch breakdown: tills, staff, and takings (total + today).
     *
     * @return array<int,array<string,mixed>>
     */
    private function branches(): array
    {
        $revenue = TillPayment::query()
            ->whereNotNull('branch_id')
            ->select('branch_id',
                DB::raw('sum(amount) as total_amount'),
                DB::raw('count(*) as payments_count'))
            ->groupBy('branch_id')
            ->get()
            ->keyBy('branch_id');

        $revenueToday = TillPayment::query()
            ->whereNotNull('branch_id')
            ->where('paid_at', '>=', today())
            ->select('branch_id', DB::raw('sum(amount) as total_amount'))
            ->groupBy('branch_id')
            ->get()
            ->keyBy('branch_id');

        return Branch::query()
            ->withCount(['tills', 'staff'])
            ->orderBy('name')
            ->get()
            ->map(fn (Branch $branch) => [
                'id'             => $branch->id,
                'name'           => $branch->name,
                'code'           => $branch->code,
                'status'         => $branch->status,
                'tills_count'    => $branch->tills_count,
                'staff_count'    => $branch->staff_count,
                'revenue_total'  => (int) ($revenue[$branch->id]->total_amount ?? 0),
                'revenue_today'  => (int) ($revenueToday[$branch->id]->total_amount ?? 0),
                'payments_count' => (int) ($revenue[$branch->id]->payments_count ?? 0),
            ])
            ->all();
    }

    /**
     * Headcount by role for this provider.
     *
     * @return array<string,int>
     */
    private function staff(): array
    {
        $providerId = app(CurrentProvider::class)->id();
        $base = fn () => User::query()->where('provider_id', $providerId);

        return [
            'managers' => $base()->role('manager')->count(),
            'agents'   => $base()->role('agent')->count(),
            'riders'   => $base()->role('rider')->count(),
            'total'    => $base()->count(),
        ];
    }
}
