<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single payment attempt against an Invoice, via a gateway (M-Pesa STK push).
 *
 * Tenant-scoped (BelongsToProvider): provider_id is auto-filled from the
 * CurrentProvider when created inside a tenant request. The callback handler,
 * which runs without an auth context, looks rows up with global scopes removed.
 *
 * Money (amount) is stored in INTEGER MINOR UNITS, matching Invoice.
 *
 * status lifecycle: pending -> success | failed
 *   - pending : STK push accepted; awaiting the Daraja callback.
 *   - success : callback confirmed payment (ResultCode 0).
 *   - failed  : push rejected, or callback returned a non-zero ResultCode.
 */
class Payment extends Model
{
    use BelongsToProvider;

    public const STATUS_PENDING = 'pending';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED  = 'failed';

    protected $fillable = [
        'provider_id',
        'invoice_id',
        'parcel_id',
        'till_id',
        'amount',
        'currency',
        'phone',
        'gateway',
        'status',
        'gateway_ref',
        'merchant_request_id',
        'mpesa_receipt',
        'raw',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'raw'    => 'array',
        ];
    }

    public function isSuccessful(): bool
    {
        return $this->status === self::STATUS_SUCCESS;
    }

    /**
     * The invoice this payment settles (nullable for non-invoice payments).
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * The parcel whose delivery fee this payment settles (nullable for
     * invoice/subscription payments). Exactly one of invoice/parcel is set.
     */
    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    /**
     * The branch till an STK parcel payment was pushed to (nullable).
     */
    public function till(): BelongsTo
    {
        return $this->belongsTo(Till::class);
    }

    // -------------------------------------------------------------------------
    // Query scopes
    // -------------------------------------------------------------------------

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeSuccessful(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_SUCCESS);
    }
}
