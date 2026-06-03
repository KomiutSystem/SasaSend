<?php

namespace App\Policies;

use App\Models\Parcel;
use App\Models\User;

/**
 * Authorization policy for OTP issuance and delivery confirmation.
 *
 * These actions are intentionally modeled as actions on a Parcel (not on the
 * DeliveryOtp model) because they represent parcel state-machine transitions.
 * The controller will call:
 *
 *   $this->authorize('issueOtp', $parcel);
 *   $this->authorize('confirm', $parcel);
 *
 * Role matrix:
 *   super-admin    — can always issue / confirm.
 *   provider-admin — can issue and confirm for their provider's parcels.
 *   agent          — can issue and confirm (their core responsibility).
 *   rider          — can issue and confirm (last-mile door delivery).
 */
class DeliveryOtpPolicy
{
    /**
     * Super-admins bypass all checks.
     */
    public function before(User $user, string $ability): ?bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        return null;
    }

    /**
     * POST /parcels/{code}/otp — issue a new OTP.
     *
     * Agents and riders handle the physical handover, so both roles are allowed.
     */
    public function issueOtp(User $user, Parcel $parcel): bool
    {
        return $user->hasAnyRole(['provider-admin', 'agent', 'rider'])
            && $this->sameProvider($user, $parcel);
    }

    /**
     * POST /parcels/{code}/confirm — verify the code and confirm delivery.
     *
     * Same set of roles that can issue can also confirm.
     */
    public function confirm(User $user, Parcel $parcel): bool
    {
        return $user->hasAnyRole(['provider-admin', 'agent', 'rider'])
            && $this->sameProvider($user, $parcel);
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    private function sameProvider(User $user, Parcel $parcel): bool
    {
        return $user->provider_id !== null
            && $user->provider_id === $parcel->provider_id;
    }
}
