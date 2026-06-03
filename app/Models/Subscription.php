<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProvider;
use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tracks a provider's subscription to a plan for a billing period.
 *
 * status: active | cancelled | expired
 * period_start and period_end are date (Y-m-d) values.
 */
class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use BelongsToProvider, HasFactory;

    protected $fillable = [
        'provider_id',
        'subscription_plan_id',
        'period_start',
        'period_end',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end'   => 'date',
        ];
    }

    /**
     * The subscription plan for this subscription period.
     */
    public function subscriptionPlan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class);
    }
}
