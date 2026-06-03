<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProvider;
use Database\Factories\RiderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A last-mile courier employed/contracted by a provider (tenant).
 *
 * phone is stored as E.164 (e.g. +254712345678) — normalized on input
 * via the StoreRequest / UpdateRequest using propaganistas/laravel-phone.
 *
 * status: active | inactive
 */
class Rider extends Model
{
    /** @use HasFactory<RiderFactory> */
    use BelongsToProvider, HasFactory;

    protected $fillable = [
        'provider_id',
        'name',
        'phone',
        'status',
    ];
}
