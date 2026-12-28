<?php

namespace Tests\Feature\Domains\Orderpick;

use App\Domains\Articles\Article;
use App\Domains\Purchasing\WaitingOrders;
use App\Domains\Webshop\Orders\OrderReservations;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\TestCase;

/**
 * Received goods go to the orders that wait for them, oldest first (Melding: TAK-0543).
 */
final class WaitingOrdersTest extends TestCase
{
    use OrderpickTestHelpers, RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withOnlinePayment();
        $this->actingAs(User::factory()->admin()->create());
    }

    /** @param  list<array{code: string, qty: int}>  $lines */
    private function salesOrder(array $lines): string
    {
        $customer = $this->customer('zakelijk', ['name' => 'Jan Tuin', 'email' => bin2hex(random_bytes(4)).'@example.nl', 'address' => "Dorpsstraat 1\n8071AA Nunspeet"])->id;
        $id = $this->postJson('/api/webshop/manual-orders', [
            'customer_id' => $customer, 'shipping_method' => 'ophalen', 'source' => 'balie', 'send_confirmation' => false, 'lines' => $lines,
        ])->assertCreated()->json('id');
        $this->assertIsString($id);
        $this->travel(1)->minutes();

        return $id;
    }

    /**
     * Books goods in through Inkoop ("al binnen").
     *
     * @param  array<string, string>  $quantities  article id => quantity
     * @return mixed the orders that can go now
     */
    private function arrives(array $quantities): mixed
    {
        $supplier = DB::table('suppliers')->value('id') ?? $this->postJson('/api/suppliers', ['name' => 'Bosta', 'order_email' => 'orders@example.nl', 'country' => 'Nederland', 'currency' => 'EUR'])->assertCreated()->json('id');
        $lines = [];
        foreach ($quantities as $articleId => $quantity) {
            $lines[] = ['article_id' => $articleId, 'quantity' => $quantity, 'unit_cost_cents' => 100];
        }

        return $this->postJson('/api/purchasing/orders/received', ['supplier_id' => $supplier, 'lines' => $lines])->assertCreated()->json('ready_orders');
    }

    private function held(string $orderId, Article $article): int
    {
        return (int) DB::table('stock_reservations')->where('web_order_id', $orderId)->where('article_id', $article->id)->sum('quantity');
    }

    public function test_too_few_goods_go_to_the_oldest_order_and_never_to_the_shop(): void
    {
        $article = $this->shopArticle('SPR-1', 1000);
        $first = $this->salesOrder([['code' => 'SPR-1', 'qty' => 5]]);
        $second = $this->salesOrder([['code' => 'SPR-1', 'qty' => 4]]);
        $number = DB::table('web_orders')->where('id', $first)->value('number');

        $this->assertSame([['id' => $first, 'number' => $number]], $this->arrives([$article->id => '7']));
        $this->assertSame([5, 2], [$this->held($first, $article), $this->held($second, $article)]);

        // The rest arrives: only the order that became complete now is named.
        $this->assertSame([$second], array_column((array) $this->arrives([$article->id => '3']), 'id'));
        $this->assertSame([5, 4], [$this->held($first, $article), $this->held($second, $article)]);
        $this->assertSame([], $this->arrives([$article->id => '10']));
    }

    public function test_an_order_that_still_misses_another_article_is_not_named(): void
    {
        $one = $this->shopArticle('SPR-1', 1000);
        $two = $this->shopArticle('SPR-2', 1000);
        $order = $this->salesOrder([['code' => 'SPR-1', 'qty' => 2], ['code' => 'SPR-2', 'qty' => 1]]);

        $this->assertSame([], $this->arrives([$one->id => '2']));
        $this->assertSame(2, $this->held($order, $one));
        $this->assertSame([$order], array_column((array) $this->arrives([$two->id => '1']), 'id'));
    }

    public function test_an_order_whose_hold_ran_out_takes_its_turn_and_holds_again(): void
    {
        $article = $this->shopArticle('SPR-1', 1000);
        $this->receive($article, '3');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 3]]);
        DB::table('stock_levels')->where('article_id', $article->id)->update(['on_hand' => 1]);
        $this->travel(30)->days();
        app(OrderReservations::class)->release();
        $this->assertSame(0, $this->held($order, $article));

        $this->assertSame([$order], array_column((array) $this->arrives([$article->id => '2']), 'id'));
        $this->assertSame(3, $this->held($order, $article));
        $this->assertNull(DB::table('web_orders')->where('id', $order)->value('reservation_released_at'));
        $this->assertSame(0, app(OrderReservations::class)->release());
    }

    public function test_goods_bought_for_an_order_go_to_that_order_first(): void
    {
        $article = $this->shopArticle('SPR-1', 1000);
        $older = $this->salesOrder([['code' => 'SPR-1', 'qty' => 2]]);
        $linked = $this->salesOrder([['code' => 'SPR-1', 'qty' => 2]]);

        $ready = app(WaitingOrders::class);
        $this->receive($article, '3');
        $this->assertSame([$linked], array_column($ready->serve([$article->id => '3'], $linked), 'id'));
        $this->assertSame([1, 2], [$this->held($older, $article), $this->held($linked, $article)]);
    }

    public function test_the_same_free_goods_never_complete_two_orders(): void
    {
        $scarce = $this->shopArticle('SPR-1', 1000);
        $received = $this->shopArticle('SPR-2', 1000);
        $lines = [['code' => 'SPR-1', 'qty' => 2], ['code' => 'SPR-2', 'qty' => 1]];
        $first = $this->salesOrder($lines);
        $this->salesOrder($lines);
        // Two pieces came back outside a receipt: they are free, and no order holds them.
        $this->receive($scarce, '2');

        $this->assertSame([$first], array_column((array) $this->arrives([$received->id => '2']), 'id'));
    }

    public function test_a_partial_receipt_and_a_receipt_without_an_order_serve_the_orders_too(): void
    {
        $article = $this->shopArticle('SPR-1', 1000);
        $first = $this->salesOrder([['code' => 'SPR-1', 'qty' => 2]]);
        $second = $this->salesOrder([['code' => 'SPR-1', 'qty' => 2]]);
        $supplier = $this->postJson('/api/suppliers', ['name' => 'Bosta', 'order_email' => 'orders@example.nl', 'country' => 'Nederland', 'currency' => 'EUR'])->assertCreated()->json('id');
        $order = $this->postJson('/api/purchasing/orders', ['supplier_id' => $supplier, 'lines' => [['article_id' => $article->id, 'quantity' => '9', 'unit_cost_cents' => 100]]])->assertCreated();
        $id = $order->json('id');
        $this->assertIsString($id);
        $this->postJson("/api/purchasing/orders/{$id}/place")->assertOk();

        $ready = $this->postJson("/api/purchasing/orders/{$id}/receive", ['lines' => [['line_id' => $order->json('lines.0.id'), 'quantity' => '3', 'seen' => '0']]])->assertOk()->json('ready_orders');
        $this->assertSame([$first], array_column((array) $ready, 'id'));
        $this->assertSame(1, $this->held($second, $article));

        $ready = $this->postJson('/api/orderpick/receipts/direct', ['supplier_id' => $supplier, 'lines' => [['article_id' => $article->id, 'quantity' => '1']]])->assertCreated()->json('ready_orders');
        $this->assertSame([$second], array_column((array) $ready, 'id'));
    }

    public function test_an_order_with_only_a_composed_product_holds_again_after_its_hold_ran_out(): void
    {
        $part = $this->shopArticle('PIJP', 300);
        $set = $this->shopArticle('SET', 1000);
        DB::table('article_components')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $set->tenant_id, 'article_id' => $set->id, 'component_id' => $part->id, 'quantity' => 2, 'sort' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->receive($part, '4');
        $order = $this->placeOrder([['code' => 'SET', 'qty' => 2]]);
        DB::table('stock_levels')->where('article_id', $part->id)->update(['on_hand' => 1]);
        $this->travel(30)->days();
        app(OrderReservations::class)->release();
        $this->assertSame(0, $this->held($order, $set));

        $this->assertSame([$order], array_column((array) $this->arrives([$part->id => '3']), 'id'));
        $this->assertSame(2, $this->held($order, $set));
    }

    public function test_a_received_part_completes_the_order_for_the_product_made_from_it(): void
    {
        $part = $this->shopArticle('PIJP', 300);
        $set = $this->shopArticle('SET', 1000);
        DB::table('article_components')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $set->tenant_id, 'article_id' => $set->id, 'component_id' => $part->id, 'quantity' => 2, 'sort' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $order = $this->salesOrder([['code' => 'SET', 'qty' => 2]]);

        $this->assertSame([], $this->arrives([$part->id => '3']));
        $this->assertSame([$order], array_column((array) $this->arrives([$part->id => '1']), 'id'));
        $this->assertSame([], $this->arrives([$part->id => '5']));
    }

    public function test_the_number_of_queries_does_not_grow_with_the_orders(): void
    {
        $article = $this->shopArticle('SPR-1', 1000);
        $count = function (int $orders) use ($article): int {
            $ids = [];
            for ($i = 0; $i < $orders; $i++) {
                $ids[] = $this->salesOrder([['code' => 'SPR-1', 'qty' => 2]]);
            }
            $this->receive($article, (string) ($orders * 2));
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->assertSame($ids, array_column(app(WaitingOrders::class)->serve([$article->id => (string) ($orders * 2)]), 'id'));
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->assertSame($count(1), $count(4));
    }

    public function test_the_orders_are_locked_in_one_order_whatever_the_goods_were_bought_for(): void
    {
        $article = $this->shopArticle('SPR-1', 1000);
        $older = $this->salesOrder([['code' => 'SPR-1', 'qty' => 2]]);
        $newer = $this->salesOrder([['code' => 'SPR-1', 'qty' => 2]]);
        $this->receive($article, '1');
        DB::enableQueryLog();
        foreach ([$older, $newer] as $first) {
            app(WaitingOrders::class)->serve([$article->id => '1'], $first);
        }
        $locks = array_values(array_filter(array_column(DB::getQueryLog(), 'query'), static fn (string $query): bool => str_ends_with($query, 'for update')));

        $this->assertCount(2, $locks);
        foreach ($locks as $lock) {
            $this->assertStringEndsWith('order by "created_at" asc, "number" asc for update', $lock);
        }
    }

    public function test_a_problem_with_the_turns_never_makes_the_receipt_fail(): void
    {
        $article = $this->shopArticle('SPR-1', 1000);
        $this->app->instance(WaitingOrders::class, new class implements WaitingOrders
        {
            public function serve(array $received, ?string $firstOrderId = null): array
            {
                throw new RuntimeException('stuk');
            }
        });
        $order = $this->salesOrder([['code' => 'SPR-1', 'qty' => 1]]);

        $this->assertSame([], $this->arrives([$article->id => '2']));
        $this->assertSame(0, $this->held($order, $article));
        $this->assertSame('2.0000', DB::table('stock_levels')->where('article_id', $article->id)->value('on_hand'));
    }
}
