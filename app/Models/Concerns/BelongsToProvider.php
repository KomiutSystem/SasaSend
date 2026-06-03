<?php

namespace App\Models\Concerns;

use App\Models\Provider;
use App\Support\CurrentProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Scope;

/**
 * Row-level multi-tenancy for tenant-owned models.
 *
 * Apply to any model whose table carries a `provider_id` column. It:
 *   1. Adds a global scope that filters every query to the CurrentProvider id.
 *      When no provider is bound (super-admin / console), the filter is skipped.
 *   2. Auto-fills `provider_id` on create from the CurrentProvider id (only when
 *      a provider is bound and the attribute was not explicitly set).
 *   3. Exposes a provider() relation.
 *
 * Usage in a model:
 *
 *     use App\Models\Concerns\BelongsToProvider;
 *
 *     class PickupPoint extends Model
 *     {
 *         use BelongsToProvider;
 *     }
 *
 * The migration for that model MUST add:
 *
 *     $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
 *     $table->index('provider_id');
 */
trait BelongsToProvider
{
    public static function bootBelongsToProvider(): void
    {
        static::addGlobalScope(new class implements Scope
        {
            public function apply(Builder $builder, Model $model): void
            {
                $current = app(CurrentProvider::class);

                // No bound provider => super-admin / console: do not scope.
                if ($current->id() === null) {
                    return;
                }

                $builder->where(
                    $model->getTable().'.provider_id',
                    $current->id()
                );
            }
        });

        static::creating(function (Model $model): void {
            if ($model->getAttribute('provider_id') !== null) {
                return;
            }

            $providerId = app(CurrentProvider::class)->id();

            if ($providerId !== null) {
                $model->setAttribute('provider_id', $providerId);
            }
        });
    }

    /**
     * The provider (tenant) that owns this record.
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }
}
