<?php

namespace Tests\Unit\Domains\Webshop;

use App\Domains\Webshop\CategoryDiscounts;
use App\Domains\Webshop\Promo;
use App\Domains\Webshop\ShopPricer;
use App\Domains\Webshop\WholesaleTerms;
use Tests\TestCase;

/**
 * The pure parts of the price rules: promo, wholesale terms, category discount and totals.
 */
final class PriceRulesTest extends TestCase
{
    public function test_promo_applies_only_inside_its_days(): void
    {
        $promo = new Promo(Promo::KIND_PCT, -1500, '2026-12-10', '2026-12-20');

        $this->assertSame('gepland', $promo->status('2026-12-09'));
        $this->assertSame('actief', $promo->status('2026-12-20'));
        $this->assertSame('verlopen', $promo->status('2026-12-21'));
        $this->assertSame(['price' => 850, 'active' => true, 'lowered' => true, 'percent' => 15], Promo::apply(1000, $promo, '2026-12-15'));
        $this->assertSame(1000, Promo::apply(1000, $promo, '2026-12-21')['price']);
        // A raise is active but not lowered (invisible as an offer); never below one cent.
        $this->assertFalse(Promo::apply(1000, new Promo(Promo::KIND_AMOUNT, 250, null, null), '2026-12-15')['lowered']);
        $this->assertSame(1, Promo::apply(1000, new Promo(Promo::KIND_AMOUNT, -5000, null, null), '2026-12-15')['price']);
    }

    public function test_wholesale_terms(): void
    {
        $terms = new WholesaleTerms(6, 10, WholesaleTerms::tiersFrom([['min_qty' => 50, 'discount_bp' => 1000], ['min_qty' => 20, 'discount_bp' => 500], ['bad' => 1]]));

        $this->assertSame(12, $terms->minimum());
        $this->assertNotNull($terms->problem(6));
        $this->assertNotNull($terms->problem(13));
        $this->assertNull($terms->problem(18));
        $this->assertSame(0, $terms->tierDiscount(19));
        $this->assertSame(500, $terms->tierDiscount(20));
        $this->assertSame(1000, $terms->tierDiscount(60));
        $this->assertSame(20, $terms->tiers[0]['min_qty']);
    }

    public function test_deepest_category_with_a_discount_wins(): void
    {
        $categories = ['root' => ['parent_id' => null], 'mid' => ['parent_id' => 'root'], 'leaf' => ['parent_id' => 'mid']];
        $discounts = new CategoryDiscounts($categories, ['root' => 500, 'mid' => 1000]);

        $this->assertSame(1000, $discounts->for('leaf'));
        $this->assertSame(500, $discounts->for('root'));
        $this->assertSame(0, $discounts->for(null));
        $this->assertSame(0, CategoryDiscounts::none()->for('leaf'));
    }

    public function test_totals_per_rate(): void
    {
        $line = fn (int $rate, int $excl, int $incl): array => ['vat_rate' => $rate, 'line_excl_cents' => $excl, 'line_incl_cents' => $incl];
        /** @phpstan-ignore argument.type (only the fields the totals read) */
        $private = ShopPricer::totals([$line(21, 0, 1210), $line(9, 0, 109), $line(21, 0, 121)], false);
        $this->assertSame([['rate' => 21, 'excl_cents' => 1100, 'vat_cents' => 231, 'incl_cents' => 1331], ['rate' => 9, 'excl_cents' => 100, 'vat_cents' => 9, 'incl_cents' => 109]], $private['by_rate']);
        $this->assertSame(1440, $private['incl_cents']);
        /** @phpstan-ignore argument.type */
        $business = ShopPricer::totals([$line(21, 333, 0), $line(21, 333, 0)], true);
        $this->assertSame(['rate' => 21, 'excl_cents' => 666, 'vat_cents' => 140, 'incl_cents' => 806], $business['by_rate'][0]);
    }
}
