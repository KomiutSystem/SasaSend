<?php

namespace App\Http\Controllers;

use App\Http\Resources\PaymentResource;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Provider;
use App\Services\Payment\PaymentGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Propaganistas\LaravelPhone\PhoneNumber;
use Throwable;

/**
 * Provider-admin payment endpoint.
 *
 * Under ['auth:sanctum', 'tenant']: the user is authenticated and
 * CurrentProvider is bound, so the BelongsToProvider global scope filters the
 * route-bound {invoice} to the caller's tenant (cross-tenant ids 404).
 */
class PaymentController extends Controller
{
    public function __construct(
        protected PaymentGateway $gateway,
    ) {}

    /**
     * POST /api/billing/invoices/{invoice}/pay
     *
     * Initiate an M-Pesa STK push to settle the given invoice. Returns 202 once
     * the prompt is queued to the payer's phone; settlement arrives via the
     * Daraja callback (see MpesaCallbackController).
     */
    public function pay(Request $request, Invoice $invoice): JsonResponse
    {
        // provider-admin (own invoice) or super-admin (policy before()).
        $this->authorize('view', $invoice);

        if ($invoice->isPaid()) {
            throw ValidationException::withMessages([
                'invoice' => 'This invoice has already been paid.',
            ]);
        }

        // M-Pesa only settles in KES.
        if (strtoupper((string) $invoice->currency) !== 'KES') {
            throw ValidationException::withMessages([
                'currency' => 'M-Pesa payments are only supported for KES invoices.',
            ]);
        }

        $validated = $request->validate([
            'phone' => ['sometimes', 'nullable', 'string', 'phone:KE'],
        ]);

        $provider = $invoice->provider;
        $phone = $this->resolvePhone($validated['phone'] ?? null, $provider);

        $payment = Payment::create([
            'invoice_id' => $invoice->id,
            'amount'     => $invoice->total,
            'currency'   => $invoice->currency,
            'phone'      => $phone,
            'gateway'    => $this->gateway->name(),
            'status'     => Payment::STATUS_PENDING,
        ]);

        $result = $this->gateway->initiateStkPush(
            phone: $phone,
            amountMinor: (int) $invoice->total,
            currency: (string) $invoice->currency,
            accountReference: 'INV-'.$invoice->id,
            description: 'SasaSend invoice '.$invoice->period,
        );

        $payment->forceFill([
            'gateway_ref'         => $result->gatewayRef,
            'merchant_request_id' => $result->merchantRequestId,
            'raw'                 => $result->raw,
        ]);

        if (! $result->success) {
            $payment->status = Payment::STATUS_FAILED;
            $payment->save();

            throw ValidationException::withMessages([
                'payment' => $result->message ?? 'Failed to initiate the M-Pesa payment.',
            ]);
        }

        $payment->save();

        // 202 Accepted: the STK prompt is now on the payer's phone; the
        // callback will settle the invoice.
        return PaymentResource::make($payment)
            ->response()
            ->setStatusCode(202);
    }

    /**
     * Resolve the payer MSISDN: explicit request phone, else the provider's
     * billing_phone. Normalized to 2547XXXXXXXX (no '+') for Daraja.
     */
    protected function resolvePhone(?string $requestPhone, ?Provider $provider): string
    {
        $raw = $requestPhone !== null && $requestPhone !== ''
            ? $requestPhone
            : ($provider?->billing_phone);

        if ($raw === null || $raw === '') {
            throw ValidationException::withMessages([
                'phone' => 'No phone number supplied and the provider has no billing phone on file.',
            ]);
        }

        try {
            // E.164 (+2547...) then strip the '+' to Daraja's MSISDN format.
            return ltrim((new PhoneNumber($raw, 'KE'))->formatE164(), '+');
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'phone' => 'The phone number is not a valid Kenyan mobile number.',
            ]);
        }
    }
}
