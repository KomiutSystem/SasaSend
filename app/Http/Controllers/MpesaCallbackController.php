<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Parcel;
use App\Models\Payment;
use App\Models\Provider;
use App\Models\Till;
use App\Models\TillPayment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public M-Pesa (Daraja) STK callback receiver.
 *
 * Daraja POSTs the final outcome of an STK push here. This endpoint is PUBLIC
 * (no auth, no CSRF — it is an /api route) and idempotent: a duplicate callback
 * for an already-settled payment changes nothing. It ALWAYS returns HTTP 200,
 * because Daraja resends on any non-200 response.
 *
 * Lookups use withoutGlobalScopes() since there is no authenticated tenant
 * context here — the payment is correlated solely by its CheckoutRequestID.
 */
class MpesaCallbackController extends Controller
{
    /**
     * POST /api/payments/callback
     */
    public function handle(Request $request): JsonResponse
    {
        $callback = (array) $request->input('Body.stkCallback', []);

        $checkoutRequestId = $callback['CheckoutRequestID'] ?? null;
        $resultCode = $callback['ResultCode'] ?? null;

        if ($checkoutRequestId === null) {
            return $this->ack();
        }

        /** @var Payment|null $payment */
        $payment = Payment::withoutGlobalScopes()
            ->where('gateway_ref', (string) $checkoutRequestId)
            ->first();

        // Unknown CheckoutRequestID: ack so Daraja stops retrying.
        if ($payment === null) {
            return $this->ack();
        }

        // Already settled: idempotent no-op.
        if ($payment->isSuccessful()) {
            return $this->ack();
        }

        if ((int) $resultCode === 0) {
            $this->settle($payment, $callback);
        } else {
            $payment->forceFill([
                'status' => Payment::STATUS_FAILED,
                'raw'    => $callback,
            ])->save();

            // A declined/cancelled parcel-fee prompt goes back to unpaid so
            // staff can retry (another STK, till or cash) — never stuck pending.
            if ($payment->parcel_id !== null) {
                $parcel = Parcel::withoutGlobalScopes()->find($payment->parcel_id);

                if ($parcel !== null && ! $parcel->isPaid()) {
                    $parcel->forceFill(['payment_status' => Parcel::PAYMENT_UNPAID])->save();
                }
            }
        }

        return $this->ack();
    }

    /**
     * Mark the payment successful and settle whatever it pays for: an invoice
     * (tenant subscription) or a parcel's delivery fee. Both settlements are
     * idempotent.
     *
     * @param  array<string,mixed>  $callback  The decoded stkCallback payload.
     */
    protected function settle(Payment $payment, array $callback): void
    {
        $meta = $this->metadata($callback);
        $receipt = isset($meta['MpesaReceiptNumber']) ? (string) $meta['MpesaReceiptNumber'] : null;

        $payment->forceFill([
            'status'        => Payment::STATUS_SUCCESS,
            'mpesa_receipt' => $receipt,
            'raw'           => $callback,
        ])->save();

        // Parcel delivery fee: mark the parcel paid (idempotent, drops a
        // 'payment' event on the tracking timeline). No tenant scope here.
        if ($payment->parcel_id !== null) {
            $parcel = Parcel::withoutGlobalScopes()->find($payment->parcel_id);
            $settled = $parcel?->markFeePaid('stk', $receipt);

            // Mirror onto the till ledger so it shows on the Payments page and
            // rolls up to the branch manager whose till received the money.
            $till = $payment->till_id !== null
                ? Till::withoutGlobalScopes()->find($payment->till_id)
                : null;

            if ($parcel !== null && $till !== null && $receipt !== null) {
                TillPayment::recordFromParcel(
                    $parcel,
                    $till,
                    $receipt,
                    (int) $payment->amount,
                    $payment->phone,
                    'stk',
                );
            }

            // Announce the parcel to both parties now that the fee is settled.
            // A SIBLING of the mirror above — it must fire even when there is no
            // till to mirror to. Gated on a fresh settlement + chargeable fee so
            // a fee-free parcel (announced at booking) is never notified twice.
            if ($parcel !== null && $settled && $parcel->hasChargeableFee()) {
                $parcel->sendBookingNotifications();
            }

            return;
        }

        // Settle the invoice (markPaid is idempotent) without a tenant scope.
        $invoice = $payment->invoice_id !== null
            ? Invoice::withoutGlobalScopes()->find($payment->invoice_id)
            : null;

        if ($invoice !== null) {
            $invoice->markPaid();
        }

        // A paying tenant is active. (Subscription payments only — a customer's
        // delivery fee must never resurrect a suspended tenant.)
        $provider = Provider::find($payment->provider_id);
        if ($provider !== null && $provider->status !== Provider::STATUS_ACTIVE) {
            $provider->forceFill(['status' => Provider::STATUS_ACTIVE])->save();
        }
    }

    /**
     * Flatten Daraja's CallbackMetadata.Item [{Name, Value}, ...] into a map.
     *
     * @param  array<string,mixed>  $callback
     * @return array<string,mixed>
     */
    protected function metadata(array $callback): array
    {
        $items = $callback['CallbackMetadata']['Item'] ?? [];
        $map = [];

        foreach ((array) $items as $item) {
            if (isset($item['Name'])) {
                $map[$item['Name']] = $item['Value'] ?? null;
            }
        }

        return $map;
    }

    /**
     * Daraja-shaped acknowledgement. Must be HTTP 200 or Daraja retries.
     */
    protected function ack(): JsonResponse
    {
        return response()->json([
            'ResultCode' => 0,
            'ResultDesc' => 'Accepted',
        ], 200);
    }
}
