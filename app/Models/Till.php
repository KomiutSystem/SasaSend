<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An M-Pesa till number attached to a branch. All of a courier's tills sit
 * under one Daraja store shortcode; a C2B confirmation's BusinessShortCode
 * is the till the customer actually paid, which routes it to a branch.
 *
 * Tenant-scoped (BelongsToProvider). till_number is globally unique — the
 * unauthenticated C2B callback resolves the tenant from it alone.
 */
class Till extends Model
{
    use BelongsToProvider, HasFactory;

    public const STATUS_ACTIVE   = 'active';
    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'provider_id',
        'branch_id',
        'name',
        'till_number',
        'store_number',
        'status',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(TillPayment::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }
}
