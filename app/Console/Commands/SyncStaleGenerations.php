<?php

namespace App\Console\Commands;

use App\Enums\GenerationStatus;
use App\Jobs\SyncGeneration;
use App\Models\Generation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('generations:sync-stale')]
#[Description('Poll Pixelforge for generations whose webhooks are late')]
class SyncStaleGenerations extends Command
{
    /** Normal generations finish within ~35s and [slow] ones within ~95s, so 2 minutes of silence is suspicious. */
    private const QUIET_SECONDS = 120;

    public function handle(): void
    {
        Generation::query()
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->where('updated_at', '<', now()->subSeconds(self::QUIET_SECONDS))
            ->each(fn (Generation $generation) => SyncGeneration::dispatch($generation));
    }
}
