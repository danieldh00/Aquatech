<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Purchasing\AutoProposals;
use App\Domains\Purchasing\BackorderDemand;
use App\Domains\Purchasing\ProposalDismissal;
use App\Domains\Purchasing\PurchaseOrder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The purchase proposal and the automatic proposals per preferred supplier.
 */
final class ProposalsTest extends TestCase
{
    use PurchasingTestHelpers, RefreshDatabase;

    /**
     * @return array{on_hand: string, reserved: string, min_qty: string, reorder_qty: string|null}
     */
    private function level(string $onHand, string $minimum, ?string $reorder = null, string $reserved = '0'): array
    {
        return ['on_hand' => $onHand, 'reserved' => $reserved, 'min_qty' => $minimum, 'reorder_qty' => $reorder];
    }

    public function test_without_articles_the_proposal_is_empty(): void
    {
        $this->stockUser();

        $this->getJson('/api/purchasing/proposal')->assertOk()->assertJsonCount(0, 'items')->assertJsonPath('total_cents', null);
        $this->postJson('/api/purchasing/proposals/refresh')->assertOk()->assertJsonPath('created', 0);
    }

    public function test_the_proposal_orders_up_to_the_target_in_whole_packs(): void
    {
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $low = $this->article('A-1', ['cost_price_cents' => 200]);
        $double = $this->article('B-2', ['cost_price_cents' => 100]);
        $fine = $this->article('C-3');
        $this->link($low, [[$bosta, 250, 10]]);
        $this->fakeStock([
            $low => $this->level('2', '5', '20', '1'),
            $double => $this->level('1', '3'),
            $fine => $this->level('9', '5'),
        ]);

        $this->getJson('/api/purchasing/proposal')->assertOk()
            ->assertJsonCount(2, 'items')
            // A-1: available 1, target 20, order 19 rounded up to packs of 10.
            ->assertJsonPath('items.0.code', 'A-1')
            ->assertJsonPath('items.0.available', '1')
            ->assertJsonPath('items.0.order_quantity', '20')
            ->assertJsonPath('items.0.unit_cost_cents', 250)
            ->assertJsonPath('items.0.supplier.name', 'Bosta')
            // B-2: no order-up-to, so twice the minimum; no supplier.
            ->assertJsonPath('items.1.order_quantity', '5')
            ->assertJsonPath('items.1.supplier', null)
            ->assertJsonPath('total_cents', 5500);
    }

    public function test_a_phased_out_article_is_never_ordered_again_by_the_app_but_can_be_by_hand(): void
    {
        // Melding: TAK-0589.
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $ending = $this->article('A-1');
        $normal = $this->article('B-2');
        foreach ([$ending, $normal] as $article) {
            $this->link($article, [[$bosta, 100]]);
        }
        DB::table('articles')->where('id', $ending)->update(['phase_out' => true]);
        $this->fakeStock([$ending => $this->level('0', '5', null, '3'), $normal => $this->level('0', '5')]);

        $this->getJson('/api/purchasing/proposal')->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.code', 'B-2');
        $this->postJson('/api/purchasing/proposals/refresh')->assertOk()->assertJsonPath('created', 1);
        $this->getJson('/api/purchasing/proposals')->assertOk()->assertJsonCount(1, 'orders.0.lines');
        $this->order($bosta, [['article_id' => $ending, 'quantity' => '5']]);
        $this->getJson("/api/articles/{$ending}")->assertOk()->assertJsonCount(1, 'phase_out_facts.purchase_orders');
    }

    public function test_open_backorder_comes_on_top_also_above_the_minimum(): void
    {
        $this->stockUser();
        $below = $this->article('A-1', ['cost_price_cents' => 100]);
        $above = $this->article('B-2', ['cost_price_cents' => 100]);
        $none = $this->article('C-3');
        $this->fakeStock([
            $below => $this->level('0', '20', null, '4'),
            $above => $this->level('8', '0', null, '10'),
            $none => $this->level('9', '5'),
        ]);
        $this->app->instance(BackorderDemand::class, new class($below, $above) implements BackorderDemand
        {
            public function __construct(private readonly string $below, private readonly string $above) {}

            public function perArticle(): array
            {
                return [
                    $this->below => ['units' => 40000, 'reserved' => 40000, 'orders' => ['WEB-2026-0003']],
                    $this->above => ['units' => 100000, 'reserved' => 100000, 'orders' => ['WEB-2026-0004', 'WEB-2026-0005']],
                ];
            }
        });

        // Below the minimum: the 40 to reach twice the minimum plus the 4 already reserved for the backorder.
        // Above the minimum: only the 2 that the stock of 8 does not cover of the reserved backorder of 10, with the order numbers.
        $this->getJson('/api/purchasing/proposal')->assertOk()
            ->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.code', 'A-1')->assertJsonPath('items.0.order_quantity', '44')->assertJsonPath('items.0.backorder', '4')
            ->assertJsonPath('items.0.backorder_orders', ['WEB-2026-0003'])
            ->assertJsonPath('items.1.code', 'B-2')->assertJsonPath('items.1.order_quantity', '2')->assertJsonPath('items.1.backorder_orders', ['WEB-2026-0004', 'WEB-2026-0005']);
    }

    public function test_the_proposal_picks_the_cheapest_combination_of_purchase_packs(): void
    {
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $article = $this->article('A-1', ['cost_price_cents' => 200]);
        $this->putJson("/api/articles/{$article}/suppliers", ['suppliers' => [[
            'supplier_id' => $bosta->id,
            'cost_price_cents' => 150,
            'order_qty' => 1,
            'preferred' => true,
            'packs' => [
                ['name' => 'zak', 'qty' => 10, 'supplier_sku' => 'X-10', 'cost_price_cents' => 1000],
                ['name' => 'doos', 'qty' => 40, 'supplier_sku' => 'X-40', 'cost_price_cents' => 3600],
            ],
        ]]])->assertOk();
        $this->fakeStock([$article => $this->level('0', '30', '60')]);

        $this->getJson('/api/purchasing/proposal')->assertOk()
            ->assertJsonPath('items.0.order_quantity', '60')
            ->assertJsonPath('items.0.pack_plan.0.name', 'doos')->assertJsonPath('items.0.pack_plan.0.count', 1)->assertJsonPath('items.0.pack_plan.0.supplier_sku', 'X-40')
            ->assertJsonPath('items.0.pack_plan.1.name', 'zak')->assertJsonPath('items.0.pack_plan.1.count', 2)
            ->assertJsonPath('items.0.amount_cents', 5600);
    }

    public function test_refresh_approve_dismiss_and_restore(): void
    {
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $first = $this->article('A-1');
        $second = $this->article('B-2');
        $this->link($first, [[$bosta, 100]]);
        $this->link($second, [[$bosta, 200]]);
        $this->fakeStock([$first => $this->level('0', '2'), $second => $this->level('0', '1')]);

        $this->postJson('/api/purchasing/proposals/refresh')->assertOk()->assertJsonPath('created', 1);
        // A second round changes nothing and never makes a second proposal for the same supplier.
        $this->postJson('/api/purchasing/proposals/refresh')->assertOk()->assertJsonPath('created', 0)->assertJsonPath('updated', 0);
        $list = $this->getJson('/api/purchasing/proposals')->assertOk()->assertJsonCount(1, 'orders')->assertJsonCount(2, 'orders.0.lines');
        $proposal = $this->text($list, 'orders.0.id');
        $this->assertSame('voorstel', $list->json('orders.0.origin'));

        // Dismissing one article keeps it out of the next round.
        $this->postJson("/api/purchasing/proposals/{$proposal}/dismiss", ['article_ids' => [$second]])->assertOk()
            ->assertJsonPath('removed', false)->assertJsonCount(1, 'order.lines');
        $this->postJson('/api/purchasing/proposals/refresh')->assertOk()->assertJsonPath('dismissed_skipped', 1);
        $this->getJson('/api/purchasing/proposals')->assertOk()->assertJsonPath('dismissed.0.code', 'B-2');
        $this->postJson("/api/purchasing/proposals/{$proposal}/dismiss", ['article_ids' => [$this->article('X-9')]])->assertUnprocessable();

        $this->postJson('/api/purchasing/proposals/restore', ['article_ids' => [$second]])->assertOk()->assertJsonPath('restored', 1);
        $this->postJson('/api/purchasing/proposals/restore', [])->assertUnprocessable()->assertJsonValidationErrors('article_ids');
        $this->postJson('/api/purchasing/proposals/refresh')->assertOk()->assertJsonPath('updated', 1);

        // Changing a proposal by hand makes it a manual order that the refresh leaves alone.
        $this->postJson('/api/purchasing/proposals/approve', ['ids' => [$proposal]])->assertOk()->assertJsonPath('placed.0.id', $proposal);
        $this->assertSame(PurchaseOrder::ORDERED, PurchaseOrder::query()->findOrFail($proposal)->status);
        $this->postJson('/api/purchasing/proposals/approve', ['ids' => [$proposal]])->assertOk()->assertJsonCount(1, 'failed');
        $this->postJson('/api/purchasing/proposals/approve', [])->assertUnprocessable()->assertJsonValidationErrors('ids');
        // The ordered goods count as incoming: no new proposal.
        $this->postJson('/api/purchasing/proposals/refresh')->assertOk()->assertJsonPath('created', 0);
        $this->postJson("/api/purchasing/proposals/{$proposal}/dismiss")->assertConflict();
    }

    public function test_dismissing_everything_removes_the_proposal_and_recovered_stock_lifts_the_dismissal(): void
    {
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $article = $this->article('A-1');
        $this->link($article, [[$bosta, 100]]);
        $stock = $this->fakeStock([$article => $this->level('0', '2')]);

        $this->postJson('/api/purchasing/proposals/refresh')->assertOk()->assertJsonPath('created', 1);
        $proposal = $this->text($this->getJson('/api/purchasing/proposals'), 'orders.0.id');
        $this->postJson("/api/purchasing/proposals/{$proposal}/dismiss")->assertOk()->assertJsonPath('removed', true)->assertJsonPath('order', null);
        $this->assertSame(1, ProposalDismissal::query()->count());

        $stock->levels[$article] = $this->level('5', '2');
        $this->postJson('/api/purchasing/proposals/refresh')->assertOk()->assertJsonPath('created', 0);
        $this->assertSame(0, ProposalDismissal::query()->count());
    }

    public function test_a_proposal_changed_by_hand_becomes_a_manual_order(): void
    {
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $article = $this->article('A-1');
        $this->link($article, [[$bosta, 100]]);
        $this->fakeStock([$article => $this->level('0', '2')]);

        $this->postJson('/api/purchasing/proposals/refresh')->assertOk();
        $proposal = $this->text($this->getJson('/api/purchasing/proposals'), 'orders.0.id');
        $this->putJson("/api/purchasing/orders/{$proposal}", ['supplier_id' => $bosta->id, 'lines' => [['article_id' => $article, 'quantity' => '7']]])
            ->assertOk()->assertJsonPath('origin', 'handmatig');
        $this->postJson('/api/purchasing/proposals/refresh')->assertOk()->assertJsonPath('created', 0);
        $this->getJson('/api/purchasing/proposals')->assertOk()->assertJsonCount(0, 'orders');
    }

    public function test_listing_proposals_takes_the_same_queries_for_one_or_many_suppliers(): void
    {
        $this->stockUser();
        $levels = [];
        foreach (['Bosta', 'Rain', 'Hunter'] as $index => $name) {
            $article = $this->article('A-'.$index);
            $this->link($article, [[$this->supplier($name), 100]]);
            $levels[$article] = $this->level('0', '2');
        }
        $stock = $this->fakeStock(array_slice($levels, 0, 1, true));
        $this->postJson('/api/purchasing/proposals/refresh')->assertOk()->assertJsonPath('created', 1);
        $one = $this->countQueries(fn () => $this->getJson('/api/purchasing/proposals')->assertOk()->assertJsonCount(1, 'orders'));

        $stock->levels = $levels;
        $this->postJson('/api/purchasing/proposals/refresh')->assertOk()->assertJsonPath('created', 2);
        $three = $this->countQueries(fn () => $this->getJson('/api/purchasing/proposals')->assertOk()->assertJsonCount(3, 'orders'));

        $this->assertSame($one, $three);
    }

    private function countQueries(callable $action): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $action();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    /** The refresh waits for a buyer who is placing the same proposal, instead of throwing it away (Melding: TAK-0388). */
    public function test_the_refresh_locks_the_proposals_it_may_change(): void
    {
        $this->stockUser();
        $queries = [];
        DB::listen(static function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $this->app->make(AutoProposals::class)->refresh(null);

        $this->assertNotEmpty(array_filter($queries, static fn (string $sql): bool => str_contains($sql, '"origin" = ?') && str_ends_with($sql, 'for update')));
    }
}
