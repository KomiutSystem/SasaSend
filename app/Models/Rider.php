<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProvider;
use Database\Factories\RiderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A last-mile courier employed/contracted by a provider (tenant).
 *
 * phone is stored as E.164 (e.g. +254712345678) — normalized on input
 * via the StoreRequest / UpdateRequest using propaganistas/laravel-phone.
 *
 * status: active | inactive
 *
 * user_id links to the staff User (rider-role login account) this rider was
 * hired as. Nullable: a rider may exist without a login account.
 */
class Rider extends Model
{
    /** @use HasFactory<RiderFactory> */
    use BelongsToProvider, HasFactory;

    protected $fillable = [
        'provider_id',
        'user_id',
        'name',
        'phone',
        'status',
    ];

    /** The staff login account this rider belongs to (if any). */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
