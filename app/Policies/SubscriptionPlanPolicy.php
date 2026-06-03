<?php

namespace App\Policies;

use App\Models\SubscriptionPlan;
use App\Models\User;

/**
 * Policy for managing SubscriptionPlan resources.
 *
 * All plan management is super-admin only in V1.
 *
 * Auto-discovered by Laravel: App\Models\SubscriptionPlan -> App\Policies\SubscriptionPlanPolicy.
 */
class SubscriptionPlanPolicy
{
    /**
     * Determine whether the user can view any plans.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('super-admin');
    }

    /**
     * Determine whether the user can view the plan.
     */
    public function view(User $user, SubscriptionPlan $plan): bool
    {
        return $user->hasRole('super-admin');
    }

    /**
     * Determine whether the user can create plans.
     */
    public function create(User $user): bool
    {
        return $user->hasRole('super-admin');
    }

    /**
     * Determine whether the user can update the plan.
     */
    public function update(User $user, SubscriptionPlan $plan): bool
    {
        return $user->hasRole('super-admin');
    }

    /**
     * Determine whether the user can delete the plan.
     */
    public function delete(User $user, SubscriptionPlan $plan): bool
    {
        return $user->hasRole('super-admin');
    }
}
