<?php

namespace App\Http\Controllers;

use App\Http\Resources\TillPaymentResource;
use App\Models\TillPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Till payments (money received via M-Pesa C2B), role-scoped:
 *
 *   provider-admin — every payment across all branches/tills, filterable.
 *   manager        — ONLY their own branch's payments. This is the core
 *                    requirement: a route manager sees his till, nothing else.
 *
 * The list always carries meta.total_amount for the filtered window so both
 * dashboards can show takings without a second request.
 */
class TillPaymentController extends Controller
{
    /**
     * GET /till-payments?branch_id=&till_id=&from=&to=
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $query = TillPayment::query()
            ->when(! $user->hasRole('provider-admin'), function ($q) use ($user) {
                // Managers are hard-scoped to their branch — request filters
                // cannot widen this.
                if ($user->branch_id === null) {
                    abort(422, 'You are not assigned to a branch. Ask your administrator.');
                }
                $q->where('branch_id', $user->branch_id);
            })
            ->when($request->filled('branch_id') && $user->hasRole('provider-admin'),
                fn ($q) => $q->where('branch_id', $request->branch_id))
            ->when($request->filled('till_id'), fn ($q) => $q->where('till_id', $request->till_id))
            ->when($request->filled('from'), fn ($q) => $q->where('paid_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($q) => $q->where('paid_at', '<=', $request->date('to')));

        $total = (clone $query)->sum('amount');

        $payments = $query
            ->with(['till', 'branch'])
            ->latest('paid_at')
            ->paginate(50);

        return TillPaymentResource::collection($payments)->additional([
            'meta' => ['total_amount' => (int) $total],
        ]);
    }
}
