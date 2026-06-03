<?php

namespace App\Services\Sms;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Propaganistas\LaravelPhone\PhoneNumber;
use Throwable;

/**
 * Advanta / QuickSMS gateway driver (https://quicksms.advantasms.com).
 *
 * JSON bodies carry apikey, partnerID, mobile, message, shortcode and
 * pass_type='plain'. Credentials are PER-PROVIDER and passed in via $creds
 * (see SmsGateway + Provider::smsCredentials()).
 *
 * Endpoints (all POST, JSON):
 *   /api/services/sendsms/     single send
 *   /api/services/sendbulk/    batch send
 *   /api/services/getdlr/      delivery report
 *   /api/services/getbalance/  account balance
 */
class AdvantaSmsGateway implements SmsGateway
{
    public function __construct(
        protected HttpFactory $http,
        protected string $baseUrl,
    ) {}

    public function send(string $to, string $message, array $creds): SmsResult
    {
        $response = $this->client()->post('/api/services/sendsms/', [
            'apikey' => $creds['apikey'] ?? null,
            'partnerID' => $creds['partnerID'] ?? null,
            'shortcode' => $creds['shortcode'] ?? ($creds['sender'] ?? null),
            'mobile' => $this->normalize($to, $creds['country'] ?? null),
            'message' => $message,
            'pass_type' => 'plain',
        ]);

        $body = $this->decode($response->body());

        // Advanta wraps responses in "responses": [ { "respose-code": 200, "messageid": ... } ]
        // NB: the live API key is the misspelled "respose-code" (sic); we check it
        // first, then the correctly-spelled variants as a defensive fallback.
        $first = $body['responses'][0] ?? $body;
        $code = $this->extractCode($first);
        $messageId = $first['messageid'] ?? $first['messageId'] ?? null;
        $success = $response->successful() && (int) $code === 200;

        return new SmsResult(
            success: $success,
            messageId: $messageId !== null ? (string) $messageId : null,
            statusCode: $code,
            raw: $body,
        );
    }

    public function sendBulk(array $messages, array $creds): array
    {
        $smsList = [];
        foreach (array_values($messages) as $i => $m) {
            $smsList[] = [
                'partnerID' => $creds['partnerID'] ?? null,
                'apikey' => $creds['apikey'] ?? null,
                'pass_type' => 'plain',
                'clientsmsid' => $i + 1,
                'mobile' => $this->normalize($m['to'], $creds['country'] ?? null),
                'message' => $m['message'],
                'shortcode' => $creds['shortcode'] ?? ($creds['sender'] ?? null),
            ];
        }

        $response = $this->client()->post('/api/services/sendbulk/', [
            'count' => count($smsList),
            'smslist' => $smsList,
        ]);

        $body = $this->decode($response->body());
        $responses = $body['responses'] ?? [];

        $results = [];
        foreach (array_values($messages) as $i => $m) {
            $r = $responses[$i] ?? [];
            $code = $this->extractCode($r);
            $messageId = $r['messageid'] ?? $r['messageId'] ?? null;
            $results[] = new SmsResult(
                success: $response->successful() && (int) $code === 200,
                messageId: $messageId !== null ? (string) $messageId : null,
                statusCode: $code,
                raw: $r ?: $body,
            );
        }

        return $results;
    }

    public function deliveryStatus(string $messageId, array $creds): array
    {
        $response = $this->client()->post('/api/services/getdlr/', [
            'apikey' => $creds['apikey'] ?? null,
            'partnerID' => $creds['partnerID'] ?? null,
            'messageID' => $messageId,
        ]);

        return $this->decode($response->body());
    }

    public function balance(array $creds): array
    {
        $response = $this->client()->post('/api/services/getbalance/', [
            'apikey' => $creds['apikey'] ?? null,
            'partnerID' => $creds['partnerID'] ?? null,
        ]);

        return $this->decode($response->body());
    }

    /**
     * Extract the status code from an Advanta response item, tolerating the
     * live API's misspelled "respose-code" key as well as correctly-spelled
     * variants seen on other endpoints.
     *
     * @param  array<string,mixed>  $item
     */
    protected function extractCode(array $item): string|int|null
    {
        return $item['respose-code']   // live sendsms/sendbulk key (sic)
            ?? $item['response-code']  // correctly-spelled variant
            ?? $item['responseCode']
            ?? null;
    }

    protected function client(): PendingRequest
    {
        return $this->http
            ->baseUrl($this->baseUrl)
            ->acceptJson()
            ->asJson()
            ->timeout(15);
    }

    /**
     * Normalize a phone number to E.164 without the leading '+', which is the
     * "mobile" wire format Advanta expects (e.g. 254712345678).
     *
     * $country (ISO-3166 alpha-2, e.g. the provider's country) is used as a
     * region hint for national-format numbers like "0712345678". Numbers that
     * are already E.164 ("+254...") parse without it. Callers SHOULD store and
     * pass E.164 numbers (per the domain model); the hint is a safety net.
     */
    protected function normalize(string $to, ?string $country = null): string
    {
        try {
            $e164 = (new PhoneNumber($to, $country))->formatE164();

            return ltrim($e164, '+');
        } catch (Throwable) {
            // Un-parseable without a region hint: pass through digits only.
            return ltrim(preg_replace('/[^0-9+]/', '', $to) ?? $to, '+');
        }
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
