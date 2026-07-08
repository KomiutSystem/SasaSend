<?php

namespace App\Models;

use App\Enums\ParcelState;
use App\Models\Concerns\BelongsToProvider;
use App\Support\Sms\Sms;
use Database\Factories\ParcelFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Parcel extends Model
{
    /** @use HasFactory<ParcelFactory> */
    use BelongsToProvider, HasFactory, SoftDeletes;

    protected $fillable = [
        'provider_id',
        'tracking_code',
        'sender_name',
        'sender_phone',
        'recipient_name',
        'recipient_phone',
        'origin_pickup_point_id',
        'delivery_type',
        'destination_pickup_point_id',
        'destination_address',
        'declared_value',
        'delivery_fee',
        'payment_status',
        'payment_method',
        'payment_ref',
        'paid_at',
        'state',
        'current_holder_type',
        'current_holder_id',
        'assigned_rider_id',
        'delivery_token_hash',
    ];

    // Delivery-fee payment lifecycle.
    public const PAYMENT_UNPAID  = 'unpaid';
    public const PAYMENT_PENDING = 'pending'; // STK prompt sent, awaiting callback
    public const PAYMENT_PAID    = 'paid';

    /** How a delivery fee may be settled. */
    public const PAYMENT_METHODS = ['stk', 'till', 'cash'];

    /**
     * Smallest fee we treat as a real, collectable charge (KES 1 in minor
     * units). Below this a parcel is "fee-free" — there is no payment to wait
     * for, so its booking SMS goes out at creation instead of on settlement.
     */
    public const MIN_CHARGEABLE_FEE = 100;

    protected function casts(): array
    {
        return [
            'state'          => ParcelState::class,
            'declared_value' => 'integer',
            'delivery_fee'   => 'integer',
            'paid_at'        => 'datetime',
        ];
    }

    // -------------------------------------------------------------------------
    // Boot
    // -------------------------------------------------------------------------

    protected static function booted(): void
    {
        static::creating(function (Parcel $parcel): void {
            if (empty($parcel->tracking_code)) {
                $parcel->tracking_code = static::generateTrackingCode();
            }

            if (empty($parcel->state)) {
                $parcel->state = ParcelState::Created;
            }
        });
    }

    // -------------------------------------------------------------------------
    // Relations
    // -------------------------------------------------------------------------

    public function trackingEvents(): HasMany
    {
        return $this->hasMany(TrackingEvent::class)->orderBy('occurred_at');
    }

    public function originPickupPoint(): BelongsTo
    {
        // String reference avoids a hard dependency on the PickupPoint class at load time.
        return $this->belongsTo('App\Models\PickupPoint', 'origin_pickup_point_id');
    }

    public function destinationPickupPoint(): BelongsTo
    {
        return $this->belongsTo('App\Models\PickupPoint', 'destination_pickup_point_id');
    }

    public function currentHolder(): MorphTo
    {
        return $this->morphTo();
    }

    public function assignedRider(): BelongsTo
    {
        return $this->belongsTo(Rider::class, 'assigned_rider_id');
    }

    public function locationPings(): HasMany
    {
        return $this->hasMany(ParcelLocationPing::class)->orderBy('recorded_at');
    }

    public function latestLocationPing(): HasOne
    {
        return $this->hasOne(ParcelLocationPing::class)->latestOfMany('recorded_at');
    }

    // -------------------------------------------------------------------------
    // Live tracking
    // -------------------------------------------------------------------------

    /**
     * Live GPS tracking is only allowed while the parcel is actively out for
     * delivery. This gates both ping ingestion and public location exposure.
     */
    public function isLiveTrackable(): bool
    {
        return $this->state === ParcelState::OutForDelivery;
    }

    /**
     * Assign a rider for door delivery and issue a one-off capability token the
     * rider's PWA uses to post GPS pings (no login required).
     *
     * A FRESH token is always minted (rotating any previous one, e.g. on
     * reassignment). Only its sha256 hash is persisted; the plaintext is
     * returned here — this is the ONLY time it exists in cleartext.
     */
    public function assignRider(Rider $rider): string
    {
        $this->assigned_rider_id = $rider->id;

        $token = static::generateDeliveryToken();
        $this->delivery_token_hash = hash('sha256', $token);

        $this->save();

        return $token;
    }

    /**
     * Generate a fresh plaintext delivery token, looping until its hash is
     * unique. Returns the PLAINTEXT; callers store only its sha256 hash.
     */
    public static function generateDeliveryToken(): string
    {
        do {
            $token = Str::random(48);
        } while (
            static::withoutGlobalScopes()
                ->where('delivery_token_hash', hash('sha256', $token))
                ->exists()
        );

        return $token;
    }

    // -------------------------------------------------------------------------
    // State-machine helpers
    // -------------------------------------------------------------------------

    /**
     * Attempt a state transition.
     *
     * Idempotent: if the parcel is already in $to state, this is a no-op and
     * returns false (so callers can decide whether to write a tracking event).
     *
     * Throws a ValidationException (422) if the transition is illegal.
     *
     * @param  ParcelState  $to
     * @param  array<string,mixed>  $context
     * @return bool  true = transition happened, false = already in that state (no-op)
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function transitionTo(ParcelState $to, array $context = []): bool
    {
        $current = $this->state;

        // Idempotency: already in target state.
        if ($current === $to) {
            return false;
        }

        // Terminal states can never transition anywhere.
        if ($current->isTerminal()) {
            throw ValidationException::withMessages([
                'state' => "Parcel is in a terminal state ({$current->value}) and cannot be transitioned.",
            ]);
        }

        // Delivered is only reachable through confirmDelivery().
        if ($to === ParcelState::Delivered) {
            throw ValidationException::withMessages([
                'state' => 'Use confirmDelivery() to mark a parcel as delivered (OTP verification required).',
            ]);
        }

        if (! in_array($to, $current->allowedTransitions(), true)) {
            throw ValidationException::withMessages([
                'state' => "Cannot transition from '{$current->value}' to '{$to->value}'.",
            ]);
        }

        $this->state = $to;
        $this->save();

        $this->appendTrackingEvent('state_changed', array_merge([
            'from'  => $current->value,
            'to'    => $to->value,
        ], $context));

        return true;
    }

    /**
     * Confirm delivery after OTP verification.
     *
     * This is the ONLY way to reach the Delivered state. Called by the OTP
     * module after it has verified the code. Do NOT call from the state
     * machine's generic transitionTo().
     *
     * Idempotent: already-delivered parcels return false.
     *
     * @param  array<string,mixed>  $context
     * @return bool  true = transitioned, false = already delivered (no-op)
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function confirmDelivery(array $context = []): bool
    {
        $current = $this->state;

        // Idempotency.
        if ($current === ParcelState::Delivered) {
            return false;
        }

        if (! in_array($current, ParcelState::confirmableStates(), true)) {
            throw ValidationException::withMessages([
                'state' => "Parcel must be in 'ready_for_pickup' or 'out_for_delivery' to confirm delivery (current: {$current->value}).",
            ]);
        }

        $this->state = ParcelState::Delivered;
        // Revoke the rider capability token: once delivered the rider link must
        // die (the hash no longer resolves, so token lookups 404).
        $this->delivery_token_hash = null;
        $this->save();

        $this->appendTrackingEvent('state_changed', array_merge([
            'from'  => $current->value,
            'to'    => ParcelState::Delivered->value,
        ], $context));

        return true;
    }

    // -------------------------------------------------------------------------
    // Delivery-fee payment
    // -------------------------------------------------------------------------

    public function isPaid(): bool
    {
        return $this->payment_status === self::PAYMENT_PAID;
    }

    /**
     * Does this parcel carry a real delivery fee worth collecting? Independent
     * of paid state — used to decide WHEN the booking SMS fires: a chargeable
     * parcel is announced on settlement, a fee-free one at creation.
     */
    public function hasChargeableFee(): bool
    {
        return (int) $this->delivery_fee >= self::MIN_CHARGEABLE_FEE;
    }

    /**
     * Is there nothing left to pay? True for a fee-free parcel or one whose fee
     * is already settled. Gates the customer-facing milestone SMS (booking,
     * ready-for-pickup) so a parcel is never announced — nor a delivery code
     * referenced — before it is paid for.
     */
    public function isFeeSettled(): bool
    {
        return ! $this->hasChargeableFee() || $this->isPaid();
    }

    /**
     * Settle the delivery fee. Idempotent — a second settlement (e.g. a
     * duplicate Daraja callback) is a no-op. Also drops a 'payment' event on
     * the tracking timeline so both parties can see it.
     *
     * @param  string  $method  One of PAYMENT_METHODS (stk | till | cash).
     * @param  string|null  $ref  M-Pesa receipt / staff-entered transaction code.
     * @param  array<string,mixed>  $context  Extra tracking-event fields (actor_type, actor_id, note).
     */
    public function markFeePaid(string $method, ?string $ref = null, array $context = []): bool
    {
        $paidAt = now();

        // Atomic claim: settle ONLY if not already paid, in a single guarded
        // UPDATE. This is both the idempotency guard (a duplicate Daraja
        // callback) and a race guard (a double-clicked "record payment" or two
        // overlapping callbacks): exactly one caller sees affected-rows = 1, so
        // the fee is settled — and the customer notified — at most once.
        $claimed = static::withoutGlobalScopes()
            ->whereKey($this->getKey())
            ->where('payment_status', '!=', self::PAYMENT_PAID)
            ->update([
                'payment_status' => self::PAYMENT_PAID,
                'payment_method' => $method,
                'payment_ref'    => $ref,
                'paid_at'        => $paidAt,
                'updated_at'     => $paidAt,
            ]);

        if ($claimed === 0) {
            return false;
        }

        // Reflect the now-persisted state on this instance (kept clean, since
        // the row above is already written) so later reads see it as paid.
        $this->forceFill([
            'payment_status' => self::PAYMENT_PAID,
            'payment_method' => $method,
            'payment_ref'    => $ref,
            'paid_at'        => $paidAt,
        ])->syncOriginal();

        $this->appendTrackingEvent('payment', $context + [
            'note' => trim('Delivery fee paid via '.$method.($ref ? " ({$ref})" : '')),
        ]);

        return true;
    }

    // -------------------------------------------------------------------------
    // Tracking events
    // -------------------------------------------------------------------------

    /**
     * Append a tracking event record.
     *
     * @param  string  $type
     * @param  array<string,mixed>  $context  Extra fields: actor_type, actor_id, location, note
     */
    public function appendTrackingEvent(string $type, array $context = []): TrackingEvent
    {
        return $this->trackingEvents()->create([
            'provider_id'  => $this->provider_id,
            'type'         => $type,
            'actor_type'   => $context['actor_type'] ?? null,
            'actor_id'     => $context['actor_id'] ?? null,
            'location'     => $context['location'] ?? null,
            'note'         => $context['note'] ?? null,
            'occurred_at'  => $context['occurred_at'] ?? now(),
        ]);
    }

    // -------------------------------------------------------------------------
    // Names (for friendlier, personalised SMS — "Hi John, ...")
    // -------------------------------------------------------------------------

    /** The sender's first name, falling back to the full name. */
    public function senderFirstName(): string
    {
        $name = trim((string) $this->sender_name);

        return $name === '' ? '' : explode(' ', $name)[0];
    }

    /** The recipient's first name, falling back to the full name. */
    public function recipientFirstName(): string
    {
        $name = trim((string) $this->recipient_name);

        return $name === '' ? '' : explode(' ', $name)[0];
    }

    // -------------------------------------------------------------------------
    // Booking notifications
    // -------------------------------------------------------------------------

    /**
     * SMS the tracking code to BOTH the sender and the recipient, branded with
     * the courier's name, via the provider's own gateway credentials. The
     * recipient's message ALSO carries the one-time delivery code they'll hand
     * to the agent to confirm receipt — bundled here so the recipient gets one
     * message, not two (see OtpService::generate).
     *
     * Timing is deliberate: for a fee-bearing parcel this fires only once the
     * delivery fee is settled (STK / till / cash) — never at booking — so
     * customers are never told about a parcel before it is paid for. A fee-free
     * parcel has nothing to wait for, so it is announced at creation instead.
     *
     * Best-effort: an SMS/queue hiccup must never fail the operation that
     * triggered it, so failures are swallowed and logged. Queued (fire-and-forget).
     */
    public function sendBookingNotifications(): void
    {
        $code = $this->tracking_code;
        // White-label: SMS to the courier's customers carries the courier's brand.
        $brand     = $this->provider->brandName();
        $sender    = $this->senderFirstName();
        $recipient = $this->recipientFirstName();

        // Mint the delivery code up front. It goes ONLY into the recipient's
        // message — never the sender's: the whole proof-of-delivery guarantee is
        // that only the recipient holds the code that confirms receipt. Kept in
        // its own try so a code-generation hiccup can't lose the booking SMS,
        // and vice versa; if it fails, the recipient can still be sent a code
        // later via the resend endpoint.
        $deliveryCode = null;
        try {
            $deliveryCode = app(\App\Services\Otp\OtpService::class)->generate($this);
        } catch (\Throwable $e) {
            Log::warning('Delivery code generation at booking failed', [
                'tracking_code' => $this->tracking_code,
                'provider_id'   => $this->provider_id,
                'error'         => $e->getMessage(),
            ]);
        }

        // Keep the copy tight and within the GSM-7 alphabet (no em dash / fancy
        // punctuation) so it stays a single 160-char SMS segment rather than
        // tipping into 70-char UCS-2 segments. The sender's FIRST name (not full
        // name) is the ~10 chars that keeps this OTP-bearing message to one
        // segment; the recipient can see the full sender detail on the tracking
        // page (the tracking code is right here in the SMS).
        $recipientMessage = "Hi {$recipient}, {$sender} has sent you a parcel via {$brand}. "
            ."Track it with code {$code}.";
        $recipientMessage .= $deliveryCode !== null
            ? " Your delivery code is {$deliveryCode}. Give it to the agent to collect."
            : " We'll let you know once it's delivered.";

        try {
            // To the sender (the person who booked the parcel) — tracking only.
            Sms::queue(
                $this->provider,
                $this->sender_phone,
                "Hi {$sender}, your parcel to {$this->recipient_name} has been booked with {$brand}. "
                ."Tracking code: {$code}. Track it anytime; we'll confirm once it's delivered."
            );
            // To the recipient (the person it's coming to) — tracking + delivery code.
            Sms::queue($this->provider, $this->recipient_phone, $recipientMessage);
        } catch (\Throwable $e) {
            Log::warning('Parcel booking SMS dispatch failed', [
                'tracking_code' => $this->tracking_code,
                'provider_id'   => $this->provider_id,
                'error'         => $e->getMessage(),
            ]);
        }
    }

    /**
     * SMS the RECIPIENT ONLY that the parcel has reached the destination and is
     * ready to collect — the single mid-journey milestone notification.
     *
     * It REFERENCES the delivery code the recipient already received in the
     * booking SMS; it does NOT mint or re-print a code. Minting a fresh code
     * here would supersede the one the recipient is holding (verify() uses the
     * latest unconfirmed OTP), silently breaking confirmation; and only the
     * bcrypt hash is stored, so the original digits cannot be re-sent anyway.
     *
     * Best-effort: an SMS/queue hiccup must never fail the transition that
     * triggered it. Callers fire this only on a fresh transition to
     * ready_for_pickup AND only once the fee is settled (see ParcelController).
     */
    public function sendReadyForPickupNotification(): void
    {
        $brand     = $this->provider->brandName();
        $recipient = $this->recipientFirstName();
        $sender    = $this->senderFirstName();

        try {
            // Recipient only — the sender is not told about this milestone.
            // Tight, GSM-7, single-segment; no code digits (recipient has them).
            // Neutral wording that fits BOTH pickup-point and door delivery
            // ("arrived ... ready ... receive it"), since one status covers both.
            Sms::queue(
                $this->provider,
                $this->recipient_phone,
                "Hi {$recipient}, your parcel {$this->tracking_code} from {$sender} has arrived with {$brand} and is ready. "
                ."Show the delivery code you were sent to receive it."
            );
        } catch (\Throwable $e) {
            Log::warning('Parcel ready-for-pickup SMS dispatch failed', [
                'tracking_code' => $this->tracking_code,
                'provider_id'   => $this->provider_id,
                'error'         => $e->getMessage(),
            ]);
        }
    }

    // -------------------------------------------------------------------------
    // Tracking code generation
    // -------------------------------------------------------------------------

    public static function generateTrackingCode(): string
    {
        do {
            // Format: SS-XXXXXXXX (SS = SasaSend prefix, 8 uppercase alphanumeric chars)
            $code = 'SS-' . strtoupper(Str::random(8));
        } while (static::withoutGlobalScopes()->where('tracking_code', $code)->exists());

        return $code;
    }
}
