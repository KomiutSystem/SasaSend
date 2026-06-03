<?php

namespace Tests\Fixtures;

use App\Models\Concerns\BelongsToProvider;
use Illuminate\Database\Eloquent\Model;

/**
 * Test-only model exercising the BelongsToProvider trait against an ad-hoc
 * `tenant_things` table created inside the foundation smoke test.
 */
class TenantThing extends Model
{
    use BelongsToProvider;

    protected $table = 'tenant_things';

    protected $fillable = ['name', 'provider_id'];
}
