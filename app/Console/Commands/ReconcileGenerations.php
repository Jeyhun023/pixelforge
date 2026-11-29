<?php

namespace App\Console\Commands;

use App\Enums\GenerationStatus;
use App\Generations\GenerationSynchronizer;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Safety net for lost webhooks and lost jobs (runs every minute, see routes/console.php).
 *
 *  - Accepted generations we haven't heard about for a while are polled via
 *    GET /v1/generations/{id}, through the same synchronizer as webhooks.
 *  - Pending generations that seem stuck get their submit job dispatched again;
 *    the job is unique and idempotent, so this can't double-submit.
 */
class ReconcileGenerations extends Command
{
    protected $signature = 'generations:reconcile
        {--limit=20 : Most generations to poll per run (Pixelforge allows 60 requests/minute per account)}
        {--stale-after=90 : Seconds without an update before polling}';

    protected $description = 'Poll Pixelforge for generations with missing webhooks and resubmit stuck ones';

    public function handle(PixelforgeClient $pixelforge, GenerationSynchronizer $synchronizer): int
    {
        $staleBefore = now()->subSeconds((int) $this->option('stale-after'));

        $stale = Generation::query()
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->whereNotNull('pixelforge_id')
            ->where('updated_at', '<', $staleBefore)
            ->orderBy('updated_at')
            ->limit((int) $this->option('limit'))
            ->get();

        foreach ($stale as $generation) {
            try {
                $synchronizer->sync($generation, $pixelforge->getGeneration((string) $generation->pixelforge_id));
            } catch (PixelforgeException $e) {
                Log::warning('Could not poll a Pixelforge generation.', [
                    'generation' => $generation->uuid,
                    'code' => $e->errorCode,
                ]);

                if ($e->errorCode === 'rate_limit_exceeded') {
                    break; // Leave the rest for the next run.
                }
            }
        }

        $stuck = Generation::query()
            ->where('status', GenerationStatus::Pending)
            ->where('updated_at', '<', now()->subMinutes(2))
            ->get();

        foreach ($stuck as $generation) {
            SubmitGeneration::dispatch($generation);
        }

        $this->info("Polled {$stale->count()} generation(s), re-dispatched {$stuck->count()} pending.");

        return self::SUCCESS;
    }
}
