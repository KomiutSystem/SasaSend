<?php

namespace App\Models;

use Database\Factories\SubscriptionPlanFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Global (not tenant-scoped) subscription tier.
 *
 * monthly_price and overage_unit_price are INTEGER MINOR UNITS of `currency`
 * (e.g. cents). parcel_quota is the number of parcels included per period;
 * parcels beyond it are billed at overage_unit_price each.
 */
class SubscriptionPlan extends Model
{
    /** @use HasFactory<SubscriptionPlanFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'monthly_price',
        'currency',
        'parcel_quota',
        'overage_unit_price',
        'trial_days',
        'is_public',
    ];

    protected function casts(): array
    {
        return [
            'monthly_price' => 'integer',
            'parcel_quota' => 'integer',
            'overage_unit_price' => 'integer',
            'trial_days' => 'integer',
            'is_public' => 'boolean',
        ];
    }

    public function providers(): HasMany
    {
        return $this->hasMany(Provider::class);
    }

    /**
     * Plans that may be shown on the public self-service signup page.
     */
    public function scopePublic(Builder $query): Builder
    {
        return $query->where('is_public', true);
    }
}
