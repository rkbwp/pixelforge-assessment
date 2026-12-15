<?php

namespace App\Jobs;

use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use App\Services\GenerationService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Fallback for lost webhooks. */
class SyncGeneration implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1; // the scheduler tries again next minute

    /** Stops the scheduler piling up copies while the queue is backed up. */
    public int $uniqueFor = 300;

    public function __construct(public Generation $generation) {}

    public function uniqueId(): string
    {
        return (string) $this->generation->id;
    }

    public function handle(PixelforgeClient $client, GenerationService $service): void
    {
        if ($this->generation->provider_id === null) {
            return;
        }

        $object = $client->getGeneration($this->generation->provider_id);
        $service->applyProviderState($this->generation, $object);
    }
}
