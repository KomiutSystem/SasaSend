<?php

namespace App\Services\Payment;

use Throwable;

/**
 * Safaricom Daraja C2B — customers paying the courier at a branch till.
 *
 * All of a courier's tills sit under ONE Daraja store shortcode. We register
 * a confirmation + validation URL pair against that shortcode once; every
 * payment to any till under it then POSTs to our confirmation endpoint,
 * carrying the till actually paid (BusinessShortCode) — which is how the
 * payment is routed to a branch.
 *
 * Extends MpesaDarajaGateway to reuse OAuth, base-URL and HTTP plumbing.
 */
class MpesaC2bService extends MpesaDarajaGateway
{
    public function name(): string
    {
        return 'mpesa-c2b';
    }

    /**
     * Register the C2B confirmation/validation URLs for the store shortcode.
     * Idempotent on Daraja's side — re-registering overwrites the previous pair.
     *
     * @return array{ok: bool, message: string, raw: array<string,mixed>}
     */
    public function registerUrls(): array
    {
        try {
            $token = $this->accessToken();
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'OAuth failed: '.$e->getMessage(), 'raw' => []];
        }

        if ($token === null) {
            return ['ok' => false, 'message' => 'Failed to obtain M-Pesa access token.', 'raw' => []];
        }

        $shortcode = (string) ($this->config['c2b_shortcode'] ?? $this->config['shortcode'] ?? '');

        try {
            $response = $this->client()
                ->withToken($token)
                ->post('/mpesa/c2b/v1/registerurl', [
                    'ShortCode'       => $shortcode,
                    // 'Completed': Daraja completes the transaction even if our
                    // validation endpoint is unreachable — money is never bounced
                    // by an outage on our side.
                    'ResponseType'    => 'Completed',
                    'ConfirmationURL' => $this->config['c2b_confirmation_url'] ?? null,
                    'ValidationURL'   => $this->config['c2b_validation_url'] ?? null,
                ]);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'Register request failed: '.$e->getMessage(), 'raw' => []];
        }

        $body = $this->decode($response->body());

        // Daraja replies with ResponseDescription "Success" (ResponseCode "0").
        $ok = $response->successful()
            && (str_contains(strtolower((string) ($body['ResponseDescription'] ?? '')), 'success')
                || (string) ($body['ResponseCode'] ?? '') === '0');

        return [
            'ok'      => $ok,
            'message' => (string) ($body['ResponseDescription'] ?? $body['errorMessage'] ?? 'Unknown response'),
            'raw'     => $body,
        ];
    }
}
