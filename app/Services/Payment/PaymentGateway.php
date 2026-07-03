<?php

namespace App\Services\Payment;

/**
 * Swappable payment gateway contract. Resolve via the container
 * (app(PaymentGateway::class)); PaymentServiceProvider binds it to the
 * MpesaDarajaGateway.
 *
 * The platform bills tenants per-invoice. Daraja (Safaricom M-Pesa) has no
 * native subscriptions, so the model is one STK push per invoice: we initiate
 * a push, the payer approves on their handset, and settlement is confirmed
 * out-of-band via a callback (see MpesaCallbackController).
 */
interface PaymentGateway
{
    /**
     * Initiate a customer-present push payment (M-Pesa STK push).
     *
     * @param  string  $phone  Payer MSISDN in 2547XXXXXXXX form (no '+').
     * @param  int  $amountMinor  Amount in integer MINOR UNITS of $currency.
     * @param  string  $currency  ISO-4217 code (M-Pesa supports KES only).
     * @param  string  $accountReference  Short reference shown to the payer.
     * @param  string  $description  Transaction description.
     * @param  string|null  $partyB  Receiving till/shortcode. Null = the
     *                               configured org shortcode. For Buy Goods,
     *                               pass the branch TILL number so the money
     *                               lands on that till.
     */
    public function initiateStkPush(
        string $phone,
        int $amountMinor,
        string $currency,
        string $accountReference,
        string $description,
        ?string $partyB = null,
    ): PaymentResult;

    /**
     * Short machine name of the gateway, stored on the Payment row.
     */
    public function name(): string;
}
