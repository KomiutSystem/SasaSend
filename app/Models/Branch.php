<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A courier's operational unit — a route, station, or office
 * (e.g. "Githurai 45", "Nairobi–Ruiru"). Managers are pinned to a branch;
 * M-Pesa tills belong to a branch.
 *
 * Tenant-scoped (BelongsToProvider).
 */
class Branch extends Model
{
    use BelongsToProvider, HasFactory;

    public const STATUS_ACTIVE   = 'active';
    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'provider_id',
        'name',
        'code',
        'status',
    ];

    public function tills(): HasMany
    {
        return $this->hasMany(Till::class);
    }

    /**
     * Staff assigned to this branch (managers, agents, riders).
     */
    public function staff(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function tillPayments(): HasMany
    {
        return $this->hasMany(TillPayment::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }
}
