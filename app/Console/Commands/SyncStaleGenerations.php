<?php

namespace App\Console\Commands;

use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Jobs\SyncGeneration;
use App\Models\Generation;
use App\Services\GenerationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('generations:sync-stale')]
#[Description('Poll Pixelforge for generations whose webhooks are late, and release credits held by lost submissions')]
class SyncStaleGenerations extends Command
{
    /** Normal generations finish in about 35s and [slow] ones in about 95s. */
    private const QUIET_SECONDS = 120;

    public function handle(GenerationService $generations): void
    {
        Generation::query()
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->where('updated_at', '<', now()->subSeconds(self::QUIET_SECONDS))
            ->each(fn (Generation $generation) => SyncGeneration::dispatch($generation));

        // A pending row past the submit job's deadline means the job itself was lost
        // (queue cleared, worker killed). Without this its credits would stay held.
        Generation::query()
            ->where('status', GenerationStatus::Pending)
            ->where('created_at', '<', now()->subMinutes(SubmitGeneration::GIVE_UP_AFTER_MINUTES + 5))
            ->each(fn (Generation $generation) => $generations->failBeforeAcceptance(
                $generation, 'submission_lost', 'The request was never sent to Pixelforge.'
            ));
    }
}
