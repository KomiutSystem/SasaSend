<?php

namespace App\Services\Sms;

/**
 * Immutable result of a single SMS send.
 */
class SmsResult
{
    /**
     * @param  bool  $success  Whether the gateway accepted the message.
     * @param  string|null  $messageId  Gateway message id (for DLR lookups).
     * @param  string|int|null  $statusCode  Gateway response/status code.
     * @param  array<string,mixed>  $raw  The full decoded gateway response.
     */
    public function __construct(
        public readonly bool $success,
        public readonly ?string $messageId = null,
        public readonly string|int|null $statusCode = null,
        public readonly array $raw = [],
    ) {}

    public static function success(?string $messageId, string|int|null $statusCode = null, array $raw = []): self
    {
        return new self(true, $messageId, $statusCode, $raw);
    }

    public static function failure(string|int|null $statusCode = null, array $raw = []): self
    {
        return new self(false, null, $statusCode, $raw);
    }
}
