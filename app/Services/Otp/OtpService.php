<?php

namespace App\Services\Otp;

use App\Models\DeliveryOtp;
use App\Models\Parcel;
use App\Services\Sms\SmsGateway;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Issues and verifies delivery OTPs for parcel confirmation.
 *
 * Issue flow:
 *   1. Generate a random numeric code (CODE_LENGTH digits).
 *   2. Persist a delivery_otps row with the bcrypt hash + expiry.
 *   3. Send the code to the parcel's recipient_phone via SMS — through a
 *      queued job when the SMS module's SendSmsJob class is present; otherwise
 *      falls back to a direct synchronous call to the SmsGateway.
 *
 * Verify flow:
 *   1. Retrieve the latest unconfirmed OTP for the parcel.
 *   2. Check expiry, attempt limit, and hash match.
 *   3. On success, stamp confirmed_at and return the OTP record to the caller
 *      (the controller then calls $parcel->confirmDelivery()).
 *
 * Constants (tunable via env if desired in future):
 *   CODE_LENGTH  = 6 digits
 *   TTL_MINUTES  = 30 minutes
 *   MAX_ATTEMPTS = 5 failed tries before the code is locked
 */
class OtpService
{
    public const CODE_LENGTH  = 6;
    public const TTL_MINUTES  = 30;
    public const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly SmsGateway $sms,
    ) {}

    // -------------------------------------------------------------------------
    // Public API
    // -------------------------------------------------------------------------

    /**
     * Issue a new OTP for the given parcel.
     *
     * - Generates a numeric code, stores its hash + expiry.
     * - Dispatches an SMS to the recipient.
     *
     * Re-calling this while an un-expired OTP exists is allowed (re-send flow):
     * it creates a fresh row; the old ones remain but are superseded by the new one
     * (latest unconfirmed row wins in verify()).
     *
     * @throws ValidationException  If the parcel is not in a confirmable state.
     */
    public function issue(Parcel $parcel): DeliveryOtp
    {
        // Load the provider via the parcel; avoids an extra query when provider_id is set.
        $provider = $parcel->provider;

        $code    = $this->generateCode();
        $otp     = DeliveryOtp::create([
            'provider_id'     => $parcel->provider_id,
            'parcel_id'       => $parcel->id,
            'recipient_phone' => $parcel->recipient_phone,
            'code_hash'       => Hash::make($code),
            'expires_at'      => now()->addMinutes(self::TTL_MINUTES),
            'confirmed_at'    => null,
            'attempts'        => 0,
        ]);

        // White-label: the recipient sees the COURIER's brand, not "SasaSend".
        $brand     = $provider->brandName();
        $recipient = $parcel->recipientFirstName();
        $message = "Hi {$recipient}, your {$brand} delivery code is {$code}. "
            . "Give it to the delivery agent to confirm receipt. Valid for " . self::TTL_MINUTES . " minutes. "
            . "Do not share it with anyone else.";

        // Prefer the SMS module's queue helper if present (it writes an
        // sms_messages row + handles per-provider credentials); fall back to a
        // direct synchronous gateway call when the SMS module is absent.
        if (class_exists(\App\Support\Sms\Sms::class)) {
            \App\Support\Sms\Sms::queue($provider, $parcel->recipient_phone, $message);
        } else {
            $creds = $provider->smsCredentials();
            $this->sms->send($parcel->recipient_phone, $message, $creds);
        }

        return $otp;
    }

    /**
     * Verify a submitted OTP code against the latest active OTP for the parcel.
     *
     * On success:
     *   - Stamps confirmed_at on the OTP record.
     *   - Returns the OTP record (caller handles parcel state transition).
     *
     * On failure:
     *   - Increments the attempts counter.
     *   - Throws a 422 ValidationException with a descriptive reason.
     *
     * @throws ValidationException
     */
    public function verify(Parcel $parcel, string $code): DeliveryOtp
    {
        $otp = DeliveryOtp::withoutGlobalScopes()
            ->where('parcel_id', $parcel->id)
            ->whereNull('confirmed_at')
            ->latest('id')
            ->first();

        if ($otp === null) {
            throw ValidationException::withMessages([
                'otp' => 'No active OTP found for this parcel. Please request a new code.',
            ]);
        }

        if ($otp->isExpired()) {
            throw ValidationException::withMessages([
                'otp' => 'The OTP has expired. Please request a new code.',
            ]);
        }

        if ($otp->attempts >= self::MAX_ATTEMPTS) {
            throw ValidationException::withMessages([
                'otp' => 'Maximum verification attempts exceeded. Please request a new code.',
            ]);
        }

        if (! Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');
            $remaining = self::MAX_ATTEMPTS - $otp->fresh()->attempts;

            throw ValidationException::withMessages([
                'otp' => "Incorrect OTP code. {$remaining} attempt(s) remaining.",
            ]);
        }

        // Success — stamp confirmed_at.
        $otp->update(['confirmed_at' => now()]);

        return $otp->fresh();
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Generate a zero-padded numeric code of CODE_LENGTH digits.
     */
    private function generateCode(): string
    {
        $max  = (int) str_repeat('9', self::CODE_LENGTH);
        $code = random_int(0, $max);

        return str_pad((string) $code, self::CODE_LENGTH, '0', STR_PAD_LEFT);
    }
}
