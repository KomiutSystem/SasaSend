<?php

namespace App\Services\Payment;

/**
 * Immutable result of a payment-initiation attempt (e.g. an M-Pesa STK push).
 *
 * For Daraja STK push, acceptance is asynchronous: a successful result means
 * the gateway ACCEPTED the request and queued the prompt on the payer's phone.
 * Final settlement arrives later via the callback. $gatewayRef carries the
 * CheckoutRequestID used to correlate that callback back to the Payment row.
 */
class PaymentResult
{
    /**
     * @param  bool  $success  Whether the gateway accepted the request.
     * @param  string|null  $gatewayRef  Correlation id (Daraja CheckoutRequestID).
     * @param  string|null  $merchantRequestId  Daraja MerchantRequestID.
     * @param  string|null  $message  Human-readable gateway message / description.
     * @param  array<string,mixed>  $raw  The full decoded gateway response.
     */
    public function __construct(
        public readonly bool $success,
        public readonly ?string $gatewayRef = null,
        public readonly ?string $merchantRequestId = null,
        public readonly ?string $message = null,
        public readonly array $raw = [],
    ) {}

    /**
     * @param  array<string,mixed>  $raw
     */
    public static function success(?string $gatewayRef, ?string $merchantRequestId = null, ?string $message = null, array $raw = []): self
    {
        return new self(true, $gatewayRef, $merchantRequestId, $message, $raw);
    }

    /**
     * @param  array<string,mixed>  $raw
     */
    public static function failure(?string $message = null, array $raw = []): self
    {
        return new self(false, null, null, $message, $raw);
    }
}
