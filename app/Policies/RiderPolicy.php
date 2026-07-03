<?php

namespace App\Policies;

use App\Models\Rider;
use App\Models\User;

/**
 * Authorization policy for the Rider model.
 *
 * Provider-admins and branch managers may manage riders (managers run
 * last-mile operations day-to-day). The BelongsToProvider global scope
 * already constrains all queries to the current tenant, but we add an
 * explicit ownership check here (defense in depth) to ensure a user cannot
 * manipulate a rider that escaped the scope.
 */
class RiderPolicy
{
    /** Roles that may manage riders. */
    private const MANAGE = ['provider-admin', 'manager'];

    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(self::MANAGE);
    }

    public function view(User $user, Rider $rider): bool
    {
        return $user->hasAnyRole(self::MANAGE)
            && $user->provider_id === $rider->provider_id;
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(self::MANAGE);
    }

    public function update(User $user, Rider $rider): bool
    {
        return $user->hasAnyRole(self::MANAGE)
            && $user->provider_id === $rider->provider_id;
    }

    public function delete(User $user, Rider $rider): bool
    {
        return $user->hasAnyRole(self::MANAGE)
            && $user->provider_id === $rider->provider_id;
    }
}
