<?php

namespace App\Domains\Purchasing;

/**
 * The cheapest way to cover a need with the purchase packs of a supplier (TAK-0030): the loose article (in multiples of
 * the order quantity) counts as one more pack. The plan covers at least the need; a tie goes to the fewer pieces. Bag of 10
 * and box of 40, need 60: one box and two bags.
 */
final class PackPlan
{
    /** Beyond this many pieces the plan is not worth the work: the caller keeps the plain proposal. */
    public const int MAX_NEED = 5000;

    /**
     * Need is in whole pieces (base units); every pack comes with its price; null means no plan.
     *
     * @param  list<array{name: string, qty: int, supplier_sku: string, cost_cents: int}>  $packs
     * @return list<array{name: string, qty: int, supplier_sku: string, cost_cents: int, count: int}>|null
     */
    public static function cheapest(int $need, array $packs): ?array
    {
        if ($need <= 0 || $need > self::MAX_NEED || $packs === []) {
            return null;
        }
        $quantities = array_column($packs, 'qty');
        $largest = max($quantities);
        // A pack of zero pieces or one far beyond the cap makes no sensible plan (and would blow up the table).
        if (min($quantities) < 1 || $largest > self::MAX_NEED) {
            return null;
        }
        $limit = $need + $largest;
        // best[pieces] = [cost, last pack index] for exactly that many pieces; unreachable pieces stay null.
        /** @var array<int, array{0: int, 1: int}|null> $best */
        $best = array_fill(0, $limit + 1, null);
        $best[0] = [0, -1];
        for ($pieces = 1; $pieces <= $limit; $pieces++) {
            foreach ($packs as $index => $pack) {
                $before = $pieces - $pack['qty'];
                if ($before < 0 || $best[$before] === null) {
                    continue;
                }
                $cost = $best[$before][0] + $pack['cost_cents'];
                if ($best[$pieces] === null || $cost < $best[$pieces][0]) {
                    $best[$pieces] = [$cost, $index];
                }
            }
        }
        $choice = null;
        $choiceCost = 0;
        for ($pieces = $need; $pieces <= $limit; $pieces++) {
            $entry = $best[$pieces];
            if ($entry !== null && ($choice === null || $entry[0] < $choiceCost)) {
                $choice = $pieces;
                $choiceCost = $entry[0];
            }
        }
        if ($choice === null) {
            return null;
        }
        $counts = [];
        $pieces = $choice;
        while ($pieces > 0) {
            $index = $best[$pieces][1] ?? -1;
            if ($index < 0) {
                return null;
            }
            $counts[$index] = ($counts[$index] ?? 0) + 1;
            $pieces -= $packs[$index]['qty'];
        }
        $plan = [];
        foreach ($counts as $index => $count) {
            $plan[] = [...$packs[$index], 'count' => $count];
        }
        usort($plan, static fn (array $left, array $right): int => $right['qty'] <=> $left['qty']);

        return $plan;
    }
}
