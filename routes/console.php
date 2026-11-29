<?php

use Illuminate\Support\Facades\Schedule;

// Safety net for lost webhooks and lost submit jobs.
Schedule::command('generations:reconcile')
    ->everyMinute()
    ->withoutOverlapping(5);

// On shared hosting (no long-running processes), cron starts a short-lived worker
// every minute; each one stops before the next starts. See config/queue.php.
if (config('queue.worker_via_scheduler')) {
    Schedule::command('queue:work --max-time=50 --sleep=2 --tries=0')
        ->everyMinute()
        ->withoutOverlapping(2)
        ->runInBackground();
}
