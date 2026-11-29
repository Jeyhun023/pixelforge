<?php

namespace Database\Factories;

use App\Billing\CostCalculator;
use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Models\Generation;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Generation>
 */
class GenerationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'status' => GenerationStatus::Pending,
            'prompt' => fake()->sentence(),
            'size' => ImageSize::Square,
            'quality' => ImageQuality::Medium,
            'reference_images' => [],
            'estimated_charge_nanos' => 72_206_250,
            'max_charge_nanos' => 86_275_000,
        ];
    }

    /**
     * Accepted by Pixelforge and waiting in its queue.
     */
    public function queued(?string $pixelforgeId = null): static
    {
        return $this->state(fn () => [
            'status' => GenerationStatus::Queued,
            'pixelforge_id' => $pixelforgeId ?? 'gen_'.Str::upper(Str::random(26)),
            'accepted_at' => now(),
        ]);
    }

    /**
     * Finished and charged: the user pays the provider cost plus the markup.
     */
    public function succeeded(int $providerCostNanos, ?CarbonInterface $completedAt = null): static
    {
        return $this->queued()->state(fn () => [
            'status' => GenerationStatus::Succeeded,
            'provider_cost_nanos' => $providerCostNanos,
            'charge_nanos' => app(CostCalculator::class)->customerCharge($providerCostNanos),
            'completed_at' => $completedAt ?? now(),
        ]);
    }

    /**
     * Failed after Pixelforge accepted it: never billed.
     */
    public function failed(?CarbonInterface $completedAt = null): static
    {
        return $this->queued()->state(fn () => [
            'status' => GenerationStatus::Failed,
            'provider_cost_nanos' => 0,
            'charge_nanos' => 0,
            'error_code' => 'generation_failed',
            'error_message' => 'The model could not produce an image for this prompt.',
            'completed_at' => $completedAt ?? now(),
        ]);
    }
}
