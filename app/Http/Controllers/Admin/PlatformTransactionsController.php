<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\TillPaymentResource;
use App\Models\TillPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Platform-wide till transactions for the console — every C2B payment across
 * every customer, INCLUDING unmatched ones (provider/till null): money that
 * arrived for a till nobody registered, surfaced here for reconciliation.
 *
 * Super-admin only (route middleware). Queries run withoutGlobalScopes.
 */
class PlatformTransactionsController extends Controller
{
    /**
     * GET /admin/transactions?provider_id=&unmatched=1&from=&to=
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = TillPayment::withoutGlobalScopes()
            ->when($request->filled('provider_id'),
                fn ($q) => $q->where('provider_id', $request->provider_id))
            ->when($request->boolean('unmatched'), fn ($q) => $q->whereNull('till_id'))
            ->when($request->filled('from'), fn ($q) => $q->where('paid_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($q) => $q->where('paid_at', '<=', $request->date('to')));

        $total = (clone $query)->sum('amount');

        $payments = $query
            ->with(['provider:id,name,display_name', 'till', 'branch'])
            ->latest('paid_at')
            ->paginate(50);

        return TillPaymentResource::collection($payments)->additional([
            'meta' => ['total_amount' => (int) $total],
        ]);
    }
}
