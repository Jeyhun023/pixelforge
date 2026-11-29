<?php

namespace App\Generations;

use App\Billing\CostCalculator;
use App\Enums\CreditTransactionType;
use App\Enums\GenerationStatus;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Pixelforge\Data\GenerationSnapshot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use UnexpectedValueException;

/**
 * The single place where a generation's state changes. Webhooks, the create
 * response and polling all feed Pixelforge snapshots through apply().
 *
 * Safe against duplicates and out-of-order delivery because statuses only move
 * forward and a final status is never left (GenerationStatus::canTransitionTo),
 * and the charge is written exactly once, on the move into `succeeded`.
 */
final class GenerationSynchronizer
{
    public function __construct(private readonly CostCalculator $calculator) {}

    /**
     * Lock the generation row and apply the snapshot in one transaction.
     */
    public function sync(Generation $generation, GenerationSnapshot $snapshot): Generation
    {
        return DB::transaction(function () use ($generation, $snapshot) {
            $locked = $this->lock($generation);

            $this->apply($locked, $snapshot);

            return $locked;
        });
    }

    /**
     * Apply a snapshot to a generation that the caller has locked inside a transaction.
     */
    public function apply(Generation $generation, GenerationSnapshot $snapshot): void
    {
        if ($generation->pixelforge_id !== null && $generation->pixelforge_id !== $snapshot->id) {
            Log::error('Pixelforge snapshot does not belong to this generation.', [
                'generation' => $generation->uuid,
                'expected' => $generation->pixelforge_id,
                'received' => $snapshot->id,
            ]);

            return;
        }

        // Identity can be filled in from any snapshot, even a stale one.
        $generation->pixelforge_id ??= $snapshot->id;
        $generation->accepted_at ??= $snapshot->createdAt;
        $generation->rates ??= $snapshot->rates ?: null;

        if ($generation->status->canTransitionTo($snapshot->status)) {
            if ($snapshot->status === GenerationStatus::Processing) {
                $generation->started_at = $snapshot->startedAt;
            } elseif ($snapshot->status === GenerationStatus::Succeeded) {
                $this->recordSuccess($generation, $snapshot);
            } elseif ($snapshot->status === GenerationStatus::Failed) {
                $this->recordFailure(
                    $generation,
                    $snapshot->errorCode ?? 'generation_failed',
                    $snapshot->errorMessage ?? 'The generation failed. You were not charged.',
                    $snapshot,
                );
            }

            $generation->status = $snapshot->status;
        }

        $generation->save();
    }

    /**
     * Fail a generation that Pixelforge never accepted (e.g. content policy, gave up retrying).
     */
    public function reject(Generation $generation, string $errorCode, string $message): void
    {
        DB::transaction(function () use ($generation, $errorCode, $message) {
            $locked = $this->lock($generation);

            if ($locked->status->isFinal()) {
                return;
            }

            $this->recordFailure($locked, $errorCode, $message);
            $locked->status = GenerationStatus::Failed;
            $locked->save();
        });
    }

    /**
     * Re-read the row with a row lock (SELECT ... FOR UPDATE), so concurrent webhook
     * deliveries for the same generation are applied one after the other.
     */
    private function lock(Generation $generation): Generation
    {
        return Generation::query()->whereKey($generation->getKey())->lockForUpdate()->firstOrFail();
    }

    private function recordSuccess(Generation $generation, GenerationSnapshot $snapshot): void
    {
        $usage = $snapshot->usage
            ?? throw new UnexpectedValueException("Generation {$snapshot->id} succeeded without usage.");

        // Always bill at the rates fixed on the generation when it was created.
        $providerCost = $this->calculator->providerCost($usage, $snapshot->rates);
        $charge = $this->calculator->customerCharge($providerCost);

        $generation->fill([
            ...$usage->toArray(),
            'rates' => $snapshot->rates,
            'provider_cost_nanos' => $providerCost,
            'charge_nanos' => $charge,
            'image_url' => $snapshot->imageUrl,
            'image_url_expires_at' => $snapshot->imageUrlExpiresAt,
            'started_at' => $snapshot->startedAt ?? $generation->started_at,
            'completed_at' => $snapshot->completedAt,
            'error_code' => null,
            'error_message' => null,
        ]);

        // The unique (generation_id, type) index makes a second charge impossible.
        CreditTransaction::query()->create([
            'user_id' => $generation->user_id,
            'generation_id' => $generation->id,
            'type' => CreditTransactionType::GenerationCharge,
            'amount_nanos' => -$charge,
            'description' => 'Image generation',
        ]);
    }

    private function recordFailure(Generation $generation, string $errorCode, string $message, ?GenerationSnapshot $snapshot = null): void
    {
        // Failed generations are never billed.
        $generation->fill([
            'provider_cost_nanos' => 0,
            'charge_nanos' => 0,
            'error_code' => $errorCode,
            'error_message' => $message,
            'started_at' => $snapshot->startedAt ?? $generation->started_at,
            'completed_at' => $snapshot->completedAt ?? now(),
        ]);
    }
}
