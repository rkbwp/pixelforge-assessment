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
 * Every attempt sends the same Idempotency-Key, so retries can't create a
 * second generation.
 */
class SubmitGeneration implements ShouldQueue
{
    use Queueable;

    public const GIVE_UP_AFTER_MINUTES = 10;

    public function __construct(public Generation $generation) {}

    /** A time limit rather than a try count: waiting for a free slot can take many tries. */
    public function retryUntil(): DateTimeInterface
    {
        return $this->generation->created_at->copy()->addMinutes(self::GIVE_UP_AFTER_MINUTES);
    }

    public function handle(PixelforgeClient $client, GenerationService $service): void
    {
        $generation = $this->generation->fresh();

        if ($generation->status !== GenerationStatus::Pending) {
            return;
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

    /** Unexpected exception after the last attempt: release the held credits. */
    public function failed(?Throwable $e): void
    {
        app(GenerationService::class)->failBeforeAcceptance(
            $this->generation, 'submission_failed', $e?->getMessage()
        );
    }

    /** Retry-After, or 2, 4, 8 ... 60 seconds, whichever is longer. */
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
