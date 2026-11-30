<?php

namespace App\Billing;

use RuntimeException;

class InsufficientCredits extends RuntimeException
{
    public function __construct(
        public readonly int $requiredNanos,
        public readonly int $availableNanos,
    ) {
        parent::__construct($availableNanos <= 0
            ? sprintf("You're out of credits. This generation can cost up to %s.", Money::display($requiredNanos))
            : sprintf(
                'This generation can cost up to %s, but you have %s available.',
                Money::display($requiredNanos),
                Money::display($availableNanos),
            ));
    }
}
