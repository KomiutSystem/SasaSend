<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money RECEIVED by the courier from its customers via M-Pesa C2B — distinct
 * from Payment, which is the courier settling its SasaSend subscription.
 *
 * Rows are written by the public Daraja C2B confirmation callback, already
 * settled (no pending lifecycle). trans_id (M-Pesa TransID) is the
 * idempotency key. Amount is INTEGER MINOR UNITS.
 *
 * provider/till/branch are nullable: a confirmation for an unregistered till
 * is still recorded (money is never dropped) and reconciled later.
 */
class TillPayment extends Model
{
    use BelongsToProvider, HasFactory;

    protected $fillable = [
        'provider_id',
        'till_id',
        'branch_id',
        'trans_id',
        'business_short_code',
        'amount',
        'msisdn',
        'payer_name',
        'bill_ref',
        'paid_at',
        'raw',
    ];

    protected function casts(): array
    {
        return [
            'amount'  => 'integer',
            'paid_at' => 'datetime',
            'raw'     => 'array',
        ];
    }

    public function till(): BelongsTo
    {
        return $this->belongsTo(Till::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Mirror a settled parcel delivery-fee payment onto the till ledger so it
     * shows on the Payments page and rolls up to the branch manager's takings.
     *
     * Idempotent on trans_id (the M-Pesa receipt) — shared with any later C2B
     * confirmation of the same transaction, so the money is never double-counted.
     * Runs safely without a tenant context (provider_id is set explicitly).
     *
     * @param  string  $method  How it settled: 'stk' | 'till'.
     */
    public static function recordFromParcel(
        Parcel $parcel,
        Till $till,
        string $transId,
        int $amountMinor,
        ?string $msisdn,
        string $method,
    ): ?self {
        if ($transId === '' || self::withoutGlobalScopes()->where('trans_id', $transId)->exists()) {
            return null;
        }

        return self::create([
            'provider_id'         => $parcel->provider_id,
            'till_id'             => $till->id,
            'branch_id'           => $till->branch_id,
            'trans_id'            => $transId,
            'business_short_code' => $till->till_number,
            'amount'              => $amountMinor,
            'msisdn'              => $msisdn,
            'payer_name'          => $parcel->sender_name,
            'bill_ref'            => $parcel->tracking_code,
            'paid_at'             => now(),
            'raw'                 => ['source' => 'parcel_'.$method, 'parcel' => $parcel->tracking_code],
        ]);
    }

    public function scopeForBranch(Builder $query, int $branchId): Builder
    {
        return $query->where('branch_id', $branchId);
    }
}
