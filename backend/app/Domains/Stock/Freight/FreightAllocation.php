<?php

namespace App\Domains\Stock\Freight;

use App\Domains\Stock\Quantity;

/**
 * Spreads a freight amount over the lines of one shipment (ADR 0120, as in the old application), in whole cents:
 * - lines with a percentage get quantity x purchase price x percentage;
 * - the rest of the invoice goes to the lines per freight unit, by loading metres: quantity / units per freight unit
 *   x loading metres of that unit;
 * - without lines per freight unit, or when the percentage part is larger than the invoice, the whole invoice is
 *   spread by purchase value (by quantity when no line has a known price).
 * The total is always exactly the invoice amount: a rounding difference goes to the largest share.
 *
 * @phpstan-type AllocationRule array{mode: string, pct_bp: int, per_quantity: int|null, ldm: string|null}
 * @phpstan-type AllocationLine array{id: string, quantity: int, unit_cost_cents: int|null, rule: AllocationRule}
 */
final class FreightAllocation
{
    public const string BY_RULES = 'regels';

    public const string BY_VALUE = 'inkoopwaarde';

    /**
     * @param  list<AllocationLine>  $lines  quantity in ten-thousandths, above zero
     * @return array{amounts: array<string, int>, basis: string}
     */
    public static function allocate(int $amountCents, array $lines): array
    {
        if ($lines === []) {
            return ['amounts' => [], 'basis' => self::BY_RULES];
        }
        $values = array_map(static fn (array $line): float => $line['quantity'] / Quantity::SCALE * ($line['unit_cost_cents'] ?? 0), $lines);
        $parts = array_fill(0, count($lines), 0);
        $percentageTotal = 0;
        $unitIndexes = [];
        foreach ($lines as $index => $line) {
            if ($line['rule']['mode'] === FreightRules::PER_UNIT && $line['rule']['per_quantity'] !== null && $line['rule']['ldm'] !== null) {
                $unitIndexes[] = $index;
            } else {
                $parts[$index] = (int) round($values[$index] * $line['rule']['pct_bp'] / 10000);
                $percentageTotal += $parts[$index];
            }
        }

        $basis = self::BY_RULES;
        if ($unitIndexes === [] || $percentageTotal > $amountCents) {
            $basis = self::BY_VALUE;
            $weights = max($values) > 0 ? $values : array_map(static fn (array $line): float => (float) $line['quantity'], $lines);
            $parts = self::spread($amountCents, $weights);
        } else {
            $shares = [];
            foreach ($unitIndexes as $index) {
                $rule = $lines[$index]['rule'];
                $shares[$index] = $lines[$index]['quantity'] / (int) $rule['per_quantity'] * (float) $rule['ldm'];
            }
            foreach (self::spread($amountCents - $percentageTotal, $shares) as $index => $part) {
                $parts[$index] = $part;
            }
        }

        $difference = $amountCents - array_sum($parts);
        if ($difference !== 0) {
            $largest = 0;
            foreach ($parts as $index => $part) {
                if ($part > $parts[$largest]) {
                    $largest = $index;
                }
            }
            $parts[$largest] += $difference;
        }
        $amounts = [];
        foreach ($lines as $index => $line) {
            $amounts[$line['id']] = $parts[$index];
        }

        return ['amounts' => $amounts, 'basis' => $basis];
    }

    /**
     * An amount in proportion to the weights, each part rounded (the caller corrects the total).
     *
     * @param  array<int, float>  $weights
     * @return array<int, int>
     */
    private static function spread(int $amountCents, array $weights): array
    {
        $total = array_sum($weights);
        $parts = [];
        foreach ($weights as $index => $weight) {
            $parts[$index] = $total > 0 ? (int) round($amountCents * $weight / $total) : 0;
        }

        return $parts;
    }
}
