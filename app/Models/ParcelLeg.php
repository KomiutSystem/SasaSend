<?php

namespace App\Models;

use App\Enums\LegStatus;
use App\Enums\LegType;
use App\Models\Concerns\BelongsToProvider;
use Database\Factories\ParcelLegFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single routing leg within a parcel's journey.
 *
 * A parcel may have 1-N legs (e.g. rider -> matatu -> rider).
 * Each leg is ordered by `sequence` and tracks its own status independently.
 *
 * Multi-tenancy:  BelongsToProvider provides global-scope isolation + auto provider_id.
 *
 * @property int         $id
 * @property int         $provider_id
 * @property int         $parcel_id
 * @property int         $sequence
 * @property LegType     $leg_type
 * @property int|null    $from_pickup_point_id
 * @property int|null    $to_pickup_point_id
 * @property string      $from_label
 * @property string      $to_label
 * @property string|null $carrier_reference
 * @property LegStatus   $status
 */
class ParcelLeg extends Model
{
    /** @use HasFactory<ParcelLegFactory> */
    use BelongsToProvider, HasFactory;

    protected $fillable = [
        'provider_id',
        'parcel_id',
        'sequence',
        'leg_type',
        'from_pickup_point_id',
        'to_pickup_point_id',
        'from_label',
        'to_label',
        'carrier_reference',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'leg_type' => LegType::class,
            'status'   => LegStatus::class,
            'sequence' => 'integer',
        ];
    }

    // -------------------------------------------------------------------------
    // Relations
    // -------------------------------------------------------------------------

    /**
     * The parcel this leg belongs to.
     * NOTE: provider() is already declared on BelongsToProvider; do not re-declare it.
     */
    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    /** The originating pickup point (nullable — may be a door/address origin). */
    public function fromPickupPoint(): BelongsTo
    {
        return $this->belongsTo(PickupPoint::class, 'from_pickup_point_id');
    }

    /** The destination pickup point (nullable — may be a door/address destination). */
    public function toPickupPoint(): BelongsTo
    {
        return $this->belongsTo(PickupPoint::class, 'to_pickup_point_id');
    }

    // -------------------------------------------------------------------------
    // Status helpers
    // -------------------------------------------------------------------------

    /** Returns true when the leg can transition to $newStatus. */
    public function canTransitionTo(LegStatus $newStatus): bool
    {
        return $this->status->canTransitionTo($newStatus);
    }
}
