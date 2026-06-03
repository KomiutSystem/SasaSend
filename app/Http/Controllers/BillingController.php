<?php

namespace App\Http\Controllers;

use App\Http\Resources\InvoiceResource;
use App\Http\Resources\UsageMeterResource;
use App\Models\Invoice;
use App\Models\UsageMeter;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Billing read-only endpoints for provider-scoped users.
 *
 * All routes are under ['auth:sanctum', 'tenant'] middleware, so:
 *   - The user is authenticated.
 *   - CurrentProvider is bound from the authenticated user's provider_id.
 *   - BelongsToProvider global scope auto-filters all UsageMeter/Invoice queries.
 *
 * Only provider-admin (and super-admin via policy bypass) may read billing data.
 */
class BillingController extends Controller
{
    /**
     * GET /billing/usage
     *
     * List usage meter snapshots for the current provider, newest period first.
     */
    public function usage(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', UsageMeter::class);

        $meters = UsageMeter::query()
            ->orderByDesc('period')
            ->paginate(24); // up to 2 years of monthly data per page

        return UsageMeterResource::collection($meters);
    }

    /**
     * GET /billing/invoices
     *
     * List invoices for the current provider, newest period first.
     */
    public function invoices(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Invoice::class);

        $invoices = Invoice::query()
            ->orderByDesc('period')
            ->paginate(24);

        return InvoiceResource::collection($invoices);
    }
}
