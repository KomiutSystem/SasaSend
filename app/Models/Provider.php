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
        'subdomain',
        'custom_domain',
        'display_name',
        'logo_url',
        'brand_color',
        'theme',
        'support_phone',
        'custom_domain_verified_at',
        'custom_domain_verification_token',
        'billing_phone',
    ];

    protected $hidden = [
        'sms_apikey',
        'custom_domain_verification_token',
    ];

    protected function casts(): array
    {
        return [
            'sms_apikey' => 'encrypted',
            'theme' => 'array',
            'custom_domain_verified_at' => 'datetime',
        ];
    }

    // -------------------------------------------------------------------------
    // Status lifecycle
    // -------------------------------------------------------------------------

    /** Paid and in good standing. */
    public const STATUS_ACTIVE = 'active';

    /** A due invoice is unpaid (renewal failed) — grace period. */
    public const STATUS_PAST_DUE = 'past_due';

    /** Access cut off after past_due was never resolved. */
    public const STATUS_SUSPENDED = 'suspended';

    /** Tenant closed their account. */
    public const STATUS_CANCELLED = 'cancelled';

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * True when the tenant may use the platform (active).
     */
    public function hasPlatformAccess(): bool
    {
        return $this->isActive();
    }

    public function customDomainVerified(): bool
    {
        return $this->custom_domain_verified_at !== null;
    }

    /**
     * The customer-facing brand name for this tenant — what their parcel
     * senders/recipients see in SMS notifications and on the tracking page.
     * Prefers the chosen display_name, falling back to the legal/company name.
     */
    public function brandName(): string
    {
        return $this->display_name ?: $this->name;
    }

    public function subscriptionPlan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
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
