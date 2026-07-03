<?php

namespace App\Console\Commands;

use App\Services\Payment\MpesaC2bService;
use Illuminate\Console\Command;

/**
 * One-time (idempotent) Daraja C2B URL registration for the store shortcode.
 *
 * Run after deploying, and again whenever the confirmation/validation URLs
 * change. Requires MPESA_* creds and MPESA_C2B_*_URL in the environment.
 *
 * DANGER: Safaricom keeps ONE C2B URL registration per shortcode — the last
 * registration wins. Registering a shortcode that another live system depends
 * on hijacks ITS payment notifications. Shortcodes with existing registrations
 * are hard-blocked below.
 */
class RegisterMpesaC2bUrls extends Command
{
    /**
     * Shortcodes whose C2B URLs are registered to ANOTHER live system and must
     * NEVER be re-registered from here.
     *
     *   3020895 — komiut matatu payments (payments.komiut.com), live daily
     *             traffic. Re-registering would silently reroute every matatu
     *             till confirmation to us and break komiut in production.
     */
    private const PROTECTED_SHORTCODES = ['3020895'];

    protected $signature = 'mpesa:register-c2b';

    protected $description = 'Register the C2B confirmation/validation URLs with Daraja for the store shortcode';

    public function handle(MpesaC2bService $c2b): int
    {
        $config = config('services.mpesa');

        $shortcode = (string) ($config['c2b_shortcode'] ?? $config['shortcode'] ?? '');

        if (in_array($shortcode, self::PROTECTED_SHORTCODES, true)) {
            $this->error(
                "REFUSING to register C2B URLs for shortcode {$shortcode}: its registration belongs to "
                .'another live system (komiut matatu payments). Re-registering would hijack its '
                .'payment notifications. SasaSend receives parcel payments via STK push (per-request '
                .'callback, no registration needed).'
            );

            return self::FAILURE;
        }

        $this->line('Shortcode:        '.($config['c2b_shortcode'] ?? $config['shortcode'] ?? '(missing)'));
        $this->line('Confirmation URL: '.($config['c2b_confirmation_url'] ?? '(missing)'));
        $this->line('Validation URL:   '.($config['c2b_validation_url'] ?? '(missing)'));

        $result = $c2b->registerUrls();

        if (! $result['ok']) {
            $this->error('Registration failed: '.$result['message']);

            return self::FAILURE;
        }

        $this->info('Registered: '.$result['message']);

        return self::SUCCESS;
    }
}
