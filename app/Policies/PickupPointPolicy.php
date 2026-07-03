<?php

namespace App\Policies;

use App\Models\PickupPoint;
use App\Models\User;

/**
 * Authorization policy for PickupPoint resources.
 *
 * Role matrix (V1 — role-based, no granular permissions):
 *   - super-admin    : full access across all tenants
 *   - provider-admin : full CRUD on their own provider's pickup points
 *   - agent          : read-only (viewAny, view)
 *   - rider          : no access
 *
 * Tenant isolation (defense-in-depth beyond global scope):
 *   write actions verify $pickupPoint->provider_id === $user->provider_id.
 */
class PickupPointPolicy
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
     * List pickup points.
     * provider-admin and agents may list their own provider's points.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['provider-admin', 'manager', 'agent']);
    }

    /**
     * View a single pickup point.
     * provider-admin and agents may view their own provider's points.
     */
    public function view(User $user, PickupPoint $pickupPoint): bool
    {
        if (! $user->hasAnyRole(['provider-admin', 'manager', 'agent'])) {
            return false;
        }

        return $user->provider_id === $pickupPoint->provider_id;
    }

    /**
     * Create a new pickup point.
     * Only provider-admin.
     */
    public function create(User $user): bool
    {
        return $user->hasAnyRole(['provider-admin', 'manager']);
    }

    /**
     * Update an existing pickup point.
     * Only provider-admin owning the same tenant.
     */
    public function update(User $user, PickupPoint $pickupPoint): bool
    {
        if (! $user->hasAnyRole(['provider-admin', 'manager'])) {
            return false;
        }

        return $user->provider_id === $pickupPoint->provider_id;
    }

    /**
     * Delete a pickup point.
     * Only provider-admin owning the same tenant.
     */
    public function delete(User $user, PickupPoint $pickupPoint): bool
    {
        if (! $user->hasAnyRole(['provider-admin', 'manager'])) {
            return false;
        }

        return $user->provider_id === $pickupPoint->provider_id;
    }
}
