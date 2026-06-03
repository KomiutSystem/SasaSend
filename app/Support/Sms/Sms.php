<?php

namespace App\Support\Sms;

use App\Jobs\SendSmsJob;
use App\Models\Provider;

/**
 * Thin facade-like entry-point for dispatching SMS messages.
 *
 * Other modules (OTP, parcel notifications) should call this rather than
 * dispatching SendSmsJob directly, so the queuing logic stays in one place.
 *
 * Usage:
 *
 *     use App\Support\Sms\Sms;
 *
 *     Sms::queue($provider, '+254712345678', 'Your OTP is 1234');
 *
 * The call is fire-and-forget: the job is pushed onto the default Redis queue
 * and the DB write happens inside the job worker. The caller does not get back
 * a message id synchronously — query sms_messages by provider_id afterwards
 * if you need to correlate.
 */
class Sms
{
    /**
     * Queue an SMS for delivery via the given provider's credentials.
     *
     * @param  Provider  $provider  The sending provider (determines credentials + billing).
     * @param  string    $to        Recipient phone in E.164 or national format; the gateway
     *                              normalizes to E.164-without-plus on the wire.
     * @param  string    $body      Message text.
     */
    public static function queue(Provider $provider, string $to, string $body): void
    {
        SendSmsJob::dispatch($provider, $to, $body);
    }
}
