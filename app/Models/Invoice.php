<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProvider;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Monthly invoice that SasaSend raises against a provider.
 *
 * All monetary columns (subscription_amount, overage_amount, total) are stored
 * as INTEGER MINOR UNITS in the provider plan's currency (no floats).
 *
 * Status lifecycle: draft -> issued -> paid | void
 *
 * @property int    $id
 * @property int    $provider_id
 * @property string $period               YYYY-MM
 * @property int    $subscription_amount  minor units
 * @property int    $overage_amount       minor units
 * @property int    $total                minor units
 * @property string $currency             ISO-4217
 * @property string $status               draft|issued|paid|void
 */
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use BelongsToProvider;
    use HasFactory;

    protected $fillable = [
        'provider_id',
        'period',
        'subscription_amount',
        'overage_amount',
        'total',
        'currency',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'subscription_amount' => 'integer',
            'overage_amount'      => 'integer',
            'total'               => 'integer',
        ];
    }
}
