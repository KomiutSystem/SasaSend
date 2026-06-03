<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single GPS breadcrumb posted by a rider while a parcel is out for delivery.
 *
 * Tenant-scoped via BelongsToProvider. Created from a tokenized (login-less)
 * rider context, so provider_id is set explicitly from the parent parcel
 * rather than relying on the CurrentProvider auto-fill.
 */
class ParcelLocationPing extends Model
{
    use BelongsToProvider;

    protected $fillable = [
        'provider_id',
        'parcel_id',
        'rider_id',
        'lat',
        'lng',
        'accuracy',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'lat'         => 'float',
            'lng'         => 'float',
            'accuracy'    => 'float',
            'recorded_at' => 'datetime',
        ];
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class);
    }
}
