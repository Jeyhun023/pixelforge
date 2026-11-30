<?php

namespace App\Billing;

use App\Pixelforge\Data\TokenUsage;

final readonly class CostEstimate
{
    /**
     * @param  array<string, string>  $rates
     */
    public function __construct(
        public TokenUsage $typicalUsage,
        public TokenUsage $maximumUsage,
        public int $typicalProviderCost,
        public int $maximumProviderCost,
        public int $typicalCharge,
        public int $maximumCharge,
        public array $rates,
    ) {}

    /**
     * Shape sent to the browser. Only what the user pays is exposed, never our cost.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'typical' => [
                'charge' => Money::display($this->typicalCharge),
                'charge_exact' => Money::format($this->typicalCharge),
                'tokens' => $this->typicalUsage->toArray(),
            ],
            'maximum' => [
                'charge' => Money::display($this->maximumCharge),
                'charge_exact' => Money::format($this->maximumCharge),
                // Compared with the user's available credits before submitting.
                'charge_nanos' => $this->maximumCharge,
                'tokens' => $this->maximumUsage->toArray(),
            ],
            'rates' => $this->rates,
        ];
    }
}
