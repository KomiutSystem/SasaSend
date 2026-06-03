<?php

namespace App\Policies;

use App\Models\SmsMessage;
use App\Models\User;

/**
 * Authorization policy for the SmsMessage model.
 *
 * SMS logs are read-only through the API — they are written internally by
 * SendSmsJob. Provider-admins and agents may view the log scoped to their
 * provider (the BelongsToProvider global scope handles the tenant filter;
 * this policy adds the role check as defense-in-depth).
 *
 * Super-admins bypass all policies via the before() gate check Laravel applies
 * automatically when the user has the 'super-admin' role and the gate returns
 * null here (fall-through). If you want explicit super-admin pass-through,
 * add `before()` or check `$user->hasRole('super-admin')`.
 */
class SmsMessagePolicy
{
    /**
     * Determine whether the user can view any SMS messages.
     * Provider-admins and agents may view the log for their provider.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'provider-admin', 'agent']);
    }

    /**
     * Determine whether the user can view a specific SMS message.
     */
    public function view(User $user, SmsMessage $smsMessage): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        return $user->hasAnyRole(['provider-admin', 'agent'])
            && $user->provider_id === $smsMessage->provider_id;
    }
}
