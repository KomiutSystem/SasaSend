<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProvider;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Monthly invoice that SasaSend raises against a provider.
 *
 * All monetary columns (subscription_amount, overage_amount, total) are stored
 * as INTEGER MINOR UNITS in the provider plan's currency (no floats).
 *
 * Status lifecycle: draft -> issued -> paid | void
 *
 * @property int    $id
 * @property int    $provider_id
 * @property string $period               YYYY-MM
 * @property int    $subscription_amount  minor units
 * @property int    $overage_amount       minor units
 * @property int    $total                minor units
 * @property string $currency             ISO-4217
 * @property string    $status            draft|issued|paid|void
 * @property ?\Illuminate\Support\Carbon $paid_at
 */
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use BelongsToProvider;
    use HasFactory;

    public const STATUS_DRAFT  = 'draft';
    public const STATUS_ISSUED = 'issued';
    public const STATUS_PAID   = 'paid';
    public const STATUS_VOID   = 'void';

    protected $fillable = [
        'provider_id',
        'period',
        'subscription_amount',
        'overage_amount',
        'total',
        'currency',
        'status',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'subscription_amount' => 'integer',
            'overage_amount'      => 'integer',
            'total'               => 'integer',
            'paid_at'             => 'datetime',
        ];
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    /**
     * Mark this invoice settled. Idempotent: a paid invoice stays paid and its
     * original paid_at is preserved (so a duplicate gateway callback is safe).
     */
    public function markPaid(?\Illuminate\Support\Carbon $at = null): bool
    {
        if ($this->isPaid()) {
            return false;
        }

        $this->forceFill([
            'status'  => self::STATUS_PAID,
            'paid_at' => $at ?? now(),
        ])->save();

        return true;
    }

    /**
     * Payments (e.g. M-Pesa STK-push attempts) recorded against this invoice.
     * String class reference keeps the payment module an optional dependency.
     */
    public function payments(): HasMany
    {
        return $this->hasMany('App\Models\Payment');
    }
}
