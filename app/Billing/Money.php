<?php

namespace App\Billing;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Money is stored as integer nanodollars (1 USD = 1,000,000,000 nanodollars).
 *
 * Pixelforge reports money as decimal strings with nine decimal places, so a
 * nanodollar integer represents every provider amount exactly, with no floats.
 */
final class Money
{
    public const int SCALE = 9;

    public const int NANOS_PER_DOLLAR = 1_000_000_000;

    /**
     * Parse an exact decimal dollar string such as "0.046125000" into nanodollars.
     */
    public static function parse(string $dollars): int
    {
        return BigDecimal::of($dollars)
            ->toScale(self::SCALE, RoundingMode::Unnecessary)
            ->getUnscaledValue()
            ->toInt();
    }

    /**
     * Format nanodollars as an exact decimal dollar string, e.g. "0.046125000".
     */
    public static function format(int $nanos): string
    {
        return (string) BigDecimal::ofUnscaledValue($nanos, self::SCALE);
    }

    /**
     * Human-friendly dollar amount, e.g. "$0.0461". Rounds half up for display only.
     *
     * @param  int<0, max>  $decimals
     */
    public static function display(int $nanos, int $decimals = 4): string
    {
        $amount = BigDecimal::ofUnscaledValue($nanos, self::SCALE)
            ->toScale($decimals, RoundingMode::HalfUp);

        return ($amount->isNegative() ? '-$' : '$').$amount->abs();
    }
}
