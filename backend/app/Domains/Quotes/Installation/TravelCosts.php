<?php

namespace App\Domains\Quotes\Installation;

use App\Domains\Invoices\InvoiceMath;
use App\Domains\Quotes\LineDiscount;
use App\Support\Money;

/**
 * Travel on an Installatie quote (ADR 0172, Melding: TAK-0364): what it costs, and how its amount is spread over the
 * lines so that the total rises by exactly that amount. Whole cents, minutes in hundredths, kilometres in hundredths.
 *
 * @phpstan-type Planned array{days: int, vans: int, installers: int, km_cents: int, hours_cents: int, total_cents: int}
 * @phpstan-type SpreadLine array{quantity_hundredths: int, unit_price_cents: int, discount_type: string, discount_bp: int, discount_cents: int, optional: bool, selected: bool}
 */
final class TravelCosts
{
    /** A working day never gets shorter than this by travelling inside it. */
    private const int MIN_DAY = 6_000;

    /** The minutes of a day that are left for work: the travel comes off only when it counts within the day. */
    public static function workMinutes(int $dayMinutes, int $travelMinutes, bool $travelInDay): int
    {
        return max(self::MIN_DAY, $dayMinutes - ($travelInDay ? $travelMinutes : 0));
    }

    /**
     * Days = planned time / (installers x work time per day), vans = installers / seats, both rounded up unless typed.
     *
     * @return Planned
     */
    public static function plan(int $plannedMinutes, int $installers, ?int $days, ?int $vans, int $workMinutes, int $perVan, int $km, int $travelMinutes, int $kmRateCents, int $travelRateCents): array
    {
        $installers = max(1, $installers);
        $days ??= self::ceil($plannedMinutes, $installers * max(1, $workMinutes));
        $vans ??= self::ceil($installers, max(1, $perVan));
        $kmCents = Money::mulDiv($days * $vans * $km, $kmRateCents, 100);
        $hoursCents = Money::mulDiv($days * $installers * $travelMinutes, $travelRateCents, 6000);

        return ['days' => $days, 'vans' => $vans, 'installers' => $installers, 'km_cents' => $kmCents, 'hours_cents' => $hoursCents, 'total_cents' => $kmCents + $hoursCents];
    }

    /**
     * Whether a line can carry a share of the travel amount: a regular line with a positive net amount.
     *
     * @param  SpreadLine  $line
     */
    public static function carries(array $line): bool
    {
        return ! $line['optional'] && $line['quantity_hundredths'] > 0 && LineDiscount::amount($line) > 0;
    }

    /**
     * The unit prices of the lines with their share of the travel amount. Every regular line with a positive amount gets
     * a share in proportion to its net amount; options get none. The rounding goes to a line with quantity 1. Only when
     * no line has quantity 1 a difference of some cents can stay.
     *
     * @param  list<SpreadLine>  $lines
     * @return list<int> the new unit price per line
     */
    public static function spread(array $lines, int $amount, string $discountType, int $discountBp, int $discountCents): array
    {
        $prices = array_map(static fn (array $line): int => $line['unit_price_cents'], $lines);
        $subtotal = 0;
        $weights = [];
        foreach ($lines as $index => $line) {
            $net = LineDiscount::amount($line);
            if (! $line['optional'] || $line['selected']) {
                $subtotal += $net;
            }
            if (self::carries($line)) {
                $weights[$index] = $net;
            }
        }
        $after = static fn (int $total): int => $total - InvoiceMath::discount($total, $discountType === 'amount' ? 'amount' : 'pct', $discountBp, $discountCents);
        if ($amount <= 0 || $weights === [] || ($discountType !== 'amount' && $discountBp >= Money::WHOLE_BP)) {
            return $prices;
        }
        // The rise of the subtotal that, after the discount of the quote, leaves exactly the travel amount.
        $target = $after($subtotal) + $amount;
        $rate = $discountType === 'amount' ? Money::WHOLE_BP : Money::WHOLE_BP - $discountBp;
        $rise = self::solve(static fn (int $extra): int => $after($subtotal + $extra), $target, Money::mulDiv($amount, Money::WHOLE_BP, $rate));

        $left = $rise;
        $single = null;
        foreach (InvoiceMath::allocate($rise, $weights) as $index => $share) {
            $line = $lines[$index];
            $wanted = $weights[$index] + $share;
            $netUnit = Money::mulDiv($wanted, 100, $line['quantity_hundredths']);
            $prices[$index] = self::gross($netUnit, $line);
            $left -= LineDiscount::amount([...$line, 'unit_price_cents' => $prices[$index]]) - $weights[$index];
            if ($line['quantity_hundredths'] === 100 && ($single === null || $weights[$index] > $weights[$single])) {
                $single = $index;
            }
        }
        if ($left !== 0 && $single !== null) {
            $line = $lines[$single];
            $prices[$single] = self::gross(LineDiscount::amount([...$line, 'unit_price_cents' => $prices[$single]]) + $left, $line);
        }

        return array_values($prices);
    }

    /**
     * The gross unit price that gives this net price after the discount of the line.
     *
     * @param  SpreadLine  $line
     */
    private static function gross(int $net, array $line): int
    {
        if (! LineDiscount::has($line['discount_type'], $line['discount_bp'], $line['discount_cents'])) {
            return $net;
        }
        if ($line['discount_type'] === 'amount') {
            return $net + $line['discount_cents'];
        }

        return self::solve(
            static fn (int $gross): int => LineDiscount::netUnitCents($gross, 'pct', $line['discount_bp'], 0),
            $net,
            Money::mulDiv($net, Money::WHOLE_BP, max(1, Money::WHOLE_BP - $line['discount_bp'])),
        );
    }

    /**
     * The value near the guess for which a function that rises by at most 1 per step gives the target.
     *
     * @param  callable(int): int  $of
     */
    private static function solve(callable $of, int $target, int $guess): int
    {
        for ($steps = 0; $steps < 200; $steps++) {
            $difference = $target - $of($guess);
            if ($difference === 0) {
                return $guess;
            }
            $guess += $difference;
        }

        return $guess;
    }

    private static function ceil(int $value, int $by): int
    {
        return $value <= 0 ? 0 : intdiv($value + $by - 1, $by);
    }
}
