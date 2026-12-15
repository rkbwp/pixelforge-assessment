<?php

namespace App\Pixelforge;

use RuntimeException;

class PixelforgeException extends RuntimeException
{
    private const RETRYABLE_CODES = [
        'rate_limit_exceeded',
        'concurrency_limit_exceeded',
        'overloaded',
    ];

    public function __construct(
        string $message,
        public readonly int $status,
        public readonly string $errorCode,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message, $status);
    }

    public static function connectionFailed(string $message): self
    {
        // No response, so the request may or may not have landed. Safe to retry
        // only because every request carries the same Idempotency-Key.
        return new self($message, 0, 'connection_failed');
    }

    public function isRetryable(): bool
    {
        return in_array($this->errorCode, self::RETRYABLE_CODES, true)
            || $this->status === 0
            || $this->status >= 500;
    }
}
