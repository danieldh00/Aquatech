<?php

namespace App\Domains\Invoices;

use App\Support\Money;

/**
 * The money core of an invoice (ADR 0016, ADR 0050): line amounts, discount, VAT per rate and the totals per revenue
 * category, all in whole cents. Rounding follows ADR 0009 (half a cent away from zero); a discount is spread over the
 * rates with the largest-remainder method, so no cent is lost and a credit is the exact mirror of the invoice.
 *
 * Prices are excluding VAT, or including VAT when the invoice has `prices_incl` (a webshop order of a private customer):
 * then the VAT per rate is the VAT inside the total of that rate, exactly as the shop computed it.
 *
 * @phpstan-type MathLine array{quantity_hundredths: int, unit_price_cents: int, vat_rate: int, revenue_group: string, is_deposit?: bool}
 * @phpstan-type VatRow array{rate: int, excl_cents: int, vat_cents: int}
 * @phpstan-type CategoryRow array{group: string, rate: int, excl_cents: int, vat_cents: int}
 * @phpstan-type Totals array{subtotal_cents: int, discount_total_cents: int, excl_cents: int, vat_cents: int, total_cents: int, vat: list<VatRow>, categories: list<CategoryRow>}
 */
final class InvoiceMath
{
    public const array VAT_RATES = [21, 9, 0];

    public const array GROUPS = ['producten' => 'Producten', 'arbeid' => 'Arbeid', 'overig' => 'Overig'];

    /** The amount of one line: quantity (hundredths) x price per unit, rounded to a cent. */
    public static function lineAmount(int $quantityHundredths, int $unitPriceCents): int
    {
        return Money::mulDiv($quantityHundredths, $unitPriceCents, 100);
    }

    /**
     * @param  list<MathLine>  $lines
     * @param  'pct'|'amount'  $discountType
     * @return Totals
     */
    public static function totals(array $lines, bool $pricesIncl, string $discountType = 'pct', int $discountBp = 0, int $discountCents = 0, bool $reverseCharge = false): array
    {
        $subtotal = 0;
        $regular = 0;
        /** @var array<string, int> $buckets category key => amount of the regular lines */
        $buckets = [];
        /** @var array<string, int> $deposits category key => amount of deposit lines (outside the discount) */
        $deposits = [];
        foreach ($lines as $line) {
            $rate = $reverseCharge ? 0 : $line['vat_rate'];
            $key = self::key($line['revenue_group'], $rate);
            $amount = self::lineAmount($line['quantity_hundredths'], $line['unit_price_cents']);
            $subtotal += $amount;
            if ($line['is_deposit'] ?? false) {
                $deposits[$key] = ($deposits[$key] ?? 0) + $amount;
            } else {
                $regular += $amount;
                $buckets[$key] = ($buckets[$key] ?? 0) + $amount;
            }
        }

        $discount = self::discount($regular, $discountType, $discountBp, $discountCents);
        $shares = self::discountShares($discount, $buckets, $discountType, $discountBp);

        /** @var array<string, int> $bases category key => amount after discount, in the price mode of the invoice */
        $bases = [];
        foreach ($buckets as $key => $amount) {
            $bases[$key] = $amount - ($shares[$key] ?? 0);
        }
        foreach ($deposits as $key => $amount) {
            $bases[$key] = ($bases[$key] ?? 0) + $amount;
        }

        /** @var array<int, array<string, int>> $byRate rate => category key => base */
        $byRate = [];
        foreach ($bases as $key => $base) {
            $byRate[self::rateOf($key)][$key] = $base;
        }
        krsort($byRate);

        $vatRows = [];
        $categories = [];
        foreach ($byRate as $rate => $rateBases) {
            $base = array_sum($rateBases);
            $vat = $pricesIncl ? Money::vatInside($base, $rate) : Money::vatOf($base, $rate);
            $excl = $pricesIncl ? $base - $vat : $base;
            $vatRows[] = ['rate' => $rate, 'excl_cents' => $excl, 'vat_cents' => $vat];
            // The VAT of a rate spread over its categories, so the categories add up to the rate exactly.
            $vatShares = $pricesIncl ? self::allocate($vat, $rateBases) : self::rateShares($vat, $rateBases, $rate, 100);
            foreach ($rateBases as $key => $categoryBase) {
                $categoryVat = $vatShares[$key] ?? 0;
                $categories[$key] = [
                    'group' => self::groupOf($key),
                    'rate' => $rate,
                    'excl_cents' => $pricesIncl ? $categoryBase - $categoryVat : $categoryBase,
                    'vat_cents' => $categoryVat,
                ];
            }
        }
        ksort($categories);

        $excl = array_sum(array_column($vatRows, 'excl_cents'));
        $vatTotal = array_sum(array_column($vatRows, 'vat_cents'));

        return [
            'subtotal_cents' => $subtotal,
            'discount_total_cents' => $discount,
            'excl_cents' => $excl,
            'vat_cents' => $vatTotal,
            'total_cents' => $excl + $vatTotal,
            'vat' => $vatRows,
            'categories' => array_values($categories),
        ];
    }

    /**
     * The discount over the regular lines: a percentage (basis points) or a fixed amount that is never more than the
     * regular amount and follows its sign (a credit gets a negative discount).
     */
    public static function discount(int $regular, string $type, int $bp, int $cents): int
    {
        if ($type === 'amount') {
            $amount = min(max($cents, 0), abs($regular));

            return $regular < 0 ? -$amount : $amount;
        }

        return Money::mulDiv($regular, max(0, min($bp, Money::WHOLE_BP)), Money::WHOLE_BP);
    }

    /**
     * The discount per category. A percentage is taken from every category itself (as the old app did per line); a
     * fixed amount is spread over the categories in proportion.
     *
     * @param  array<string, int>  $buckets  category key => amount of the regular lines
     * @return array<string, int>
     */
    private static function discountShares(int $discount, array $buckets, string $type, int $bp): array
    {
        if ($type === 'amount') {
            return self::allocate($discount, $buckets);
        }

        return self::rateShares($discount, $buckets, max(0, min($bp, Money::WHOLE_BP)), Money::WHOLE_BP);
    }

    /**
     * A known total that is a fixed rate (numerator / denominator) of a set of amounts, split per amount: every share
     * is the rate over its own amount, and the few cents of rounding between those and the total go one by one to the
     * largest amounts. Spreading the total in proportion (allocate) instead goes wrong when positive and negative
     * amounts almost cancel out: the rounding of the small total is then multiplied into every large amount.
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, int>  $amounts
     * @return array<TKey, int>
     */
    public static function rateShares(int $total, array $amounts, int $numerator, int $denominator): array
    {
        $shares = array_map(static fn (int $amount): int => Money::mulDiv($amount, $numerator, $denominator), $amounts);
        $left = $total - array_sum($shares);
        if ($left === 0 || $amounts === []) {
            return $shares;
        }
        $sizes = array_map('abs', $amounts);
        arsort($sizes);
        $step = $left < 0 ? -1 : 1;
        while ($left !== 0) {
            foreach (array_keys($sizes) as $key) {
                if ($left === 0) {
                    break;
                }
                $shares[$key] += $step;
                $left -= $step;
            }
        }

        return $shares;
    }

    /**
     * Spreads a total over weights in proportion (largest-remainder method): the shares always add up to the total.
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, int>  $weights
     * @return array<TKey, int>
     */
    public static function allocate(int $total, array $weights): array
    {
        $sum = array_sum($weights);
        if ($weights === [] || $total === 0) {
            return array_map(static fn (): int => 0, $weights);
        }
        if ($sum === 0) {
            $shares = array_map(static fn (): int => 0, $weights);
            $shares[array_key_first($weights)] = $total;

            return $shares;
        }
        $shares = [];
        $remainders = [];
        foreach ($weights as $key => $weight) {
            $exact = $total * $weight;
            $shares[$key] = intdiv($exact, $sum);
            $remainders[$key] = abs($exact % $sum);
        }
        $left = $total - array_sum($shares);
        arsort($remainders);
        $step = $left < 0 ? -1 : 1;
        foreach (array_keys($remainders) as $key) {
            if ($left === 0) {
                break;
            }
            $shares[$key] += $step;
            $left -= $step;
        }

        return $shares;
    }

    public static function key(string $group, int $rate): string
    {
        return (array_key_exists($group, self::GROUPS) ? $group : 'producten').':'.$rate;
    }

    private static function rateOf(string $key): int
    {
        return (int) explode(':', $key)[1];
    }

    private static function groupOf(string $key): string
    {
        return explode(':', $key)[0];
    }
}
