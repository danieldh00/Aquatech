<?php

namespace Tests\Unit\Support;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

/**
 * Rounding half a cent away from zero, with integers only (ADR 0009).
 */
final class MoneyTest extends TestCase
{
    public function test_half_a_cent_goes_away_from_zero(): void
    {
        $this->assertSame(1, Money::mulDiv(1, 1, 2));
        $this->assertSame(-1, Money::mulDiv(-1, 1, 2));
        $this->assertSame(0, Money::mulDiv(1, 1, 3));
        // 1,005 x 100: never 1,00 by a float error.
        $this->assertSame(101, Money::mulDiv(1005, 1, 10));
    }

    public function test_vat_and_discounts(): void
    {
        $this->assertSame(210, Money::vatOf(1000, 21));
        $this->assertSame(1210, Money::incl(1000, 21));
        $this->assertSame(-1210, Money::incl(-1000, 21));
        $this->assertSame(210, Money::vatInside(1210, 21));
        $this->assertSame(0, Money::vatInside(1000, 0));
        $this->assertSame(875, Money::percentOff(1000, 1250));
        $this->assertSame(1000, Money::percentOff(1000, 0));
        // A credit is the mirror of the invoice.
        $this->assertSame(-Money::percentOff(999, 1250), Money::percentOff(-999, 1250));
    }
}
