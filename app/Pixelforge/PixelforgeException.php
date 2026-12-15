<?php

namespace App\Pixelforge;

use RuntimeException;

/**
 * A request Pixelforge did not accept. Holds the documented error code
 * (rate_limit_exceeded, overloaded, ...) so callers can decide what to do.
 */
class PixelforgeException extends RuntimeException
{
    /** Errors where waiting and sending the same request again can work. */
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
        // status 0: we never got an answer, so we don't know whether Pixelforge
        // created the generation. Retrying with the same Idempotency-Key is safe.
        return new self($message, 0, 'connection_failed');
    }

    public function isRetryable(): bool
    {
        return in_array($this->errorCode, self::RETRYABLE_CODES, true)
            || $this->status === 0
            || $this->status >= 500;
    }
}
