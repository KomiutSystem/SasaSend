<?php

namespace App\Policies;

use App\Models\Parcel;
use App\Models\User;

/**
 * Authorization policy for Parcel resources.
 *
 * Tenant ownership is enforced at three levels:
 *   1. BelongsToProvider global scope (query-level filtering).
 *   2. This policy (authorizes each action).
 *   3. FormRequest withValidator checks (foreign-key cross-tenant validation).
 *
 * Role matrix:
 *   super-admin    — sees all; may do everything.
 *   provider-admin — full CRUD + all transitions for their provider's parcels.
 *   manager        — full operational access for their provider (runs a branch
 *                    day-to-day): create, view, update, all transitions.
 *   agent          — create, view, receive, handover, arrive, ready, dispatch.
 *   rider          — view, arrive, ready, dispatch (last-mile transitions).
 */
class ParcelPolicy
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

    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['provider-admin', 'manager', 'agent', 'rider']);
    }

    public function view(User $user, Parcel $parcel): bool
    {
        return $user->hasAnyRole(['provider-admin', 'manager', 'agent', 'rider'])
            && $this->sameProvider($user, $parcel);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['provider-admin', 'manager', 'agent']);
    }

    public function update(User $user, Parcel $parcel): bool
    {
        return $user->hasAnyRole(['provider-admin', 'manager', 'agent'])
            && $this->sameProvider($user, $parcel);
    }

    public function delete(User $user, Parcel $parcel): bool
    {
        return $user->hasAnyRole(['provider-admin', 'manager'])
            && $this->sameProvider($user, $parcel);
    }

    // -------------------------------------------------------------------------
    // State-transition actions
    // -------------------------------------------------------------------------

    /** receive: created → received_at_origin */
    public function receive(User $user, Parcel $parcel): bool
    {
        return $user->hasAnyRole(['provider-admin', 'manager', 'agent'])
            && $this->sameProvider($user, $parcel);
    }

    /** handover: received_at_origin → in_transit */
    public function handover(User $user, Parcel $parcel): bool
    {
        return $user->hasAnyRole(['provider-admin', 'manager', 'agent'])
            && $this->sameProvider($user, $parcel);
    }

    /** arrive: in_transit → arrived_at_destination */
    public function arrive(User $user, Parcel $parcel): bool
    {
        return $user->hasAnyRole(['provider-admin', 'manager', 'agent', 'rider'])
            && $this->sameProvider($user, $parcel);
    }

    /** ready: arrived_at_destination → ready_for_pickup */
    public function ready(User $user, Parcel $parcel): bool
    {
        return $user->hasAnyRole(['provider-admin', 'manager', 'agent'])
            && $this->sameProvider($user, $parcel);
    }

    /** dispatch: arrived_at_destination → out_for_delivery */
    public function dispatch(User $user, Parcel $parcel): bool
    {
        return $user->hasAnyRole(['provider-admin', 'manager', 'agent', 'rider'])
            && $this->sameProvider($user, $parcel);
    }

    /** assignRider: assign a rider + issue a delivery token for live tracking */
    public function assignRider(User $user, Parcel $parcel): bool
    {
        return $user->hasAnyRole(['provider-admin', 'manager', 'agent'])
            && $this->sameProvider($user, $parcel);
    }

    /** viewEvents: anyone who can view the parcel can see its events */
    public function viewEvents(User $user, Parcel $parcel): bool
    {
        return $this->view($user, $parcel);
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    private function sameProvider(User $user, Parcel $parcel): bool
    {
        // Users without a provider_id are super-admins (handled by before()).
        return $user->provider_id !== null
            && $user->provider_id === $parcel->provider_id;
    }
}
