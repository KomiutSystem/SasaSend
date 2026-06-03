<?php

namespace App\Policies;

use App\Models\Rider;
use App\Models\User;

/**
 * Authorization policy for the Rider model.
 *
 * Only provider-admins may manage riders. The BelongsToProvider global scope
 * already constrains all queries to the current tenant, but we add an explicit
 * ownership check here (defense in depth) to ensure a provider-admin cannot
 * manipulate a rider that escaped the scope.
 */
class RiderPolicy
{
    /**
     * Only provider-admins can view the list or individual riders.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('provider-admin');
    }

    public function view(User $user, Rider $rider): bool
    {
        return $user->hasRole('provider-admin')
            && $user->provider_id === $rider->provider_id;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('provider-admin');
    }

    public function update(User $user, Rider $rider): bool
    {
        return $user->hasRole('provider-admin')
            && $user->provider_id === $rider->provider_id;
    }

    public function delete(User $user, Rider $rider): bool
    {
        return $user->hasRole('provider-admin')
            && $user->provider_id === $rider->provider_id;
    }
}
