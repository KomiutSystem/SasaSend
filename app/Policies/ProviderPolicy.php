<?php

namespace App\Policies;

use App\Models\Provider;
use App\Models\User;

/**
 * Policy for managing Provider resources.
 *
 * All provider management is super-admin only in V1. Only the super-admin
 * role can create, list, view, update, or delete providers.
 *
 * Auto-discovered by Laravel: App\Models\Provider -> App\Policies\ProviderPolicy.
 */
class ProviderPolicy
{
    /**
     * Determine whether the user can view any providers.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('super-admin');
    }

    /**
     * Determine whether the user can view the provider.
     */
    public function view(User $user, Provider $provider): bool
    {
        return $user->hasRole('super-admin');
    }

    /**
     * Determine whether the user can create providers.
     */
    public function create(User $user): bool
    {
        return $user->hasRole('super-admin');
    }

    /**
     * Determine whether the user can update the provider.
     */
    public function update(User $user, Provider $provider): bool
    {
        return $user->hasRole('super-admin');
    }

    /**
     * Determine whether the user can delete the provider.
     */
    public function delete(User $user, Provider $provider): bool
    {
        return $user->hasRole('super-admin');
    }
}
