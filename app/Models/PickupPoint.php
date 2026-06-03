<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProvider;
use Database\Factories\PickupPointFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A physical location where parcels are dropped off or collected.
 *
 * Multi-tenancy: BelongsToProvider auto-scopes all queries to the current
 * provider and auto-sets provider_id on create.
 *
 * @property int         $id
 * @property int         $provider_id
 * @property string      $name
 * @property string      $country       ISO-3166 alpha-2
 * @property string|null $region        county / region / state
 * @property string      $town
 * @property string      $address
 * @property float|null  $lat
 * @property float|null  $lng
 * @property string|null $contact_phone E.164
 * @property string|null $operating_hours
 * @property string      $status        active | inactive
 */
class PickupPoint extends Model
{
    /** @use HasFactory<PickupPointFactory> */
    use BelongsToProvider, HasFactory;

    protected $fillable = [
        'provider_id',
        'name',
        'country',
        'region',
        'town',
        'address',
        'lat',
        'lng',
        'contact_phone',
        'operating_hours',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'lat' => 'float',
            'lng' => 'float',
        ];
    }
}
