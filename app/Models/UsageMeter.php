<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProvider;
use Database\Factories\UsageMeterFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Monthly usage snapshot for a provider.
 *
 * Written by GenerateInvoices command; counts parcels and sms_messages created
 * in the given period (YYYY-MM) for this provider.
 *
 * All counts are non-negative integers.
 *
 * @property int    $id
 * @property int    $provider_id
 * @property string $period       YYYY-MM
 * @property int    $parcels_count
 * @property int    $sms_count
 */
class UsageMeter extends Model
{
    /** @use HasFactory<UsageMeterFactory> */
    use BelongsToProvider;
    use HasFactory;

    protected $fillable = [
        'provider_id',
        'period',
        'parcels_count',
        'sms_count',
    ];

    protected function casts(): array
    {
        return [
            'parcels_count' => 'integer',
            'sms_count'     => 'integer',
        ];
    }
}
