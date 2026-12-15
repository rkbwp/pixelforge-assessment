<?php

namespace App\Pixelforge;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Non-2xx responses become a PixelforgeException. Retrying is the caller's job.
 */
class PixelforgeClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly ?string $apiKey,
    ) {}

    public function createGeneration(array $params, string $idempotencyKey): array
    {
        return $this->send(fn () => $this->http()
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('/generations', $params));
    }

    public function getGeneration(string $id): array
    {
        return $this->send(fn () => $this->http()->get('/generations/'.$id));
    }

    /** Every quote reads this, so it is cached briefly. */
    public function pricing(): array
    {
        return Cache::remember('pixelforge.pricing', now()->addMinutes(10), fn () => $this->send(
            fn () => Http::baseUrl($this->baseUrl)->acceptJson()->timeout(10)->get('/pricing')
        ));
    }

    public function usage(string $startDate, string $endDate): array
    {
        return $this->send(fn () => $this->http()->get('/usage', [
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]));
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->withToken((string) $this->apiKey)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(15);
    }

    private function send(callable $request): array
    {
        try {
            /** @var Response $response */
            $response = $request();
        } catch (ConnectionException $e) {
            throw PixelforgeException::connectionFailed($e->getMessage());
        }

        if ($response->successful()) {
            return $response->json() ?? [];
        }

        $retryAfter = $response->header('Retry-After');

        throw new PixelforgeException(
            message: (string) ($response->json('error.message') ?? 'Pixelforge returned HTTP '.$response->status()),
            status: $response->status(),
            errorCode: (string) ($response->json('error.code') ?? 'http_'.$response->status()),
            retryAfter: is_numeric($retryAfter) ? (int) $retryAfter : null,
        );
    }
}
