<?php

namespace App\Pixelforge;

/**
 * Checks the Pixelforge-Signature header: "t=<unix time>,v1=<hex HMAC-SHA256>".
 * The HMAC covers "<t>.<raw body>" and is keyed with the API key's signing secret.
 */
class WebhookSignature
{
    public function __construct(
        private readonly ?string $secret,
        private readonly int $toleranceSeconds,
    ) {}

    public function isValid(string $payload, ?string $header, ?int $now = null): bool
    {
        if (! $this->secret || ! $header) {
            return false;
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($key === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }

        // An old (or far future) timestamp could be a replayed request.
        if ($timestamp === null || abs(($now ?? time()) - $timestamp) > $this->toleranceSeconds) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $this->secret);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) { // constant time
                return true;
            }
        }

        return false;
    }
}
