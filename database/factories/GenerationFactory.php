<?php

namespace Database\Factories;

use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Models\Generation;
use App\Models\User;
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
}
