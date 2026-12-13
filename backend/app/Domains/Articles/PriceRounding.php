<?php

namespace App\Domains\Articles;

use App\Support\Money;

/**
 * Rounding of a sale price that follows the price factor (ADR 0023), in whole cents. Same rules as
 * hub/backend/src/artikelen/price-factor.js (roundPrice).
 */
final class PriceRounding
{
    public const string DEFAULT_MODE = 'cent';

    public const string DEFAULT_DIRECTION = 'dichtstbij';

    public const string UP = 'omhoog';

    /** @var array<string, array{label: string, step?: int, ending?: int}> */
    public const array MODES = [
        'cent' => ['label' => 'Op de cent', 'step' => 1],
        '0.05' => ['label' => 'Op 5 cent', 'step' => 5],
        '0.10' => ['label' => 'Op 10 cent', 'step' => 10],
        '0.50' => ['label' => 'Op 50 cent', 'step' => 50],
        '1.00' => ['label' => 'Op hele euro\'s', 'step' => 100],
        'x.95' => ['label' => 'Eindigend op ,95', 'ending' => 95],
        'x.99' => ['label' => 'Eindigend op ,99', 'ending' => 99],
    ];

    /** @var array<string, string> */
    public const array DIRECTIONS = ['dichtstbij' => 'Naar de dichtstbijzijnde', 'omhoog' => 'Altijd naar boven'];

    /** Smallest and largest price factor. */
    public const float MIN_FACTOR = 0.1;

    public const float MAX_FACTOR = 50.0;

    /**
     * Cost price x factor, rounded half away from zero to a cent and then by the rule. Null without a cost price.
     */
    public static function priceFrom(?int $costCents, string $factor, string $mode, string $direction): ?int
    {
        if ($costCents === null || $costCents <= 0) {
            return null;
        }

        // The factor has four decimals; multiplying in whole numbers keeps 839,70 x 1,15 = 965,655 at 965,66 (a float
        // product is 965,65499... and would round down).
        $tenThousandths = (int) round((float) $factor * 10000);

        return self::round(Money::mulDiv($costCents, $tenThousandths, 10000), $mode, $direction);
    }

    /**
     * Rounds an amount in cents to a step (5 cent, 10 cent, ...) or to an ending (,95 or ,99): the nearest one, or the
     * next one up with direction `omhoog`. Never below one step.
     */
    public static function round(int $cents, string $mode, string $direction): int
    {
        if ($cents <= 0) {
            return 0;
        }
        $rule = self::MODES[$mode] ?? self::MODES[self::DEFAULT_MODE];
        $up = $direction === self::UP;
        if (isset($rule['step'])) {
            $step = $rule['step'];
            $steps = $up ? intdiv($cents + $step - 1, $step) : intdiv($cents + intdiv($step, 2), $step);

            return max($step, $steps * $step);
        }
        $ending = $rule['ending'];
        $low = intdiv($cents - $ending, 100) * 100 + $ending;
        if ($cents - $ending < 0) {
            $low = $ending - 100;
        }
        $high = $low === $cents ? $cents : $low + 100;
        if ($low <= 0 || $up) {
            return $high;
        }

        return $cents - $low <= $high - $cents ? $low : $high;
    }

    /** Margin as a percentage of the sale price, one decimal; null when it cannot be computed. */
    public static function marginPct(?int $saleCents, ?int $costCents): ?float
    {
        if ($saleCents === null || $costCents === null || $saleCents <= 0) {
            return null;
        }

        return round(($saleCents - $costCents) / $saleCents * 100, 1);
    }
}
