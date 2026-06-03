<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Represents a one-time passcode issued for a parcel delivery confirmation.
 *
 * Lifecycle:
 *   1. OtpService::issue($parcel) creates this record and SMSes the code to the recipient.
 *   2. OtpService::verify($parcel, $code) checks hash / expiry / attempts.
 *   3. On success, confirmed_at is stamped and confirmDelivery() is called on the parcel.
 *
 * Only the most-recently issued OTP for a parcel is considered active.
 * Re-issuing creates a new row (old ones are superseded by confirmed_at = null and newer
 * expires_at ordering).
 */
class DeliveryOtp extends Model
{
    use BelongsToProvider;

    protected $fillable = [
        'provider_id',
        'parcel_id',
        'recipient_phone',
        'code_hash',
        'expires_at',
        'confirmed_at',
        'attempts',
    ];

    protected function casts(): array
    {
        return [
            'expires_at'    => 'datetime',
            'confirmed_at'  => 'datetime',
            'attempts'      => 'integer',
        ];
    }

    // -------------------------------------------------------------------------
    // Relations
    // -------------------------------------------------------------------------

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /** True when the OTP has passed its expiry timestamp. */
    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /** True when the OTP was already successfully confirmed. */
    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null;
    }
}
