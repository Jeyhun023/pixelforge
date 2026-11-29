<?php

namespace Tests\Unit;

use App\Billing\Money;
use Brick\Math\Exception\RoundingNecessaryException;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_parses_and_formats_exact_decimal_strings(): void
    {
        $this->assertSame(46_125_000, Money::parse('0.046125000'));
        $this->assertSame(1, Money::parse('0.000000001'));
        $this->assertSame(12_500_000_000, Money::parse('12.5'));
        $this->assertSame('0.046125000', Money::format(46_125_000));
        $this->assertSame('-1.000000000', Money::format(-1_000_000_000));
    }

    public function test_refuses_to_silently_drop_sub_nanodollar_precision(): void
    {
        $this->expectException(RoundingNecessaryException::class);

        Money::parse('0.0000000001');
    }

    public function test_display_rounds_for_humans_only(): void
    {
        $this->assertSame('$0.0722', Money::display(72_206_250));
        $this->assertSame('$0.3819', Money::display(381_887_500));
        $this->assertSame('$10.00', Money::display(10 * Money::NANOS_PER_DOLLAR, 2));
        $this->assertSame('-$0.0722', Money::display(-72_206_250));
    }
}
