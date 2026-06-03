<?php

namespace App\Models;

use App\Enums\ParcelState;
use App\Models\Concerns\BelongsToProvider;
use Database\Factories\ParcelFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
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
        'state',
        'current_holder_type',
        'current_holder_id',
        'assigned_rider_id',
        'delivery_token',
    ];

    protected function casts(): array
    {
        return [
            'state'          => ParcelState::class,
            'declared_value' => 'integer',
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
     * rider's PWA uses to post GPS pings (no login required). Returns the token.
     */
    public function assignRider(Rider $rider): string
    {
        $this->assigned_rider_id = $rider->id;

        if (empty($this->delivery_token)) {
            $this->delivery_token = static::generateDeliveryToken();
        }

        $this->save();

        return $this->delivery_token;
    }

    public static function generateDeliveryToken(): string
    {
        do {
            $token = Str::random(48);
        } while (static::withoutGlobalScopes()->where('delivery_token', $token)->exists());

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
        $this->save();

        $this->appendTrackingEvent('state_changed', array_merge([
            'from'  => $current->value,
            'to'    => ParcelState::Delivered->value,
        ], $context));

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
