<?php

namespace Tests\Unit\Domains\Purchasing;

use App\Domains\Purchasing\PackPlan;
use PHPUnit\Framework\TestCase;

/**
 * The cheapest combination of purchase packs (TAK-0030).
 */
final class PackPlanTest extends TestCase
{
    /**
     * @return list<array{name: string, qty: int, supplier_sku: string, cost_cents: int}>
     */
    private function packs(): array
    {
        return [
            ['name' => '', 'qty' => 1, 'supplier_sku' => '', 'cost_cents' => 150],
            ['name' => 'zak', 'qty' => 10, 'supplier_sku' => 'X-10', 'cost_cents' => 1000],
            ['name' => 'doos', 'qty' => 40, 'supplier_sku' => 'X-40', 'cost_cents' => 3600],
        ];
    }

    public function test_sixty_pieces_are_one_box_and_two_bags(): void
    {
        $plan = PackPlan::cheapest(60, $this->packs());

        $this->assertNotNull($plan);
        $this->assertSame(['doos' => 1, 'zak' => 2], array_column($plan, 'count', 'name'));
        $this->assertSame('X-40', $plan[0]['supplier_sku']);
    }

    public function test_a_need_that_does_not_fit_is_rounded_up_to_the_cheapest_cover(): void
    {
        // 45 pieces: a box and five loose pieces (4350) is cheaper than a box and a bag (4600 for 50).
        $plan = PackPlan::cheapest(45, $this->packs());

        $this->assertNotNull($plan);
        $cost = array_sum(array_map(static fn (array $row): int => $row['cost_cents'] * $row['count'], $plan));
        $pieces = array_sum(array_map(static fn (array $row): int => $row['qty'] * $row['count'], $plan));
        $this->assertGreaterThanOrEqual(45, $pieces);
        $this->assertSame(4350, $cost);
    }

    public function test_no_need_or_no_packs_gives_no_plan(): void
    {
        $this->assertNull(PackPlan::cheapest(0, $this->packs()));
        $this->assertNull(PackPlan::cheapest(10, []));
        $this->assertNull(PackPlan::cheapest(PackPlan::MAX_NEED + 1, $this->packs()));
    }

    public function test_packs_without_pieces_or_beyond_the_cap_give_no_plan(): void
    {
        $zero = ['name' => 'nul', 'qty' => 0, 'supplier_sku' => '', 'cost_cents' => 1];
        $huge = ['name' => 'pallet', 'qty' => PackPlan::MAX_NEED + 1, 'supplier_sku' => '', 'cost_cents' => 1];

        $this->assertNull(PackPlan::cheapest(10, [$zero]));
        $this->assertNull(PackPlan::cheapest(10, [$huge]));
    }
}
