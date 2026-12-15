<?php

namespace App\Jobs;

use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use App\Services\GenerationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Polling fallback: webhooks can be lost, so a generation that has been quiet
 * for a while is read with GET /v1/generations/{id} and the same state logic.
 */
class SyncGeneration implements ShouldQueue
{
    use Queueable;

    public int $tries = 1; // the scheduler queues another one next minute anyway

    public function __construct(public Generation $generation) {}

    public function handle(PixelforgeClient $client, GenerationService $service): void
    {
        if ($this->generation->provider_id === null) {
            return;
        }

        $object = $client->getGeneration($this->generation->provider_id);
        $service->applyProviderState($this->generation, $object);
    }
}
