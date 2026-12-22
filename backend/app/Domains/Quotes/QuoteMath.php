<?php

namespace App\Domains\Quotes;

use App\Domains\Invoices\InvoiceMath;
use App\Support\Money;

/**
 * The money core of a quote (ADR 0016, ADR 0070), in whole cents. The totals use the invoice core (InvoiceMath) so a
 * quote and the invoice made from it always agree: section materiaal counts as revenue group producten, arbeid as
 * arbeid, an installation post and overig as overig. An option only counts when it is selected. Prices are excl. VAT.
 *
 * @phpstan-type QuoteMathLine array{section: string, quantity_hundredths: int, unit_price_cents: int, vat_rate: int, optional?: bool, selected?: bool, discount_type?: string|null, discount_bp?: int|null, discount_cents?: int|null}
 * @phpstan-type QuoteTotals array{subtotal_cents: int, discount_total_cents: int, excl_cents: int, vat_cents: int, total_cents: int, vat: list<array{rate: int, excl_cents: int, vat_cents: int}>, sections: list<array{section: string, amount_cents: int}>}
 */
final class QuoteMath
{
    public const array GROUP_OF = ['materiaal' => 'producten', 'arbeid' => 'arbeid', 'post' => 'overig', 'overig' => 'overig'];

    /**
     * @param  list<QuoteMathLine>  $lines
     * @return QuoteTotals
     */
    public static function totals(array $lines, string $discountType, int $discountBp, int $discountCents, bool $reverseCharge): array
    {
        $mathLines = [];
        $sections = [];
        foreach ($lines as $line) {
            if (($line['optional'] ?? false) && ! ($line['selected'] ?? false)) {
                continue;
            }
            $mathLines[] = [
                'quantity_hundredths' => $line['quantity_hundredths'],
                'unit_price_cents' => LineDiscount::netUnitCents($line['unit_price_cents'], $line['discount_type'] ?? null, $line['discount_bp'] ?? null, $line['discount_cents'] ?? null),
                'vat_rate' => $line['vat_rate'],
                'revenue_group' => self::GROUP_OF[$line['section']] ?? 'overig',
            ];
            $sections[$line['section']] = ($sections[$line['section']] ?? 0) + LineDiscount::amount($line);
        }
        $totals = InvoiceMath::totals($mathLines, false, $discountType === 'amount' ? 'amount' : 'pct', $discountBp, $discountCents, $reverseCharge);
        $sectionRows = [];
        foreach (array_keys(Quote::SECTIONS) as $section) {
            if (isset($sections[$section])) {
                $sectionRows[] = ['section' => $section, 'amount_cents' => $sections[$section]];
            }
        }

        return [
            'subtotal_cents' => $totals['subtotal_cents'],
            'discount_total_cents' => $totals['discount_total_cents'],
            'excl_cents' => $totals['excl_cents'],
            'vat_cents' => $totals['vat_cents'],
            'total_cents' => $totals['total_cents'],
            'vat' => $totals['vat'],
            'sections' => $sectionRows,
        ];
    }

    /**
     * The deposit incl. VAT: a percentage of the total, or a fixed amount that is never more than the total. 0 = none.
     */
    public static function deposit(bool $on, string $type, int $bp, int $cents, int $totalCents): int
    {
        if (! $on || $totalCents <= 0) {
            return 0;
        }
        $amount = $type === 'amount' ? min(max(0, $cents), $totalCents) : Money::mulDiv($totalCents, max(0, min($bp, Money::WHOLE_BP)), Money::WHOLE_BP);

        return max(0, $amount);
    }

    /**
     * Spreads a deposit (incl. VAT) over the VAT rates of the quote in proportion to their share of the total. Per rate
     * the net amount is chosen so that net + VAT (rounded) is exactly the gross part where possible; the gross parts
     * always add up to the deposit.
     *
     * @param  list<array{rate: int, excl_cents: int, vat_cents: int}>  $vatRows
     * @return list<array{rate: int, net_cents: int, gross_cents: int}>
     */
    public static function depositSplit(int $deposit, array $vatRows): array
    {
        $weights = [];
        foreach ($vatRows as $row) {
            $gross = $row['excl_cents'] + $row['vat_cents'];
            if ($gross > 0) {
                $weights[$row['rate']] = $gross;
            }
        }
        if ($deposit <= 0 || $weights === []) {
            return [];
        }
        $parts = [];
        foreach (InvoiceMath::allocate($deposit, $weights) as $rate => $gross) {
            if ($gross === 0) {
                continue;
            }
            $guess = Money::mulDiv($gross, 100, 100 + $rate);
            $net = $guess;
            foreach ([0, -1, 1, -2, 2] as $step) {
                if ($guess + $step + Money::vatOf($guess + $step, $rate) === $gross) {
                    $net = $guess + $step;
                    break;
                }
            }
            $parts[] = ['rate' => $rate, 'net_cents' => $net, 'gross_cents' => $gross];
        }

        return $parts;
    }
}
