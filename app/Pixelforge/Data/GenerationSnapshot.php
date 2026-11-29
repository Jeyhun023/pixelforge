<?php

namespace App\Pixelforge\Data;

use App\Enums\GenerationStatus;
use Carbon\CarbonImmutable;

/**
 * A Pixelforge generation object as it was at one moment: from a create/retrieve
 * response or from a webhook event's `data.object`.
 */
final readonly class GenerationSnapshot
{
    /**
     * @param  array<string, string>  $metadata
     * @param  array<string, string>  $rates  USD per 1M tokens, fixed when the generation was created
     */
    public function __construct(
        public string $id,
        public GenerationStatus $status,
        public array $metadata,
        public array $rates,
        public ?TokenUsage $usage,
        public ?string $errorCode,
        public ?string $errorMessage,
        public ?string $imageUrl,
        public ?CarbonImmutable $imageUrlExpiresAt,
        public ?CarbonImmutable $createdAt,
        public ?CarbonImmutable $startedAt,
        public ?CarbonImmutable $completedAt,
    ) {}

    /**
     * @param  array<string, mixed>  $generation
     */
    public static function fromArray(array $generation): self
    {
        return new self(
            id: $generation['id'],
            status: GenerationStatus::from($generation['status']),
            metadata: $generation['metadata'] ?? [],
            rates: array_map('strval', $generation['rates'] ?? []),
            usage: isset($generation['usage']) ? TokenUsage::fromArray($generation['usage']) : null,
            errorCode: $generation['error']['code'] ?? null,
            errorMessage: $generation['error']['message'] ?? null,
            imageUrl: $generation['image_url'] ?? null,
            imageUrlExpiresAt: self::time($generation['image_url_expires_at'] ?? null),
            createdAt: self::time($generation['created_at'] ?? null),
            startedAt: self::time($generation['started_at'] ?? null),
            completedAt: self::time($generation['completed_at'] ?? null),
        );
    }

    private static function time(?string $value): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse($value)->utc();
    }
}
