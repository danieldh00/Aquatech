<?php

namespace Tests\Feature\Domains\Orderpick;

use App\Domains\Articles\Article;
use App\Domains\Articles\Composition\ArticleComponent;
use App\Domains\Stock\ComponentDemand;
use App\Domains\Stock\StockDirectory;
use App\Domains\Stock\StockLevel;
use App\Domains\Stock\StockMovement;
use App\Domains\Stock\StockOrderStock;
use App\Domains\Stock\StockReservation;
use App\Domains\Webshop\Orders\WebOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\TestCase;

/**
 * An order with a composed product (ADR 0174, Melding: TAK-0373): assembled pieces first, parts held for the rest, on the
 * pick list with their location, booked off once, and in the purchase proposal when they are short.
 */
final class ComposedOrderTest extends TestCase
{
    use OrderpickTestHelpers, RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withOnlinePayment();
    }

    /**
     * SET = 2 × A + 0,5 × B, sold in the shop; `$assembled` pieces on the shelf.
     *
     * @return array{set: Article, a: Article, b: Article}
     */
    private function set(string $assembled, string $a, string $b): array
    {
        $this->actingAs(User::factory()->admin()->create());
        $articles = ['set' => $this->shopArticle('SET', 5000), 'a' => $this->shopArticle('A', 100), 'b' => $this->shopArticle('B', 100, ['unit' => 'm'])];
        foreach ([['a', '2'], ['b', '0.5']] as $index => [$part, $quantity]) {
            (new ArticleComponent)->forceFill(['article_id' => $articles['set']->id, 'component_id' => $articles[$part]->id, 'quantity' => $quantity, 'sort' => $index + 1])->save();
        }
        foreach (['set' => $assembled, 'a' => $a, 'b' => $b] as $key => $quantity) {
            if ($quantity !== '0') {
                $this->receive($articles[$key], $quantity, 100);
            }
        }

        return $articles;
    }

    private function onHand(Article $article): float
    {
        return (float) (StockLevel::query()->where('article_id', $article->id)->first()->on_hand ?? 0);
    }

    /** @return array<string, int> */
    private function held(Article ...$articles): array
    {
        return $this->app->make(ComponentDemand::class)->held(array_values(array_map(static fn (Article $article): string => $article->id, $articles)));
    }

    public function test_an_order_holds_the_parts_of_what_is_not_assembled_and_ships_them_once(): void
    {
        ['set' => $set, 'a' => $a, 'b' => $b] = $this->set('1', '10', '10');
        $order = $this->placeOrder([['code' => 'SET', 'qty' => 3]]);

        // One piece from the shelf, two to make.
        $this->assertSame([$a->id => 40000, $b->id => 10000], $this->held($a, $b));
        $this->assertSame([$set->id => 3, $a->id => 6, $b->id => 9], $this->app->make(StockDirectory::class)->available([$set->id, $a->id, $b->id]));
        $this->getJson("/api/stock/articles/{$a->id}")->assertOk()
            ->assertJsonPath('reservations.0.part_of', 'SET')->assertJsonPath('reservations.0.quantity', '4')->assertJsonPath('reservations.0.owner_id', $order);
        $this->getJson('/api/stock/reservations')->assertOk()->assertJsonPath('total', 3)->assertJsonCount(3, 'data');
        $this->getJson('/api/stock/reservations?per_page=2&page=2')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'SET')->assertJsonPath('data.0.part_of', null);

        StockLevel::query()->where('article_id', $a->id)->update(['location' => 'R1-02']);
        $line = $this->lineId($order, 'SET');
        $this->getJson("/api/orderpick/orders/{$order}")->assertOk()
            ->assertJsonPath('order.lines.0.ready', 3)
            ->assertJsonPath('order.lines.0.to_make', 2)
            ->assertJsonPath('order.lines.0.parts.0.code', 'A')
            ->assertJsonPath('order.lines.0.parts.0.quantity', '4')
            ->assertJsonPath('order.lines.0.parts.0.location', 'R1-02')
            ->assertJsonPath('order.lines.0.parts.1.quantity', '1');

        $this->postJson("/api/orderpick/orders/{$order}/pick", ['lines' => [['line_id' => $line, 'qty' => 2]], 'shipment_count' => 0])->assertCreated();
        $this->assertSame([0.0, 8.0, 9.5], [$this->onHand($set), $this->onHand($a), $this->onHand($b)]);
        $this->assertSame([$a->id => 20000, $b->id => 5000], $this->held($a, $b));

        $this->postJson("/api/orderpick/orders/{$order}/pick", ['lines' => [['line_id' => $line, 'qty' => 1]], 'shipment_count' => 1])->assertCreated();
        $this->assertSame([0.0, 6.0, 9.0], [$this->onHand($set), $this->onHand($a), $this->onHand($b)]);
        $this->assertSame([], $this->held($a, $b));
        $this->assertSame(0, StockReservation::query()->count());
    }

    public function test_assembling_for_the_order_moves_the_hold_from_the_parts_to_the_product(): void
    {
        ['set' => $set, 'a' => $a, 'b' => $b] = $this->set('0', '10', '10');
        $order = $this->placeOrder([['code' => 'SET', 'qty' => 2]]);

        $this->postJson("/api/stock/articles/{$set->id}/assemblies", ['action' => 'samenstellen', 'quantity' => 2])->assertNoContent();
        $this->assertSame([], $this->held($a, $b));
        $this->getJson("/api/orderpick/orders/{$order}")->assertOk()->assertJsonPath('order.lines.0.to_make', 0)->assertJsonPath('order.lines.0.parts', []);

        $this->postJson("/api/orderpick/orders/{$order}/pick", ['lines' => [['line_id' => $this->lineId($order, 'SET'), 'qty' => 2]], 'shipment_count' => 0])->assertCreated();
        $this->assertSame([0.0, 6.0, 9.0], [$this->onHand($set), $this->onHand($a), $this->onHand($b)]);
    }

    public function test_two_orders_never_get_the_same_parts_and_cancelling_frees_them(): void
    {
        ['set' => $set, 'a' => $a, 'b' => $b] = $this->set('0', '4', '10');
        $this->placeOrder([['code' => 'SET', 'qty' => 2]]);

        $this->assertSame(0, $this->app->make(StockDirectory::class)->available([$a->id])[$a->id]);
        $this->assertSame(0, $this->app->make(StockDirectory::class)->available([$set->id])[$set->id]);

        StockReservation::query()->delete();
        $this->assertSame([], $this->held($a, $b));
        $this->assertSame(2, $this->app->make(StockDirectory::class)->available([$set->id])[$set->id]);
    }

    public function test_the_purchase_proposal_lists_the_short_parts_never_the_composed_product(): void
    {
        // B never had stock, so it has no stock row either.
        ['set' => $set, 'a' => $a, 'b' => $b] = $this->set('1', '3', '0');
        StockLevel::query()->where('article_id', $set->id)->update(['min_qty' => 5]);
        $this->placeOrder([['code' => 'SET', 'qty' => 1]]);
        // An order that may run into backorder holds more than there is (StockOrderStock::reserveAvailable).
        StockReservation::query()->where('article_id', $set->id)->update(['quantity' => 3]);

        $response = $this->getJson('/api/purchasing/proposal')->assertOk();
        // Two pieces to make: 4 A with 3 on hand, 1 B with nothing.
        $this->assertSame(['A' => '1', 'B' => '1'], array_column((array) $response->json('items'), 'order_quantity', 'code'));
        $this->assertNotSame([], $response->json('items.0.backorder_orders'));
        $this->assertSame([$a->id => 40000, $b->id => 10000], $this->held($a, $b));
    }

    public function test_the_composition_never_reaches_the_shop(): void
    {
        ['set' => $set] = $this->set('1', '10', '10');
        $this->placeOrder([['code' => 'SET', 'qty' => 3]]);

        $catalogue = $this->getJson('/api/shop/catalogue', $this->shopHeaders());
        $this->assertStringNotContainsString('composition', (string) $catalogue->getContent());
        $this->assertStringNotContainsString('to_make', (string) $catalogue->getContent());
        $this->assertSame(0, StockMovement::query()->where('article_id', $set->id)->where('kind', StockMovement::ISSUE)->count());
    }

    public function test_a_fraction_of_a_composed_product_counts_as_delivered_itself_and_a_cancel_returns_it_assembled(): void
    {
        ['set' => $set, 'a' => $a, 'b' => $b] = $this->set('0', '10', '10');
        $order = WebOrder::query()->findOrFail($this->placeOrder([['code' => 'A', 'qty' => 1]]));
        $stock = $this->app->make(StockOrderStock::class);

        $stock->issueFractions($order, [['article_id' => $set->id, 'hundredths' => 150]]);
        $this->assertSame([0.0, 7.0, 9.25], [$this->onHand($set), $this->onHand($a), $this->onHand($b)]);
        $this->assertSame([$order->number => [$set->id => 150]], $stock->issuedFractions([$order->number]));

        $stock->returnFractions($order);
        $this->assertSame([1.5, 7.0, 9.25], [$this->onHand($set), $this->onHand($a), $this->onHand($b)]);
        $this->assertSame([], $stock->issuedFractions([$order->number]));
    }

    public function test_the_pick_list_gives_a_shared_part_to_the_loose_line_first(): void
    {
        ['a' => $a] = $this->set('0', '4', '10');
        $order = $this->placeOrder([['code' => 'SET', 'qty' => 1], ['code' => 'A', 'qty' => 2]]);
        // Two of the four A are gone since the order.
        StockLevel::query()->where('article_id', $a->id)->update(['on_hand' => 2]);

        $lines = $this->getJson("/api/orderpick/orders/{$order}")->assertOk()->json('order.lines');
        $this->assertIsArray($lines);
        $ready = array_column($lines, 'ready', 'code');
        ksort($ready);
        $this->assertSame(['A' => 2, 'SET' => 0], $ready);
    }
}
