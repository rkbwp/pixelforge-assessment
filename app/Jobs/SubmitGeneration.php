<?php

namespace App\Jobs;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeException;
use App\Services\GenerationService;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Sends one generation to Pixelforge. Retries limits and overloads with backoff,
 * always with the same Idempotency-Key, so a retry can never create a second
 * generation or a second charge.
 */
class SubmitGeneration implements ShouldQueue
{
    use Queueable;

    /** Give up on a generation Pixelforge still hasn't accepted after this long. */
    public const GIVE_UP_AFTER_MINUTES = 10;

    public function __construct(public Generation $generation) {}

    /** Time-based limit instead of a fixed number of tries: waiting for a free slot can take a while. */
    public function retryUntil(): DateTimeInterface
    {
        return $this->generation->created_at->copy()->addMinutes(self::GIVE_UP_AFTER_MINUTES);
    }

    public function handle(PixelforgeClient $client, GenerationService $service): void
    {
        $generation = $this->generation->fresh();

        if ($generation->status !== GenerationStatus::Pending) {
            return; // already accepted (a webhook can beat us here) or already failed
        }

        try {
            $object = $client->createGeneration($generation->providerParams(), $generation->uuid);
        } catch (PixelforgeException $e) {
            $delay = $this->backoffSeconds($e);

            if ($e->isRetryable() && now()->addSeconds($delay)->lessThan($this->retryUntil())) {
                $generation->update(['notice' => $this->noticeFor($e)]);
                $this->release($delay);

                return;
            }

            $service->failBeforeAcceptance($generation, $e->errorCode, $e->getMessage());

            return;
        }

        $service->applyProviderState($generation, $object);
    }

    /** A crash we didn't expect, after the last retry: don't leave the credits held. */
    public function failed(?Throwable $e): void
    {
        app(GenerationService::class)->failBeforeAcceptance(
            $this->generation, 'submission_failed', $e?->getMessage()
        );
    }

    /** Respect Retry-After, and back off further on each attempt: 2, 4, 8 ... up to 60 seconds. */
    private function backoffSeconds(PixelforgeException $e): int
    {
        $exponential = min(60, 2 ** $this->attempts());

        return max($e->retryAfter ?? 0, $exponential);
    }

    private function noticeFor(PixelforgeException $e): string
    {
        return match ($e->errorCode) {
            'concurrency_limit_exceeded' => 'Waiting for a free slot (Pixelforge makes 3 images at a time).',
            'rate_limit_exceeded' => 'Pixelforge\'s request limit was reached. Retrying shortly.',
            'overloaded' => 'Pixelforge is busy. Retrying shortly.',
            default => 'Couldn\'t reach Pixelforge. Retrying shortly.',
        };
    }
}
