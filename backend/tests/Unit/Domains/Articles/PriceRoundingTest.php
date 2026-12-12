<?php

namespace Tests\Unit\Domains\Articles;

use App\Domains\Articles\PriceFactors;
use App\Domains\Articles\PriceRounding;
use PHPUnit\Framework\TestCase;

/**
 * Same outcomes as roundPrice and resolveFactor in hub/backend/src/artikelen/price-factor.js.
 */
final class PriceRoundingTest extends TestCase
{
    public function test_rounding_to_steps_and_endings(): void
    {
        $this->assertSame(1234, PriceRounding::round(1234, 'cent', 'dichtstbij'));
        $this->assertSame(1235, PriceRounding::round(1234, '0.05', 'dichtstbij'));
        $this->assertSame(1230, PriceRounding::round(1232, '0.05', 'dichtstbij'));
        $this->assertSame(1240, PriceRounding::round(1231, '0.10', 'omhoog'));
        $this->assertSame(100, PriceRounding::round(1, '1.00', 'dichtstbij'));
        $this->assertSame(1195, PriceRounding::round(1234, 'x.95', 'dichtstbij'));
        $this->assertSame(1295, PriceRounding::round(1250, 'x.95', 'dichtstbij'));
        $this->assertSame(1299, PriceRounding::round(1250, 'x.99', 'omhoog'));
        $this->assertSame(1299, PriceRounding::round(1299, 'x.99', 'omhoog'));
        $this->assertSame(95, PriceRounding::round(50, 'x.95', 'dichtstbij'));
    }

    public function test_price_from_cost_and_factor(): void
    {
        $this->assertSame(1850, PriceRounding::priceFrom(1000, '1.8500', 'cent', 'dichtstbij'));
        $this->assertSame(115, PriceRounding::priceFrom(100, '1.1500', 'cent', 'dichtstbij'));
        $this->assertNull(PriceRounding::priceFrom(null, '2', 'cent', 'dichtstbij'));
        $this->assertNull(PriceRounding::priceFrom(0, '2', 'cent', 'dichtstbij'));
        $this->assertSame(50.0, PriceRounding::marginPct(2000, 1000));
        $this->assertNull(PriceRounding::marginPct(null, 1000));
    }

    public function test_factor_order(): void
    {
        $categories = ['third' => ['parent_id' => 'second', 'price_factor' => null], 'second' => ['parent_id' => 'root', 'price_factor' => '2.2000'], 'root' => ['parent_id' => null, 'price_factor' => '9.0000']];

        $this->assertSame(['factor' => '3', 'source' => 'artikel'], PriceFactors::resolve('3', 's', 'third', $categories, ['s' => '1.5'], '2'));
        $this->assertSame(['factor' => '1.5', 'source' => 'leverancier'], PriceFactors::resolve(null, 's', 'third', $categories, ['s' => '1.5'], '2'));
        $this->assertSame(['factor' => '2.2000', 'source' => 'categorie'], PriceFactors::resolve(null, 'x', 'third', $categories, ['s' => '1.5'], '2'));
        $this->assertSame(['factor' => '2', 'source' => 'standaard'], PriceFactors::resolve(null, null, null, $categories, [], '2'));
        $this->assertNull(PriceFactors::resolve(null, null, null, [], [], null));
    }
}
