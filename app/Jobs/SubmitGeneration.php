<?php

namespace App\Jobs;

use App\Enums\GenerationStatus;
use App\Generations\GenerationSynchronizer;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends a pending generation to Pixelforge.
 *
 * Every attempt uses the generation's uuid as the Idempotency-Key, so a retry
 * after a timeout or a crash can never create (or bill) a second generation.
 * Rate limits, concurrency limits and overloads are retried with backoff
 * (honouring Retry-After) up to MAX_ATTEMPTS; anything else fails immediately.
 */
class SubmitGeneration implements ShouldBeUnique, ShouldQueueAfterCommit
{
    use Queueable;

    /** HTTP attempts before we give up and tell the user. */
    public const int MAX_ATTEMPTS = 10;

    /** Longest wait between attempts, in seconds. */
    public const int MAX_BACKOFF = 30;

    /** Unlimited releases; retries are capped by submit_attempts instead. */
    public int $tries = 0;

    /** Unexpected exceptions (bugs, database down) before the job fails. */
    public int $maxExceptions = 3;

    /** Release the uniqueness lock eventually even if a worker dies mid-job. */
    public int $uniqueFor = 900;

    public function __construct(public Generation $generation) {}

    public function uniqueId(): string
    {
        return (string) $this->generation->id;
    }

    public function handle(PixelforgeClient $pixelforge, GenerationSynchronizer $synchronizer): void
    {
        $generation = $this->generation->fresh();

        // Already accepted (e.g. a webhook or the reconciler got there first) or already final.
        if ($generation === null || $generation->status !== GenerationStatus::Pending) {
            return;
        }

        $generation->increment('submit_attempts');

        try {
            $snapshot = $pixelforge->createGeneration($generation->toPixelforgeRequest(), $generation->uuid);
        } catch (PixelforgeException $e) {
            if ($e->isRetryable() && $generation->submit_attempts < self::MAX_ATTEMPTS) {
                $this->release($this->retryDelay($e, $generation->submit_attempts));

                return;
            }

            Log::warning('Pixelforge did not accept a generation.', [
                'generation' => $generation->uuid,
                'code' => $e->errorCode,
                'status' => $e->status,
                'attempts' => $generation->submit_attempts,
                'message' => $e->getMessage(),
            ]);

            $synchronizer->reject($generation, $e->errorCode, $e->userMessage().' You were not charged.');

            return;
        }

        $synchronizer->sync($generation, $snapshot);
    }

    /**
     * Exponential backoff (2, 4, 8, ... capped), never shorter than Retry-After, plus jitter
     * so queued submissions don't all retry in the same second. (Not named `backoff`:
     * Laravel reserves that method name for its own retry delays.)
     */
    public function retryDelay(PixelforgeException $e, int $attempt): int
    {
        $exponential = min(2 ** $attempt, self::MAX_BACKOFF);

        return max($e->retryAfter ?? 0, $exponential) + random_int(0, 2);
    }

    public function failed(?Throwable $exception): void
    {
        app(GenerationSynchronizer::class)->reject(
            $this->generation,
            'submission_error',
            'Something went wrong while submitting this generation. You were not charged.',
        );
    }
}
