<?php

namespace App\Pixelforge\Data;

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use UnexpectedValueException;

/**
 * The response of GET /v1/pricing: current rates plus the rules for counting tokens.
 */
final readonly class Pricing
{
    /**
     * @param  array<string, string>  $rates  USD per 1M tokens, keyed like TokenUsage::toArray()
     * @param  array<string, array<string, int>>  $outputTokens  [quality][size] => tokens
     * @param  array<string, array{min: int, max: int}>  $reasoningTokens  [quality] => range
     */
    public function __construct(
        public array $rates,
        public int $charactersPerTextToken,
        public string $textTokenVariance,
        public int $tokensPerReferenceImage,
        public array $outputTokens,
        public array $reasoningTokens,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $tokens = $data['tokens'];

        return new self(
            rates: array_map('strval', $data['rates']),
            charactersPerTextToken: (int) $tokens['characters_per_text_token'],
            // A JSON number such as 0.15; keep it as a decimal string so we never do float math with it.
            textTokenVariance: (string) $tokens['text_token_variance'],
            tokensPerReferenceImage: (int) $tokens['per_reference_image'],
            outputTokens: $tokens['output'],
            reasoningTokens: $tokens['reasoning'],
        );
    }

    public function outputTokensFor(ImageQuality $quality, ImageSize $size): int
    {
        return $this->outputTokens[$quality->value][$size->value]
            ?? throw new UnexpectedValueException("No output token count for {$quality->value} {$size->value}.");
    }

    /**
     * @return array{min: int, max: int}
     */
    public function reasoningRangeFor(ImageQuality $quality): array
    {
        $range = $this->reasoningTokens[$quality->value]
            ?? throw new UnexpectedValueException("No reasoning range for {$quality->value}.");

        return ['min' => (int) $range['min'], 'max' => (int) $range['max']];
    }
}
