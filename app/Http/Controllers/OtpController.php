<?php

namespace App\Http\Controllers;

use App\Enums\ParcelState;
use App\Http\Requests\Otp\ConfirmDeliveryRequest;
use App\Http\Resources\DeliveryOtpResource;
use App\Http\Resources\ParcelResource;
use App\Models\Parcel;
use App\Policies\DeliveryOtpPolicy;
use App\Services\Otp\OtpService;
use App\Support\Sms\Sms;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * OTP-related endpoints for parcel delivery confirmation.
 *
 * POST /parcels/{code}/otp     — issue a new OTP (allowed when ReadyForPickup | OutForDelivery)
 * POST /parcels/{code}/confirm — verify the submitted OTP code and confirm delivery
 *
 * Authorization is performed against the DeliveryOtpPolicy, which enforces:
 *   - Same provider (tenant isolation)
 *   - Roles: provider-admin | agent | rider
 *   - super-admin bypasses via the before() hook
 */
class OtpController extends Controller
{
    public function __construct(
        private readonly OtpService $otpService,
    ) {}

    // -------------------------------------------------------------------------
    // POST /parcels/{code}/otp
    // -------------------------------------------------------------------------

    /**
     * Issue a new OTP for the parcel and SMS it to the recipient.
     *
     * Pre-conditions:
     *   - Parcel must be in ReadyForPickup or OutForDelivery state.
     *   - Caller must be authorized (provider-admin, agent, or rider of the same tenant).
     *
     * Re-calling this endpoint re-sends the code (creates a fresh OTP row, old ones
     * are superseded). This supports "resend" scenarios without a separate endpoint.
     *
     * @throws ValidationException  If the parcel is in an ineligible state.
     */
    public function issue(Request $request, string $code): JsonResponse
    {
        $parcel = $this->findByCode($code);

        $this->authorizeWithPolicy('issueOtp', $parcel);

        // Only allow issuing OTPs for parcels in confirmable states.
        if (! in_array($parcel->state, ParcelState::confirmableStates(), true)) {
            throw ValidationException::withMessages([
                'state' => "Cannot issue OTP: parcel must be in 'ready_for_pickup' or 'out_for_delivery' (current: {$parcel->state->value}).",
            ]);
        }

        $otp = $this->otpService->issue($parcel);

        return (new DeliveryOtpResource($otp))
            ->response()
            ->setStatusCode(201);
    }

    // -------------------------------------------------------------------------
    // POST /parcels/{code}/confirm
    // -------------------------------------------------------------------------

    /**
     * Verify the submitted OTP code and, on success, confirm delivery.
     *
     * Pre-conditions:
     *   - Parcel must have an active (non-expired, non-confirmed) OTP.
     *   - The submitted `code` must match the stored hash.
     *   - Attempt limit must not be exceeded.
     *
     * On success:
     *   - DeliveryOtp.confirmed_at is stamped.
     *   - Parcel transitions to Delivered via confirmDelivery().
     *   - A tracking event is appended.
     *   - Returns 200 with the updated parcel.
     *
     * @throws ValidationException  For expired, wrong, or over-attempted codes.
     */
    public function confirm(ConfirmDeliveryRequest $request, string $code): JsonResponse
    {
        $parcel = $this->findByCode($code);

        $this->authorizeWithPolicy('confirm', $parcel);

        // verify() throws 422 on any failure; stamps confirmed_at on success.
        $otp = $this->otpService->verify($parcel, $request->validated('code'));

        // Transition the parcel to Delivered. Pass OTP context for the tracking event.
        $parcel->confirmDelivery([
            'otp'        => true,
            'otp_id'     => $otp->id,
            'actor_type' => get_class($request->user()),
            'actor_id'   => $request->user()->id,
            'note'       => 'Delivery confirmed via OTP.',
        ]);

        // The second (and final) customer notification: parcel delivered.
        $this->sendDeliveredNotifications($parcel);

        return response()->json([
            'message' => 'Delivery confirmed.',
            'data'    => new ParcelResource($parcel->fresh()),
        ]);
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    private function findByCode(string $code): Parcel
    {
        return Parcel::where('tracking_code', $code)->firstOrFail();
    }

    /**
     * SMS both parties that the parcel has been delivered — the closing
     * notification of the journey. Best-effort: a gateway hiccup must never
     * fail the confirmation that already succeeded.
     */
    private function sendDeliveredNotifications(Parcel $parcel): void
    {
        $code      = $parcel->tracking_code;
        $brand     = $parcel->provider->brandName();
        $sender    = $parcel->senderFirstName();
        $recipient = $parcel->recipientFirstName();

        try {
            Sms::queue(
                $parcel->provider,
                $parcel->sender_phone,
                "Hi {$sender}, your parcel {$code} has been delivered to {$parcel->recipient_name}. Thank you for using {$brand}.",
            );
            Sms::queue(
                $parcel->provider,
                $parcel->recipient_phone,
                "Hi {$recipient}, your parcel {$code} from {$parcel->sender_name} has been delivered. Thank you for choosing {$brand}.",
            );
        } catch (\Throwable $e) {
            Log::warning('Delivered notification SMS dispatch failed', [
                'tracking_code' => $code,
                'provider_id'   => $parcel->provider_id,
                'error'         => $e->getMessage(),
            ]);
        }
    }

    /**
     * Authorize an OTP ability against the DeliveryOtpPolicy explicitly.
     *
     * The DeliveryOtpPolicy is keyed to OTP actions on a Parcel, but Parcel's
     * auto-discovered policy is ParcelPolicy, so we resolve and run the
     * DeliveryOtpPolicy directly rather than via the model-policy convention.
     */
    private function authorizeWithPolicy(string $ability, Parcel $parcel): void
    {
        $user   = request()->user();
        $policy = app(DeliveryOtpPolicy::class);

        if (method_exists($policy, 'before')) {
            $result = $policy->before($user, $ability);
            if ($result === true) {
                return;
            }
        }

        if (! $policy->{$ability}($user, $parcel)) {
            throw new \Illuminate\Auth\Access\AuthorizationException('This action is unauthorized.');
        }
    }
}
