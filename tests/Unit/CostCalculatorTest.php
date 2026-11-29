<?php

namespace Tests\Unit;

use App\Billing\CostCalculator;
use App\Billing\Money;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Pixelforge\Data\Pricing;
use App\Pixelforge\Data\TokenUsage;
use PHPUnit\Framework\TestCase;
use Tests\Support\PixelforgeFixtures;

class CostCalculatorTest extends TestCase
{
    private CostCalculator $calculator;

    private Pricing $pricing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calculator = new CostCalculator(markupPercent: 25);
        $this->pricing = Pricing::fromArray(PixelforgeFixtures::pricing());
    }

    public function test_the_docs_worked_example_maximum_cost(): void
    {
        // High quality 1536x1024, 400-character prompt, 2 reference images.
        $estimate = $this->calculator->estimate($this->pricing, 400, ImageQuality::High, ImageSize::Landscape, 2);

        $this->assertSame(115, $estimate->maximumUsage->inputTextTokens);
        $this->assertSame(1530, $estimate->maximumUsage->inputImageTokens);
        $this->assertSame(6450, $estimate->maximumUsage->outputTokens);
        $this->assertSame(8000, $estimate->maximumUsage->reasoningTokens);
        $this->assertSame('0.373875000', Money::format($estimate->maximumProviderCost));
    }

    public function test_provider_cost_of_the_docs_succeeded_generation(): void
    {
        $usage = TokenUsage::fromArray(PixelforgeFixtures::USAGE);

        $this->assertSame('0.305510000', Money::format($this->calculator->providerCost($usage, PixelforgeFixtures::RATES)));
    }

    public function test_provider_cost_matches_the_docs_usage_report(): void
    {
        $usage = new TokenUsage(inputTextTokens: 41, inputImageTokens: 0, outputTokens: 3300, reasoningTokens: 2950);

        $this->assertSame('0.169080000', Money::format($this->calculator->providerCost($usage, PixelforgeFixtures::RATES)));
    }

    public function test_cost_uses_the_rates_it_is_given(): void
    {
        $usage = new TokenUsage(0, 0, 1_000_000, 0);

        $this->assertSame(40 * Money::NANOS_PER_DOLLAR, $this->calculator->providerCost($usage, PixelforgeFixtures::RATES));
        $this->assertSame(
            41_230_000_000,
            $this->calculator->providerCost($usage, [...PixelforgeFixtures::RATES, 'output_tokens' => '41.23']),
        );
    }

    public function test_one_token_at_one_dollar_per_million_is_one_microdollar(): void
    {
        $usage = new TokenUsage(1, 0, 0, 0);

        $this->assertSame(1_000, $this->calculator->providerCost($usage, [...PixelforgeFixtures::RATES, 'input_text_tokens' => '1.00']));
    }

    public function test_customer_charge_adds_the_markup_and_rounds_up(): void
    {
        $this->assertSame(0, $this->calculator->customerCharge(0));
        $this->assertSame(125, $this->calculator->customerCharge(100));
        $this->assertSame(381_887_500, $this->calculator->customerCharge(305_510_000));
        $this->assertSame(2, $this->calculator->customerCharge(1));   // 1.25 → 2
        $this->assertSame(4, $this->calculator->customerCharge(3));   // 3.75 → 4
    }

    public function test_typical_estimate_uses_expected_text_tokens_and_mid_reasoning(): void
    {
        // 12 characters → ceil(12 / 4) = 3 text tokens.
        $estimate = $this->calculator->estimate($this->pricing, 12, ImageQuality::Medium, ImageSize::Square, 0);

        $this->assertSame(3, $estimate->typicalUsage->inputTextTokens);
        $this->assertSame(1100, $estimate->typicalUsage->reasoningTokens);
        $this->assertSame(57_765_000, $estimate->typicalProviderCost);
        $this->assertSame(72_206_250, $estimate->typicalCharge);

        // Maximum: ceil(3 × 1.15) = 4 text tokens, 2,000 reasoning tokens.
        $this->assertSame(4, $estimate->maximumUsage->inputTextTokens);
        $this->assertSame(69_020_000, $estimate->maximumProviderCost);
        $this->assertSame(86_275_000, $estimate->maximumCharge);
    }

    public function test_text_tokens_round_up(): void
    {
        $tokens = fn (int $characters) => $this->calculator
            ->estimate($this->pricing, $characters, ImageQuality::Low, ImageSize::Square, 0)
            ->typicalUsage->inputTextTokens;

        $this->assertSame(1, $tokens(1));
        $this->assertSame(1, $tokens(4));
        $this->assertSame(2, $tokens(5));
        $this->assertSame(1000, $tokens(4000));
    }
}
