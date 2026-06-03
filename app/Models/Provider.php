<?php

namespace App\Models;

use Database\Factories\ProviderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The tenant root. This model is NOT scoped by BelongsToProvider (it has no
 * provider_id of its own). Provider management is a super-admin concern.
 *
 * Money is stored in integer minor units (handled on SubscriptionPlan, etc.).
 * country = ISO-3166 alpha-2, currency = ISO-4217.
 */
class Provider extends Model
{
    /** @use HasFactory<ProviderFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'country',
        'currency',
        'status',
        'subscription_plan_id',
        'sms_shortcode',
        'sms_partner_id',
        'sms_apikey',
        'sms_sender',
    ];

    protected $hidden = [
        'sms_apikey',
    ];

    protected function casts(): array
    {
        return [
            'sms_apikey' => 'encrypted',
        ];
    }

    public function subscriptionPlan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * The per-provider SMS gateway credentials, in the shape the SmsGateway
     * contract expects: ['partnerID', 'apikey', 'shortcode'].
     *
     * @return array{partnerID: ?string, apikey: ?string, shortcode: ?string, sender: ?string}
     */
    public function smsCredentials(): array
    {
        return [
            'partnerID' => $this->sms_partner_id,
            'apikey' => $this->sms_apikey,
            'shortcode' => $this->sms_shortcode,
            'sender' => $this->sms_sender,
        ];
    }
}
