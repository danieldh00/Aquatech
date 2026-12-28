<?php

namespace Tests\Unit\Pariteit;

use App\Domains\Webshop\Checkout\CheckoutCarts;
use App\Domains\Webshop\Checkout\CheckoutTotals;
use App\Domains\Webshop\Checkout\ShippingQuote;
use App\Domains\Webshop\ShippingSettings;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type CheckoutCart from CheckoutCarts
 * @phpstan-import-type Shipping from ShippingSettings
 *
 * @phpstan-type GoldenCase array{input: array{config: Shipping, cart: CheckoutCart, country: string, business: bool, vat_number: string, approved_vat_number: string}, quote: array{weight_grams: int, countries: list<array{code: string, name: string}>, options: list<array<string, mixed>>, default_method: string}, totals: array<string, array{shipping: array{price: float|int, price_excl: float|int, vat_rate: int}, shifted: bool, other_number: bool, total: float|int, by_rate: list<array{rate: int, excl: float|int, vat: float|int, incl: float|int}>}>}
 *
 * Parity of the checkout money with the old storefront (Melding: TAK-0181): for generated settings, carts, countries and
 * VAT numbers the shipping options (prices, free from, blocked reasons, lead times, shipping classes) and the totals per
 * option (shipping incl./excl. VAT, VAT shift, totals per rate) must be what the old shop computed, cent for cent and
 * character for character. The golden file comes from the old code itself (scripts/omzetting/pariteit/afrekenen.mjs).
 */
final class AfrekenenTest extends TestCase
{
    /** @var list<GoldenCase> */
    private array $cases;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var array{cases: list<GoldenCase>} $decoded */
        $decoded = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/afrekenen.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->cases = $decoded['cases'];
    }

    public function test_the_shipping_options_match_the_old_shop(): void
    {
        $this->assertCount(200, $this->cases);
        foreach ($this->cases as $index => $case) {
            $input = $case['input'];
            $quote = ShippingQuote::quote($input['cart'], $input['config'], $input['country']);
            $this->assertSame($case['quote']['weight_grams'], $quote['weight_grams'], "case {$index}");
            $this->assertSame($case['quote']['countries'], $quote['countries'], "case {$index}");
            // Deliberately different: the price is the amount that is charged, at most a cent off (Melding: TAK-0546).
            $expected = array_map(static function (array $option): array {
                $price = $option['price'];

                return [...$option, 'price' => is_int($price) || is_float($price) ? ShippingQuote::charged((int) round($price * 100)) / 100 : $price];
            }, $case['quote']['options']);
            $this->assertEquals($expected, $quote['options'], "case {$index}");
            $this->assertSame($case['quote']['default_method'], ShippingQuote::defaultMethod($quote['options']), "case {$index}");
        }
    }

    public function test_the_totals_per_option_match_the_old_shop(): void
    {
        $checked = 0;
        foreach ($this->cases as $index => $case) {
            $input = $case['input'];
            foreach (ShippingQuote::quote($input['cart'], $input['config'], $input['country'])['options'] as $option) {
                if (! $option['available']) {
                    continue;
                }
                $expected = $case['totals'][$option['method']];
                $price = array_column($case['quote']['options'], 'price', 'method')[$option['method']] ?? 0;
                if (! $input['business'] && is_numeric($price) && ShippingQuote::charged((int) round($price * 100)) !== (int) round($price * 100)) {
                    // The old shop showed a cent more or less here than the order charged (Melding: TAK-0546).
                    continue;
                }
                $totals = CheckoutTotals::of($input['cart'], $option, $input['business'], $input['country'], $input['vat_number'], $input['approved_vat_number']);
                $this->assertEqualsWithDelta($expected['shipping'], $totals['shipping'], 0.011, "case {$index} {$option['method']}");
                $this->assertSame($expected['shifted'], $totals['shifted'], "case {$index} {$option['method']}");
                $this->assertSame($expected['other_number'], $totals['other_number'], "case {$index} {$option['method']}");
                $this->assertEquals($expected['total'], $totals['total'], "case {$index} {$option['method']}");
                $this->assertEquals($expected['by_rate'], $totals['by_rate'], "case {$index} {$option['method']}");
                $checked++;
            }
        }
        // Enough options were available to mean something.
        $this->assertGreaterThan(150, $checked);
    }
}
