<?php

namespace Tests\Unit\Pariteit;

use App\Domains\Articles\PriceRounding;
use App\Domains\Invoices\InvoiceMath;
use App\Domains\Quotes\QuoteMath;
use App\Domains\Webshop\Promo;
use App\Support\Money;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-type VatRows list<array{rate: int, excl_cents: int, vat_cents: int}>
 * @phpstan-type Discount array{type: 'pct'|'amount', bp: int, cents: int}
 * @phpstan-type InvoiceCase array{input: array{lines: list<array{quantity_hundredths: int, unit_price_cents: int, vat_rate: int, revenue_group: string, is_deposit?: bool}>, discount: Discount}, old: array{subtotal_cents: int, discount_total_cents: int, excl_cents: int, vat_cents: int, total_cents: int, vat: VatRows, categories: list<array{group: string, rate: int, excl_cents: int, vat_cents: int}>}}
 * @phpstan-type QuoteCase array{input: array{lines: list<array{section: string, quantity_hundredths: int, unit_price_cents: int, vat_rate: int, optional?: bool, selected?: bool}>, discount: Discount, reverse_charge: bool, deposit: array{on: bool, type: string, bp: int, cents: int}}, old: array{subtotal_cents: int, discount_total_cents: int, excl_cents: int, vat_cents: int, total_cents: int, vat: VatRows, sections: list<array{section: string, amount_cents: int}>, deposit_cents: int, deposit_split: list<array{rate: int, net_cents: int, gross_cents: int}>}}
 * @phpstan-type PriceFactorCase array{input: array{cost_cents: int, factor: string, mode: string, direction: string}, old: array{price_cents: ?int}}
 * @phpstan-type PromoCase array{input: array{regular_cents: int, kind: string, value: int}, old: array{price_cents: int, lowered: bool, percent: int}}
 * @phpstan-type WholesaleCase array{input: array{base_cents: int, qty: int, tiers: list<array{min_qty: int, discount_bp: int}>, customer_bp: int, category_bp: int}, old: array{unit_cents: int, discount_bp: int, source: string}}
 *
 * Parity of the money cores with the old app (hub/). The golden file holds generated cases with the outcome of the old
 * JavaScript cores (scripts/omzetting/pariteit/rekenkernen.mjs); the new PHP cores must give the same amounts.
 *
 * Exact, always: subtotal, discount and amount excl. VAT of invoices and quotes, quote sections, sale price from the
 * price factor, promo price. Allowed difference (ADR 0009, deliberate): at most 1 cent in the VAT per rate and the
 * total, because the old app took the VAT over an unrounded base per rate ("12,345 x 21%") while the new app takes it
 * over the rounded base shown on the document, so every VAT row is exactly 21% (or 9%) of the amount next to it. For
 * the same reason the VAT per revenue category (Visma export) may differ by 1 cent: the new app spreads the VAT of a
 * rate over its categories so they add up to the VAT row. Wholesale: the old app rounded 712,55 x 0,9 = 641,295 down
 * through a float error; the new app rounds an exact half cent away from zero.
 */
final class RekenkernenTest extends TestCase
{
    /** @var array<mixed>|null */
    private static ?array $golden = null;

    /**
     * The golden cases of one family; the caller states their shape.
     *
     * @return array<mixed>
     */
    private static function cases(string $family): array
    {
        if (self::$golden === null) {
            $decoded = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/rekenkernen.json'), true, 512, JSON_THROW_ON_ERROR);
            self::$golden = is_array($decoded) ? $decoded : [];
        }
        $cases = self::$golden[$family] ?? [];
        self::assertIsArray($cases);
        self::assertNotEmpty($cases, "no golden cases for {$family}");

        return $cases;
    }

    public function test_invoice_totals_match_the_old_app(): void
    {
        /** @var list<InvoiceCase> $cases */
        $cases = self::cases('invoice_totals');
        foreach ($cases as $index => $case) {
            $input = $case['input'];
            $old = $case['old'];
            $discount = $input['discount'];
            $new = InvoiceMath::totals($input['lines'], false, $discount['type'], $discount['bp'], $discount['cents']);
            $label = "invoice case {$index}";

            $this->assertSame($old['subtotal_cents'], $new['subtotal_cents'], "{$label}: subtotal");
            $this->assertSame($old['discount_total_cents'], $new['discount_total_cents'], "{$label}: discount");
            $this->assertSame($old['excl_cents'], $new['excl_cents'], "{$label}: excl. VAT");
            $this->assertWithinCent($old['vat_cents'], $new['vat_cents'], "{$label}: VAT");
            $this->assertWithinCent($old['total_cents'], $new['total_cents'], "{$label}: total");
            $this->assertVatRows($old['vat'], $new['vat'], $label);
            $this->assertConsistent($new, $label);

            $this->assertCount(count($old['categories']), $new['categories'], "{$label}: categories");
            foreach ($new['categories'] as $position => $category) {
                $oldCategory = $old['categories'][$position];
                $this->assertSame([$oldCategory['group'], $oldCategory['rate']], [$category['group'], $category['rate']], "{$label}: category order");
                $this->assertWithinCent($oldCategory['excl_cents'], $category['excl_cents'], "{$label}: category excl");
                $this->assertWithinCent($oldCategory['vat_cents'], $category['vat_cents'], "{$label}: category VAT");
            }
        }
    }

    public function test_quote_totals_and_deposit_match_the_old_app(): void
    {
        /** @var list<QuoteCase> $cases */
        $cases = self::cases('quote_totals');
        foreach ($cases as $index => $case) {
            $input = $case['input'];
            $old = $case['old'];
            $discount = $input['discount'];
            $new = QuoteMath::totals($input['lines'], $discount['type'], $discount['bp'], $discount['cents'], $input['reverse_charge']);
            $label = "quote case {$index}";

            $this->assertSame($old['subtotal_cents'], $new['subtotal_cents'], "{$label}: subtotal");
            $this->assertSame($old['discount_total_cents'], $new['discount_total_cents'], "{$label}: discount");
            $this->assertSame($old['excl_cents'], $new['excl_cents'], "{$label}: excl. VAT");
            $this->assertWithinCent($old['vat_cents'], $new['vat_cents'], "{$label}: VAT");
            $this->assertWithinCent($old['total_cents'], $new['total_cents'], "{$label}: total");
            $this->assertVatRows($old['vat'], $new['vat'], $label);
            $this->assertConsistent($new, $label);
            $this->assertEqualsCanonicalizing($old['sections'], $new['sections'], "{$label}: sections");

            $deposit = $input['deposit'];
            $amount = QuoteMath::deposit($deposit['on'], $deposit['type'], $deposit['bp'], $deposit['cents'], $new['total_cents']);
            $this->assertWithinCent($old['deposit_cents'], $amount, "{$label}: deposit");
            $split = QuoteMath::depositSplit($amount, $new['vat']);
            $this->assertSame(array_column($old['deposit_split'], 'rate'), array_column($split, 'rate'), "{$label}: deposit rates");
            $this->assertSame($amount, array_sum(array_column($split, 'gross_cents')), "{$label}: deposit split adds up");
            foreach ($split as $position => $part) {
                $this->assertLessThanOrEqual(2, abs($old['deposit_split'][$position]['gross_cents'] - $part['gross_cents']), "{$label}: deposit part");
            }
        }
    }

    public function test_sale_price_from_price_factor_matches_the_old_app(): void
    {
        /** @var list<PriceFactorCase> $cases */
        $cases = self::cases('price_factor');
        foreach ($cases as $index => $case) {
            $input = $case['input'];
            $this->assertSame(
                $case['old']['price_cents'],
                PriceRounding::priceFrom($input['cost_cents'], $input['factor'], $input['mode'], $input['direction']),
                "price factor case {$index}: ".json_encode($input),
            );
        }
    }

    public function test_promo_price_matches_the_old_app(): void
    {
        /** @var list<PromoCase> $cases */
        $cases = self::cases('promo');
        foreach ($cases as $index => $case) {
            $input = $case['input'];
            $applied = Promo::apply($input['regular_cents'], new Promo($input['kind'], $input['value'], null, null), '2026-12-13');
            $this->assertSame(
                [$case['old']['price_cents'], $case['old']['lowered'], $case['old']['percent']],
                [$applied['price'], $applied['lowered'], $applied['percent']],
                "promo case {$index}: ".json_encode($input),
            );
        }
    }

    public function test_wholesale_price_matches_the_old_app(): void
    {
        /** @var list<WholesaleCase> $cases */
        $cases = self::cases('wholesale');
        foreach ($cases as $index => $case) {
            $input = $case['input'];
            $tier = 0;
            foreach ($input['tiers'] as $row) {
                if ($input['qty'] >= $row['min_qty'] && $row['discount_bp'] > $tier) {
                    $tier = $row['discount_bp'];
                }
            }
            // The same choice as ShopPricer: the highest of tier, customer and category, ties in that order.
            $bp = max($tier, $input['customer_bp'], $input['category_bp']);
            $source = $bp === 0 ? '' : ($tier === $bp ? 'staffel' : ($input['customer_bp'] === $bp ? 'klant' : 'categorie'));
            $unit = Money::percentOff($input['base_cents'], $bp);
            $label = "wholesale case {$index}";
            $this->assertSame([$case['old']['discount_bp'], $case['old']['source']], [$bp, $source], $label);
            if ($unit !== $case['old']['unit_cents']) {
                // Only an exact half cent, which the old float arithmetic sometimes rounded down.
                $this->assertSame(1, abs($unit - $case['old']['unit_cents']), $label);
                $this->assertSame(Money::WHOLE_BP, ($input['base_cents'] * (Money::WHOLE_BP - $bp) * 2) % (2 * Money::WHOLE_BP), "{$label}: not a half cent");
            }
        }
    }

    /** Old and new amounts may differ by at most one cent. */
    private function assertWithinCent(int $old, int $new, string $label): void
    {
        $this->assertLessThanOrEqual(1, abs($old - $new), "{$label}: old {$old}, new {$new}");
    }

    /**
     * The VAT rows: the same rates in the same order, amounts within a cent.
     *
     * @param  list<array{rate: int, excl_cents: int, vat_cents: int}>  $old
     * @param  list<array{rate: int, excl_cents: int, vat_cents: int}>  $new
     */
    private function assertVatRows(array $old, array $new, string $label): void
    {
        $this->assertSame(array_column($old, 'rate'), array_column($new, 'rate'), "{$label}: VAT rates");
        foreach ($new as $position => $row) {
            $this->assertWithinCent($old[$position]['excl_cents'], $row['excl_cents'], "{$label}: base {$row['rate']}%");
            $this->assertWithinCent($old[$position]['vat_cents'], $row['vat_cents'], "{$label}: VAT {$row['rate']}%");
        }
    }

    /**
     * What the new app promises instead of the old float rounding: every VAT row is its rate over the base shown, the
     * rows add up to the totals.
     *
     * @param  array{excl_cents: int, vat_cents: int, total_cents: int, vat: VatRows}  $totals
     */
    private function assertConsistent(array $totals, string $label): void
    {
        foreach ($totals['vat'] as $row) {
            $this->assertSame(Money::vatOf($row['excl_cents'], $row['rate']), $row['vat_cents'], "{$label}: VAT row is {$row['rate']}% of its base");
        }
        $this->assertSame($totals['excl_cents'], array_sum(array_column($totals['vat'], 'excl_cents')), "{$label}: bases add up");
        $this->assertSame($totals['vat_cents'], array_sum(array_column($totals['vat'], 'vat_cents')), "{$label}: VAT adds up");
        $this->assertSame($totals['excl_cents'] + $totals['vat_cents'], $totals['total_cents'], "{$label}: total");
    }
}
