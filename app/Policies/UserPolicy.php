<?php

namespace App\Policies;

use App\Models\User;

/**
 * UserPolicy — enforces that only provider-admins can manage users,
 * and only within their own tenant (provider_id match).
 *
 * Auto-discovered by Laravel 11+ (App\Models\User -> App\Policies\UserPolicy).
 * Do NOT register this policy anywhere.
 */
class UserPolicy
{
    /**
     * Super-admins bypass all policy checks.
     * This is the "before" hook in spatie-style: if the user is a super-admin
     * they can do anything platform-wide.
     */
    public function before(User $actor, string $ability): ?bool
    {
        if ($actor->hasRole('super-admin')) {
            return true;
        }

        return null; // Fall through to individual methods.
    }

    /**
     * Any authenticated provider-admin can list users (within their tenant,
     * filtered manually in the controller).
     */
    public function viewAny(User $actor): bool
    {
        return $actor->hasRole('provider-admin');
    }

    /**
     * A provider-admin can view a user who belongs to the same provider.
     */
    public function view(User $actor, User $user): bool
    {
        return $actor->hasRole('provider-admin')
            && $actor->provider_id === $user->provider_id;
    }

    /**
     * A provider-admin can create users within their own tenant.
     */
    public function create(User $actor): bool
    {
        return $actor->hasRole('provider-admin');
    }

    /**
     * A provider-admin can update a user who belongs to the same provider.
     * A user may also update their own profile (handled separately if needed).
     */
    public function update(User $actor, User $user): bool
    {
        return $actor->hasRole('provider-admin')
            && $actor->provider_id === $user->provider_id;
    }

    /**
     * A provider-admin can deactivate a user who belongs to the same provider.
     * A provider-admin cannot deactivate themselves.
     */
    public function delete(User $actor, User $user): bool
    {
        return $actor->hasRole('provider-admin')
            && $actor->provider_id === $user->provider_id
            && $actor->id !== $user->id;
    }
}
