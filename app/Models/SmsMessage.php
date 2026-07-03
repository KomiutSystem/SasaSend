<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProvider;
use Database\Factories\SmsMessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Persisted record of every SMS send attempt.
 *
 * Dual purpose:
 *   1. Audit log — full history of every message sent through the platform.
 *   2. Metering source — billing counts rows per provider_id + period.
 *
 * status values:  pending | sent | failed
 * dlr_status:     populated by PollSmsDlr command from the Advanta getdlr endpoint.
 *
 * phone numbers are E.164 (e.g. +254712345678).
 * cost is in minor units (integer) as reported by the gateway.
 */
class SmsMessage extends Model
{
    /** @use HasFactory<SmsMessageFactory> */
    use BelongsToProvider, HasFactory;

    protected $fillable = [
        'provider_id',
        'to',
        'body',
        'gateway_message_id',
        'status',
        'network_id',
        'cost',
        'dlr_status',
        'sent_at',
        'idempotency_key',
        'dlr_attempts',
    ];

    protected function casts(): array
    {
        return [
            'cost'         => 'integer',
            'sent_at'      => 'datetime',
            'dlr_attempts' => 'integer',
        ];
    }

    // -------------------------------------------------------------------------
    // Query scopes
    // -------------------------------------------------------------------------

    /**
     * Scope to messages that were sent but have no DLR yet (eligible for polling).
     *
     * Excludes messages older than 48h and those already polled 10+ times so we
     * stop re-polling stuck messages whose DLR will never arrive.
     */
    public function scopePendingDlr(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query
            ->where('status', 'sent')
            ->whereNotNull('gateway_message_id')
            ->whereNull('dlr_status')
            ->where('created_at', '>=', now()->subHours(48))
            ->where('dlr_attempts', '<', 10);
    }
}
