<?php

namespace App\Http\Controllers;

use App\Models\Parcel;
use App\Models\Payment;
use App\Models\Till;
use App\Models\TillPayment;
use App\Services\Payment\PaymentGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Propaganistas\LaravelPhone\PhoneNumber;
use Throwable;

/**
 * Delivery-fee payments for a parcel. Three settlement methods:
 *
 *   stk  — the app sends an M-Pesa STK prompt to the payer's phone; the
 *          Daraja callback settles it (POST /parcels/{code}/pay/stk).
 *   till — the customer paid a branch till themselves (Buy Goods); staff
 *          record it with the M-Pesa code from the payer's confirmation SMS.
 *   cash — rare walk-up cash; staff record it directly.
 *
 * Manual methods share POST /parcels/{code}/pay/record.
 *
 * Authorization: any operational role (provider-admin/manager/agent/rider)
 * on the parcel — the same people who move parcels take the money for them.
 * Riders matter here: door-delivery COD is collected at the doorstep.
 */
class ParcelPaymentController extends Controller
{
    public function __construct(
        protected PaymentGateway $gateway,
    ) {}

    /**
     * POST /api/parcels/{code}/pay/stk
     *
     * Send an M-Pesa prompt for the parcel's delivery fee. Defaults to the
     * sender's phone; pass phone to charge someone else (e.g. the recipient
     * for pay-on-delivery). Money lands on the selected branch till.
     */
    public function stk(Request $request, string $code): JsonResponse
    {
        $parcel = Parcel::where('tracking_code', $code)->firstOrFail();
        $this->authorize('view', $parcel);

        if ($parcel->isPaid()) {
            throw ValidationException::withMessages([
                'payment' => 'The delivery fee for this parcel has already been paid.',
            ]);
        }

        if (! $parcel->hasChargeableFee()) {
            throw ValidationException::withMessages([
                'delivery_fee' => 'This parcel has no delivery fee set — edit the parcel to add one.',
            ]);
        }

        $validated = $request->validate([
            'phone'   => ['sometimes', 'nullable', 'string', 'phone:KE'],
            'till_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        $phone = $this->normalizePhone($validated['phone'] ?? $parcel->sender_phone);

        // Money lands on a branch till (Buy Goods PartyB). Tenant-scoped
        // lookup; falls back to the org shortcode when no till is chosen.
        $till = isset($validated['till_id']) && $validated['till_id'] !== null
            ? Till::active()->findOrFail($validated['till_id'])
            : Till::active()->first();

        $payment = Payment::create([
            'parcel_id' => $parcel->id,
            'till_id'   => $till?->id, // so the callback can mirror it to the till ledger
            'amount'    => (int) $parcel->delivery_fee,
            'currency'  => 'KES',
            'phone'     => $phone,
            'gateway'   => $this->gateway->name(),
            'status'    => Payment::STATUS_PENDING,
        ]);

        $result = $this->gateway->initiateStkPush(
            phone: $phone,
            amountMinor: (int) $parcel->delivery_fee,
            currency: 'KES',
            accountReference: $parcel->tracking_code,
            description: 'Delivery fee '.$parcel->tracking_code,
            partyB: $till?->till_number,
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

        $parcel->forceFill(['payment_status' => Parcel::PAYMENT_PENDING])->save();

        // 202 Accepted: the prompt is on the payer's phone; the Daraja
        // callback settles the parcel.
        return response()->json([
            'message'        => 'M-Pesa prompt sent to '.$phone.'. Awaiting confirmation.',
            'payment_status' => Parcel::PAYMENT_PENDING,
        ], 202);
    }

    /**
     * POST /api/parcels/{code}/pay/record
     *
     * Staff record an out-of-band settlement: a till (Buy Goods) payment the
     * customer already made, or cash. Till payments should carry the M-Pesa
     * transaction code from the payer's confirmation SMS.
     */
    public function record(Request $request, string $code): JsonResponse
    {
        $parcel = Parcel::where('tracking_code', $code)->firstOrFail();
        $this->authorize('view', $parcel);

        if ($parcel->isPaid()) {
            throw ValidationException::withMessages([
                'payment' => 'The delivery fee for this parcel has already been paid.',
            ]);
        }

        $validated = $request->validate([
            'method'  => ['required', 'string', 'in:till,cash'],
            'ref'     => ['required_if:method,till', 'nullable', 'string', 'max:30'],
            'till_id' => ['sometimes', 'nullable', 'integer'],
        ], [
            'ref.required_if' => 'Enter the M-Pesa transaction code from the payment confirmation SMS.',
        ]);

        $settled = $parcel->markFeePaid($validated['method'], $validated['ref'] ?? null, [
            'actor_type' => 'user',
            'actor_id'   => $request->user()->id,
        ]);

        // A till (Buy Goods) payment is real money on a branch till, so mirror
        // it onto the till ledger — same as an STK payment — so it appears on
        // the Payments page and rolls up to that branch's manager. Cash is not
        // till money, so it stays on the parcel only.
        if ($validated['method'] === 'till') {
            $till = $this->resolveTill($request, $validated['till_id'] ?? null);

            if ($till !== null) {
                TillPayment::recordFromParcel(
                    $parcel,
                    $till,
                    (string) $validated['ref'],
                    (int) $parcel->delivery_fee,
                    $parcel->sender_phone,
                    'till',
                );
            }
        }

        // Now that the fee is settled, announce the parcel to both parties.
        // Gated on a fresh settlement AND a chargeable fee so a fee-free parcel
        // (already announced at booking) is never notified twice.
        if ($settled && $parcel->hasChargeableFee()) {
            $parcel->sendBookingNotifications();
        }

        return response()->json([
            'message'        => 'Payment recorded.',
            'payment_status' => Parcel::PAYMENT_PAID,
        ]);
    }

    /**
     * Which till a manual payment landed on: an explicit choice, else the
     * recording staff member's own branch till, else any active till.
     */
    protected function resolveTill(Request $request, ?int $tillId): ?Till
    {
        if ($tillId !== null) {
            return Till::active()->find($tillId);
        }

        $branchId = $request->user()->branch_id;

        return $branchId !== null
            ? Till::active()->where('branch_id', $branchId)->first() ?? Till::active()->first()
            : Till::active()->first();
    }

    /**
     * Normalize to Daraja MSISDN form (2547XXXXXXXX, no '+').
     */
    protected function normalizePhone(?string $raw): string
    {
        if ($raw === null || trim($raw) === '') {
            throw ValidationException::withMessages([
                'phone' => 'No payer phone number available.',
            ]);
        }

        try {
            return ltrim((new PhoneNumber($raw, 'KE'))->formatE164(), '+');
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'phone' => 'The phone number is not a valid Kenyan mobile number.',
            ]);
        }
    }
}
