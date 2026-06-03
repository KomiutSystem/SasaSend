<?php

namespace App\Policies;

use App\Models\ParcelLeg;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Authorization policy for ParcelLeg.
 *
 * Auto-discovered by Laravel 11+ convention (App\Models\ParcelLeg -> App\Policies\ParcelLegPolicy).
 * Do NOT register this in any service provider.
 *
 * Tenant isolation is enforced at two layers:
 *  1. BelongsToProvider global scope on ParcelLeg — queries are already filtered to the current
 *     provider; a 404 is returned before this policy runs for cross-tenant legs.
 *  2. Explicit ownership check here (defense-in-depth) for cases where the model is passed in
 *     directly (e.g. route-model binding on a leg retrieved without the global scope).
 *
 * Roles:
 *  - super-admin: full access, cross-tenant.
 *  - provider-admin: full CRUD within their own tenant.
 *  - agent: may view and add legs (receives parcels, hands over).
 *  - rider: may view and update status of their legs.
 */
class ParcelLegPolicy
{
    /** Super-admins bypass all checks. */
    public function before(User $user): ?bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        return null; // fall through to individual methods
    }

    /**
     * List all legs for a parcel.
     * provider-admin, agent, and rider may list legs within their tenant.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['provider-admin', 'agent', 'rider']);
    }

    /**
     * View a single leg.
     * Any tenant user may view legs that belong to their provider.
     */
    public function view(User $user, ParcelLeg $leg): bool
    {
        return $user->hasAnyRole(['provider-admin', 'agent', 'rider'])
            && $user->provider_id === $leg->provider_id;
    }

    /**
     * Create a new leg.
     * provider-admin and agent may add legs to parcels.
     */
    public function create(User $user): bool
    {
        return $user->hasAnyRole(['provider-admin', 'agent']);
    }

    /**
     * Update an existing leg (e.g. change status, carrier reference).
     * provider-admin, agent, and rider may update legs in their tenant.
     */
    public function update(User $user, ParcelLeg $leg): bool
    {
        return $user->hasAnyRole(['provider-admin', 'agent', 'rider'])
            && $user->provider_id === $leg->provider_id;
    }

    /**
     * Delete a leg.
     * Only provider-admin may delete legs (and only within their tenant).
     */
    public function delete(User $user, ParcelLeg $leg): Response
    {
        if (! $user->hasRole('provider-admin')) {
            return Response::deny('Only a provider-admin may delete legs.');
        }

        if ($user->provider_id !== $leg->provider_id) {
            return Response::deny('You do not own this leg.');
        }

        return Response::allow();
    }
}
