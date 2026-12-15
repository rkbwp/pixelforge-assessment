<?php

use Illuminate\Support\Facades\Schedule;

// Polling fallback for lost webhooks.
Schedule::command('generations:sync-stale')->everyMinute()->withoutOverlapping();
