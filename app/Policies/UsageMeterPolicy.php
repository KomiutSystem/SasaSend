<?php

namespace App\Policies;

use App\Models\UsageMeter;
use App\Models\User;

/**
 * Authorization policy for UsageMeter resources.
 *
 * Role matrix:
 *   - super-admin    : full access (bypass via before())
 *   - provider-admin : read-only on their own provider's meters
 *   - agent/rider    : no access
 *
 * Tenant isolation: the BelongsToProvider global scope already filters
 * queries; the policy adds defense-in-depth for direct model access.
 */
class UsageMeterPolicy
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
     * List usage meters.
     * Only provider-admin may list.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('provider-admin');
    }

    /**
     * View a single usage meter.
     * provider-admin may only view their own provider's records.
     */
    public function view(User $user, UsageMeter $usageMeter): bool
    {
        if (! $user->hasRole('provider-admin')) {
            return false;
        }

        return $user->provider_id === $usageMeter->provider_id;
    }
}
