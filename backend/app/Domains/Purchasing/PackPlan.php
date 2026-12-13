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
    public const int MAX_NEED = 50000;

    /**
     * @param  int  $need  whole pieces (base units) to cover
     * @param  list<array{name: string, qty: int, supplier_sku: string, cost_cents: int}>  $packs  every pack with its price
     * @return list<array{name: string, qty: int, supplier_sku: string, cost_cents: int, count: int}>|null  null = no plan
     */
    public static function cheapest(int $need, array $packs): ?array
    {
        if ($need <= 0 || $need > self::MAX_NEED || $packs === []) {
            return null;
        }
        $largest = max(array_column($packs, 'qty'));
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
        for ($pieces = $need; $pieces <= $limit; $pieces++) {
            if ($best[$pieces] !== null && ($choice === null || $best[$pieces][0] < $best[$choice][0])) {
                $choice = $pieces;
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
