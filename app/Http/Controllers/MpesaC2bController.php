<?php

namespace App\Http\Controllers;

use App\Models\Till;
use App\Models\TillPayment;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Public Daraja C2B endpoints — customers paying a branch till.
 *
 * Both endpoints are PUBLIC (no auth, no CSRF; /api routes) and must always
 * return Daraja-shaped acks. All tills sit under one store shortcode; the
 * confirmation's BusinessShortCode is the till the customer actually paid,
 * which routes the money to a branch (and tenant).
 *
 * Confirmation is IDEMPOTENT on TransID — Daraja retries on non-200s and
 * can double-post; a replayed TransID changes nothing.
 *
 * A payment to an unregistered till is still recorded (provider/till/branch
 * null) — money is never dropped; it surfaces for reconciliation later.
 */
class MpesaC2bController extends Controller
{
    /**
     * POST /api/payments/validation
     *
     * Daraja asks whether to complete the transaction (only when validation
     * is enabled on the shortcode). We accept everything by default — a
     * legit customer's money should never bounce because a manager hasn't
     * registered the till yet. Unknown tills are logged.
     */
    public function validation(Request $request): JsonResponse
    {
        $tillNumber = (string) $request->input('BusinessShortCode', '');

        $known = Till::withoutGlobalScopes()
            ->where('till_number', $tillNumber)
            ->where('status', Till::STATUS_ACTIVE)
            ->exists();

        if (! $known) {
            Log::info('C2B validation for unregistered till', [
                'till'     => $tillNumber,
                'trans_id' => $request->input('TransID'),
            ]);
        }

        return response()->json([
            'ResultCode' => 0,
            'ResultDesc' => 'Accepted',
        ]);
    }

    /**
     * POST /api/payments/confirmation
     *
     * The settled transaction. Record it, route it to till → branch → tenant.
     */
    public function confirmation(Request $request): JsonResponse
    {
        $transId = (string) $request->input('TransID', '');

        if ($transId === '') {
            return $this->ack();
        }

        // Idempotency: Daraja retries; a known TransID is a no-op.
        if (TillPayment::withoutGlobalScopes()->where('trans_id', $transId)->exists()) {
            return $this->ack();
        }

        $tillNumber = (string) $request->input('BusinessShortCode', '');

        /** @var Till|null $till */
        $till = Till::withoutGlobalScopes()
            ->where('till_number', $tillNumber)
            ->first();

        if ($till === null) {
            Log::warning('C2B confirmation for unregistered till — stored unmatched', [
                'till' => $tillNumber, 'trans_id' => $transId,
            ]);
        }

        TillPayment::create([
            'provider_id'         => $till?->provider_id,
            'till_id'             => $till?->id,
            'branch_id'           => $till?->branch_id,
            'trans_id'            => $transId,
            'business_short_code' => $tillNumber,
            'amount'              => $this->toMinorUnits((string) $request->input('TransAmount', '0')),
            'msisdn'              => $request->input('MSISDN'),
            'payer_name'          => trim(implode(' ', array_filter([
                $request->input('FirstName'),
                $request->input('MiddleName'),
                $request->input('LastName'),
            ]))) ?: null,
            'bill_ref'            => $request->input('BillRefNumber') ?: null,
            'paid_at'             => $this->parseTransTime((string) $request->input('TransTime', '')),
            'raw'                 => $request->all(),
        ]);

        return $this->ack();
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Daraja sends TransAmount as a decimal KES string ("100.00");
     * we store integer minor units like everywhere else.
     */
    private function toMinorUnits(string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    /**
     * TransTime is YmdHis in Nairobi time (e.g. "20260702094500").
     */
    private function parseTransTime(string $transTime): ?Carbon
    {
        if (! preg_match('/^\d{14}$/', $transTime)) {
            return now();
        }

        try {
            return Carbon::createFromFormat('YmdHis', $transTime, 'Africa/Nairobi');
        } catch (\Throwable) {
            return now();
        }
    }

    /**
     * Daraja-shaped acknowledgement. Must be HTTP 200 or Daraja retries.
     */
    private function ack(): JsonResponse
    {
        return response()->json([
            'ResultCode' => 0,
            'ResultDesc' => 'Success',
        ]);
    }
}
