<?php

namespace App\Services\Payment;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Safaricom Daraja (M-Pesa) STK Push driver.
 *
 * Flow:
 *   1. OAuth   GET {base}/oauth/v1/generate?grant_type=client_credentials
 *              with HTTP Basic (consumer_key:consumer_secret) -> access_token.
 *   2. Push    POST {base}/mpesa/stkpush/v1/processrequest with a Bearer token.
 *              A ResponseCode of "0" means the prompt was queued to the payer's
 *              phone; the real outcome arrives later on the callback URL.
 *
 * Daraja settles in whole Kenyan shillings (KES), so minor units are converted
 * to whole shillings (÷100) and non-KES currencies are rejected up front.
 *
 * Config (config/services.php 'mpesa'): env, base URLs, consumer key/secret,
 * shortcode, passkey, callback_url.
 */
class MpesaDarajaGateway implements PaymentGateway
{
    /**
     * @param  array<string,mixed>  $config  config('services.mpesa')
     */
    public function __construct(
        protected HttpFactory $http,
        protected array $config,
    ) {}

    public function name(): string
    {
        return 'mpesa';
    }

    public function initiateStkPush(
        string $phone,
        int $amountMinor,
        string $currency,
        string $accountReference,
        string $description,
        ?string $partyB = null,
    ): PaymentResult {
        // Daraja only settles in KES. Caller should also guard, but be safe.
        if (strtoupper($currency) !== 'KES') {
            return PaymentResult::failure('M-Pesa only supports KES payments.');
        }

        try {
            $token = $this->accessToken();
        } catch (Throwable $e) {
            return PaymentResult::failure('Failed to obtain M-Pesa access token: '.$e->getMessage());
        }

        if ($token === null) {
            return PaymentResult::failure('Failed to obtain M-Pesa access token.');
        }

        $timestamp = now()->format('YmdHis');
        $shortcode = (string) ($this->config['shortcode'] ?? '');
        $passkey   = (string) ($this->config['passkey'] ?? '');
        $password  = base64_encode($shortcode.$passkey.$timestamp);

        // M-Pesa transacts in whole shillings; minor units are 1/100 of a shilling.
        $amountWhole = intdiv($amountMinor, 100);

        // Buy Goods orgs (tills under a store/HO shortcode) use
        // CustomerBuyGoodsOnline with PartyB = the receiving TILL number;
        // paybill orgs use CustomerPayBillOnline with PartyB = the paybill.
        $transactionType = (string) ($this->config['transaction_type'] ?? 'CustomerPayBillOnline');

        try {
            $response = $this->client()
                ->withToken($token)
                ->post('/mpesa/stkpush/v1/processrequest', [
                    'BusinessShortCode' => $shortcode,
                    'Password'          => $password,
                    'Timestamp'         => $timestamp,
                    'TransactionType'   => $transactionType,
                    'Amount'            => $amountWhole,
                    'PartyA'            => $phone,
                    'PartyB'            => $partyB !== null && $partyB !== '' ? $partyB : $shortcode,
                    'PhoneNumber'       => $phone,
                    'CallBackURL'       => $this->config['callback_url'] ?? null,
                    'AccountReference'  => $accountReference,
                    'TransactionDesc'   => $description,
                ]);
        } catch (Throwable $e) {
            return PaymentResult::failure('M-Pesa STK push request failed: '.$e->getMessage());
        }

        $body = $this->decode($response->body());

        // ResponseCode "0" (string per Daraja) == prompt accepted/queued.
        $accepted = $response->successful() && (string) ($body['ResponseCode'] ?? '') === '0';

        if (! $accepted) {
            return PaymentResult::failure(
                $body['errorMessage'] ?? $body['ResponseDescription'] ?? 'STK push was rejected.',
                $body,
            );
        }

        return PaymentResult::success(
            gatewayRef: isset($body['CheckoutRequestID']) ? (string) $body['CheckoutRequestID'] : null,
            merchantRequestId: isset($body['MerchantRequestID']) ? (string) $body['MerchantRequestID'] : null,
            message: $body['CustomerMessage'] ?? $body['ResponseDescription'] ?? null,
            raw: $body,
        );
    }

    /**
     * Fetch (and briefly cache) a Daraja OAuth access token.
     */
    protected function accessToken(): ?string
    {
        $key = (string) ($this->config['consumer_key'] ?? '');
        $secret = (string) ($this->config['consumer_secret'] ?? '');
        $cacheKey = 'mpesa:access_token:'.md5($this->baseUrl().'|'.$key);

        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = $this->client()
            ->withBasicAuth($key, $secret)
            ->get('/oauth/v1/generate', ['grant_type' => 'client_credentials']);

        $body = $this->decode($response->body());
        $token = $body['access_token'] ?? null;

        if (! $response->successful() || ! is_string($token) || $token === '') {
            return null;
        }

        // Daraja tokens live ~3600s; cache a touch under that to be safe.
        $ttl = (int) ($body['expires_in'] ?? 3600);
        Cache::put($cacheKey, $token, max(60, $ttl - 60));

        return $token;
    }

    protected function client(): PendingRequest
    {
        return $this->http
            ->baseUrl($this->baseUrl())
            ->acceptJson()
            ->asJson()
            ->timeout(15);
    }

    /**
     * Resolve the Daraja base URL for the configured environment.
     */
    protected function baseUrl(): string
    {
        $env = strtolower((string) ($this->config['env'] ?? 'sandbox'));

        $url = $env === 'production'
            ? ($this->config['production_url'] ?? 'https://api.safaricom.co.ke')
            : ($this->config['sandbox_url'] ?? 'https://sandbox.safaricom.co.ke');

        return rtrim((string) $url, '/');
    }

    /**
     * @return array<string,mixed>
     */
    protected function decode(string $body): array
    {
        $decoded = json_decode($body, true);

        return is_array($decoded) ? $decoded : ['raw' => $body];
    }
}
