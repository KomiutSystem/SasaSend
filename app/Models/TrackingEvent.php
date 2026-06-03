<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Append-only chain-of-custody record for a parcel.
 *
 * Every state transition (and any other notable event) appends one row here.
 * Records are never updated or deleted in normal operation.
 */
class TrackingEvent extends Model
{
    use BelongsToProvider;

    protected $fillable = [
        'provider_id',
        'parcel_id',
        'type',
        'actor_type',
        'actor_id',
        'location',
        'note',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
        ];
    }

    // -------------------------------------------------------------------------
    // Relations
    // -------------------------------------------------------------------------

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    public function actor(): MorphTo
    {
        return $this->morphTo();
    }
}
