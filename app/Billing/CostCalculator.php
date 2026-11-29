<?php

namespace App\Billing;

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Pixelforge\Data\Pricing;
use App\Pixelforge\Data\TokenUsage;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * All money math lives here. Amounts are integer nanodollars (see Money).
 */
final class CostCalculator
{
    /** Rates are quoted per this many tokens. */
    private const int TOKENS_PER_RATE_UNIT = 1_000_000;

    public function __construct(private readonly int $markupPercent) {}

    /**
     * What Pixelforge charges us: Σ tokens × rate, with rates in USD per 1M tokens.
     *
     * @param  array<string, string>  $rates  e.g. ['output_tokens' => '40.00', ...]
     */
    public function providerCost(TokenUsage $usage, array $rates): int
    {
        $totalUsd = BigDecimal::zero();

        foreach ($usage->toArray() as $tokenType => $tokens) {
            $rate = $rates[$tokenType] ?? throw new InvalidArgumentException("Missing rate for {$tokenType}.");

            $totalUsd = $totalUsd->plus(
                BigDecimal::of($rate)->multipliedBy($tokens)->dividedBy(self::TOKENS_PER_RATE_UNIT, Money::SCALE + 6),
            );
        }

        // Exact for any rate with up to three decimals; anything finer rounds to the nearest nanodollar.
        return $totalUsd
            ->multipliedBy(Money::NANOS_PER_DOLLAR)
            ->toScale(0, RoundingMode::HalfUp)
            ->toInt();
    }

    /**
     * What the user pays: provider cost plus the markup, rounded up to a whole nanodollar.
     */
    public function customerCharge(int $providerCostNanos): int
    {
        // Integer ceiling division: ceil(cost × (100 + markup) / 100).
        return intdiv($providerCostNanos * (100 + $this->markupPercent) + 99, 100);
    }

    /**
     * Up-front estimate. Output and reference-image tokens are exact; text tokens are
     * only known within ±variance, and reasoning tokens within a per-quality range.
     *
     *  - typical: estimated text tokens, midpoint of the reasoning range
     *  - maximum: text tokens at +variance, maximum reasoning (the most it can cost)
     */
    public function estimate(
        Pricing $pricing,
        int $promptCharacters,
        ImageQuality $quality,
        ImageSize $size,
        int $referenceImages,
    ): CostEstimate {
        $textTokens = intdiv($promptCharacters + $pricing->charactersPerTextToken - 1, $pricing->charactersPerTextToken);

        $maxTextTokens = BigDecimal::of($textTokens)
            ->multipliedBy(BigDecimal::one()->plus($pricing->textTokenVariance))
            ->toScale(0, RoundingMode::Ceiling)
            ->toInt();

        $imageTokens = $referenceImages * $pricing->tokensPerReferenceImage;
        $outputTokens = $pricing->outputTokensFor($quality, $size);
        $reasoning = $pricing->reasoningRangeFor($quality);

        $typical = new TokenUsage($textTokens, $imageTokens, $outputTokens, intdiv($reasoning['min'] + $reasoning['max'], 2));
        $maximum = new TokenUsage($maxTextTokens, $imageTokens, $outputTokens, $reasoning['max']);

        $typicalCost = $this->providerCost($typical, $pricing->rates);
        $maximumCost = $this->providerCost($maximum, $pricing->rates);

        return new CostEstimate(
            typicalUsage: $typical,
            maximumUsage: $maximum,
            typicalProviderCost: $typicalCost,
            maximumProviderCost: $maximumCost,
            typicalCharge: $this->customerCharge($typicalCost),
            maximumCharge: $this->customerCharge($maximumCost),
            rates: $pricing->rates,
        );
    }
}
