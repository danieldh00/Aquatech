<?php

namespace Tests\Feature\Domains\Orderpick;

use App\Domains\Articles\Article;
use App\Domains\Webshop\Orders\OrderReservations;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\TestCase;

/**
 * Orders taken with too little stock, and backorders whose hold has passed, are in Backorders and in the purchase
 * proposal (Melding: TAK-0529).
 */
final class ShortOrdersTest extends TestCase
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

        return $id;
    }

    private function stocked(string $code, string $quantity): Article
    {
        $article = $this->shopArticle($code, 1000);
        if ($quantity !== '0') {
            $this->receive($article, $quantity);
        }

        return $article;
    }

    /** @return array<string, string> article code => quantity to order */
    private function proposal(): array
    {
        /** @var list<array{code: string, order_quantity: string}> $items */
        $items = $this->getJson('/api/purchasing/proposal')->assertOk()->json('items');

        return array_column($items, 'order_quantity', 'code');
    }

    public function test_an_order_taken_with_too_little_stock_is_on_backorder_and_in_the_proposal(): void
    {
        $this->stocked('SPR-1', '1');
        $this->stocked('SPR-2', '10');
        $this->stocked('SPR-3', '0');
        $order = $this->salesOrder([['code' => 'SPR-1', 'qty' => 5], ['code' => 'SPR-2', 'qty' => 2], ['code' => 'SPR-3', 'qty' => 3]]);
        $this->salesOrder([['code' => 'SPR-2', 'qty' => 1]]);

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->getJson('/api/orderpick/backorders')->assertOk()->json('data');
        $this->assertSame(['SPR-1' => 5, 'SPR-3' => 3], array_column($rows, 'remaining', 'code'));
        $this->assertSame([$order, $order], array_column($rows, 'order_id'));
        $this->assertSame([1, 0], array_column($rows, 'ready'));
        $this->assertSame(['SPR-1' => '4', 'SPR-3' => '3'], $this->proposal());
    }

    public function test_goods_that_arrive_take_the_order_off_the_backorders(): void
    {
        $article = $this->stocked('SPR-1', '1');
        $this->salesOrder([['code' => 'SPR-1', 'qty' => 5]]);
        $this->receive($article, '4');

        $this->getJson('/api/orderpick/backorders')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame([], $this->proposal());
    }

    public function test_two_orders_share_the_free_stock(): void
    {
        $article = $this->stocked('SPR-1', '0');
        $this->salesOrder([['code' => 'SPR-1', 'qty' => 2]]);
        $this->salesOrder([['code' => 'SPR-1', 'qty' => 3]]);
        $this->receive($article, '4');

        $this->getJson('/api/orderpick/backorders')->assertOk()->assertJsonCount(2, 'data');
        $this->assertSame(['SPR-1' => '1'], $this->proposal());
    }

    public function test_an_article_whose_stock_is_not_kept_is_never_short(): void
    {
        $this->shopArticle('DIENST', 1000, ['stock_managed' => false]);
        $this->salesOrder([['code' => 'DIENST', 'qty' => 5]]);

        $this->getJson('/api/orderpick/backorders')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_backorder_stays_in_the_proposal_when_its_hold_has_passed(): void
    {
        $article = $this->stocked('SPR-1', '5');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 5]]);
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 1]], 'shipment_count' => 0])->assertCreated();
        DB::table('stock_levels')->where('article_id', $article->id)->update(['on_hand' => 0]);
        $this->assertSame(['SPR-1' => '4'], $this->proposal());

        $this->travel(15)->days();
        $this->assertSame(1, app(OrderReservations::class)->release());
        $this->assertSame(['SPR-1' => '4'], $this->proposal());
        $this->getJson('/api/orderpick/backorders')->assertOk()->assertJsonCount(1, 'data');
    }
}
