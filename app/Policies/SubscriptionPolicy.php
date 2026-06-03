<?php

namespace App\Policies;

use App\Models\Subscription;
use App\Models\User;

/**
 * Policy for managing Subscription resources.
 *
 * All subscription management is super-admin only in V1.
 *
 * Auto-discovered by Laravel: App\Models\Subscription -> App\Policies\SubscriptionPolicy.
 */
class SubscriptionPolicy
{
    /**
     * Determine whether the user can view any subscriptions.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('super-admin');
    }

    /**
     * Determine whether the user can view the subscription.
     */
    public function view(User $user, Subscription $subscription): bool
    {
        return $user->hasRole('super-admin');
    }

    /**
     * Determine whether the user can create subscriptions.
     */
    public function create(User $user): bool
    {
        return $user->hasRole('super-admin');
    }

    /**
     * Determine whether the user can update the subscription.
     */
    public function update(User $user, Subscription $subscription): bool
    {
        return $user->hasRole('super-admin');
    }

    /**
     * Determine whether the user can delete the subscription.
     */
    public function delete(User $user, Subscription $subscription): bool
    {
        return $user->hasRole('super-admin');
    }
}
