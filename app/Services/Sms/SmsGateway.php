<?php

namespace App\Services\Sms;

/**
 * Swappable SMS gateway contract. Resolve via the container
 * (app(SmsGateway::class)); SmsServiceProvider binds it to AdvantaSmsGateway.
 *
 * Every method takes a $creds array carrying the SENDING provider's own
 * credentials, since each tenant has its own gateway account:
 *
 *     $creds = ['partnerID' => ..., 'apikey' => ..., 'shortcode' => ..., 'sender' => ...]
 *
 * Obtain it from the provider: $provider->smsCredentials().
 */
interface SmsGateway
{
    /**
     * Send a single message. $to is normalized to E.164 by the gateway.
     *
     * @param  array<string,mixed>  $creds
     */
    public function send(string $to, string $message, array $creds): SmsResult;

    /**
     * Send many messages in one batch.
     *
     * @param  array<int,array{to:string,message:string}>  $messages
     * @param  array<string,mixed>  $creds
     * @return array<int,SmsResult>
     */
    public function sendBulk(array $messages, array $creds): array;

    /**
     * Fetch the delivery status (DLR) for a previously sent message.
     *
     * @param  array<string,mixed>  $creds
     * @return array<string,mixed>
     */
    public function deliveryStatus(string $messageId, array $creds): array;

    /**
     * Fetch the remaining account balance for these credentials.
     *
     * @param  array<string,mixed>  $creds
     * @return array<string,mixed>
     */
    public function balance(array $creds): array;
}
