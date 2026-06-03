<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

/**
 * Authorization policy for Invoice resources.
 *
 * Role matrix:
 *   - super-admin    : full access (bypass via before())
 *   - provider-admin : read-only on their own provider's invoices
 *   - agent/rider    : no access
 *
 * Tenant isolation: the BelongsToProvider global scope already filters
 * queries; the policy adds defense-in-depth for direct model access.
 */
class InvoicePolicy
{
    /**
     * Super-admins bypass all policy checks.
     */
    public function before(User $user, string $ability): ?bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        return null;
    }

    /**
     * List invoices.
     * Only provider-admin may list.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('provider-admin');
    }

    /**
     * View a single invoice.
     * provider-admin may only view their own provider's invoices.
     */
    public function view(User $user, Invoice $invoice): bool
    {
        if (! $user->hasRole('provider-admin')) {
            return false;
        }

        return $user->provider_id === $invoice->provider_id;
    }
}
