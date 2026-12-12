<?php

namespace Tests\Unit\Domains\Purchasing;

use App\Domains\Purchasing\Money;
use App\Domains\Purchasing\Quantity;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class QuantityAndMoneyTest extends TestCase
{
    public function test_quantities_are_whole_numbers_of_ten_thousandths(): void
    {
        $this->assertSame(125000, Quantity::toUnits('12.5'));
        $this->assertSame(30000, Quantity::toUnits(3));
        $this->assertSame(2500, Quantity::toUnits('0.2500'));
        $this->assertSame(-10000, Quantity::toUnits('-1'));
        $this->assertSame('12.5', Quantity::format(125000));
        $this->assertSame('3', Quantity::format(30000));
        $this->assertSame('0.0001', Quantity::format(1));

        $this->expectException(InvalidArgumentException::class);
        Quantity::toUnits('1,5');
    }

    public function test_amounts_and_packs_round_as_agreed(): void
    {
        // 2.5 x 3 cents = 7.5 -> 8, half away from zero.
        $this->assertSame(8, Quantity::amountCents(25000, 3));
        $this->assertSame(-8, Quantity::amountCents(-25000, 3));
        $this->assertSame(200000, Quantity::roundUpToPack(110000, 10));
        $this->assertSame(0, Quantity::roundUpToPack(-5, 10));
        $this->assertSame(30000, Quantity::roundUpToPack(25000, 0));
    }

    public function test_prices_from_a_price_list_become_cents(): void
    {
        $this->assertSame(10200, Money::parseCents('102,00'));
        $this->assertSame(123456, Money::parseCents('1.234,56'));
        $this->assertSame(123456, Money::parseCents('1,234.56'));
        $this->assertSame(450, Money::parseCents('4.5'));
        $this->assertSame(300, Money::parseCents('€ 3'));
        $this->assertSame(1, Money::parseCents('0,005'));
        $this->assertFalse(Money::parseCents('-3'));
        $this->assertFalse(Money::parseCents('gratis'));
        $this->assertFalse(Money::parseCents('2000000'));

        $this->assertSame(85, Money::share(100, 85, 100));
        $this->assertSame(3, Money::share(5, 1, 2));
        $this->assertSame(-3, Money::share(-5, 1, 2));
    }
}
