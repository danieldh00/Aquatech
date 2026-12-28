<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Article;
use App\Domains\Klanten\Customer;
use App\Domains\Stock\StockReservation;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\ShippingClasses\ShippingClasses;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Orderpick\OrderpickTestHelpers;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\ShopCustomerSession;
use Tests\TestCase;

/**
 * Melding: TAK-0529. A shop order that is changed afterwards follows the checkout: the price of the new quantity, the
 * shipping cost of what the order becomes, and for the customer the stock, the wholesale terms and what can be delivered.
 */
final class OrderChangeRulesTest extends TestCase
{
    use OrderpickTestHelpers, RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    private Customer $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
        $this->buyer = $this->customer('zakelijk', ['wholesale' => true, 'address' => "Dorpsstraat 1\n8071AA Nunspeet"]);
        // 10,00 a piece and 7,00 from 100 pieces; 10 grams each, so the weight class of DPD follows the quantity.
        $this->stocked('SPR-1', '150', ['weight_grams' => 10], ['price_tiers' => [['min_qty' => 100, 'discount_bp' => 3000]]]);
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  array<string, mixed>  $terms
     */
    private function stocked(string $code, string $quantity, array $fields = [], array $terms = []): Article
    {
        $article = $this->shopArticle($code, 1000, $fields, $terms);
        $this->receive($article, $quantity);

        return $article;
    }

    /** @param  array<string, mixed>  $fields */
    private function shopOrder(int $qty, array $fields = []): string
    {
        return $this->placeOrder([['code' => 'SPR-1', 'qty' => $qty]], ['customer_id' => $this->buyer->id, ...$fields]);
    }

    /**
     * @param  list<array<string, mixed>>  $changes
     * @return TestResponse<JsonResponse>
     */
    private function byCustomer(string $order, array $changes): TestResponse
    {
        return $this->postJson('/api/shop/account/orders/'.$order.'/changes', ['changes' => $changes], ShopCustomerSession::headers($this->shopHeaders(), $this->buyer->id));
    }

    /**
     * @param  list<array<string, mixed>>  $changes
     * @return TestResponse<JsonResponse>
     */
    private function byStaff(string $order, array $changes): TestResponse
    {
        return $this->postJson('/api/webshop/orders/'.$order.'/changes', ['send_confirmation' => false, 'changes' => $changes]);
    }

    /** @return array<string, mixed> */
    private function qty(string $order, int $qty, string $code = 'SPR-1'): array
    {
        return ['op' => 'qty', 'line_id' => $this->lineId($order, $code), 'qty' => $qty];
    }

    private function unit(string $order, string $code = 'SPR-1'): mixed
    {
        return DB::table('web_order_lines')->where('web_order_id', $order)->where('code', $code)->value('unit_excl_cents');
    }

    public function test_a_shop_order_gets_the_price_and_shipping_cost_of_its_new_quantity(): void
    {
        $id = $this->shopOrder(100);
        $this->assertSame(700, $this->unit($id));

        // 100 pieces were free of shipping (above 150,00); one piece is not, and has no tier price.
        $this->byCustomer($id, [$this->qty($id, 1)])->assertOk();
        $order = WebOrder::query()->findOrFail($id);
        $this->assertSame(1000, $this->unit($id));
        $this->assertSame(574, $order->shipping_excl_cents);
        $this->assertSame(1574, $order->excl_cents);
        $log = $this->getJson('/api/webshop/orders/'.$id)->assertOk()->json('edit.changes.0.summary.1');
        $this->assertSame(['op' => 'shipping', 'code' => '', 'name' => 'Verzendkosten', 'qty' => 0, 'from_cents' => 0, 'to_cents' => 574], array_replace(['op' => null, 'code' => null, 'name' => null, 'qty' => null, 'from_cents' => null, 'to_cents' => null], is_array($log) ? $log : []));

        // Staff raise it over the tier again: the better price and free shipping come back.
        $this->byStaff($id, [$this->qty($id, 120)])->assertOk();
        $this->assertSame(700, $this->unit($id));
        $this->assertSame(0, WebOrder::query()->findOrFail($id)->shipping_excl_cents);
    }

    public function test_two_lines_of_one_article_share_the_tier_and_a_price_staff_typed_stays(): void
    {
        $id = $this->shopOrder(100);
        $this->byStaff($id, [['op' => 'add', 'code' => 'SPR-1', 'qty' => 5, 'unit_excl_cents' => 450], ['op' => 'add', 'code' => 'SPR-1', 'qty' => 10]])->assertOk();
        $units = static fn (): array => DB::table('web_order_lines')->where('web_order_id', $id)->orderBy('position')->pluck('unit_excl_cents')->all();
        $this->assertSame([700, 450, 700], $units());

        // Without the 100 pieces the rest is no longer above the tier.
        $first = DB::table('web_order_lines')->where('web_order_id', $id)->orderBy('position')->value('id');
        $this->byStaff($id, [['op' => 'remove', 'line_id' => $first]])->assertOk();
        $this->assertSame([450, 1000], $units());
    }

    public function test_an_order_entered_by_staff_keeps_its_agreed_price_and_shipping_cost(): void
    {
        $id = $this->postJson('/api/webshop/manual-orders', [
            'customer_id' => $this->buyer->id, 'shipping_method' => 'dpd', 'shipping_excl_cents' => 250, 'source' => 'telefoon', 'send_confirmation' => false,
            'lines' => [['code' => 'SPR-1', 'qty' => 100, 'unit_excl_cents' => 600]],
        ])->assertCreated()->json('id');
        $this->assertIsString($id);
        $this->byCustomer($id, [$this->qty($id, 1)])->assertOk();
        $this->assertSame(600, $this->unit($id));
        $this->assertSame(250, WebOrder::query()->findOrFail($id)->shipping_excl_cents);
        $this->byCustomer($id, [$this->qty($id, 500)])->assertConflict()->assertJsonPath('code', 'not_enough_stock');
    }

    public function test_a_customer_is_refused_what_the_checkout_refuses(): void
    {
        // All changes in one second, and no index that happens to return them in order: the log still shows the newest first.
        $this->freezeSecond();
        DB::statement('set local enable_indexscan = off');
        DB::statement('set local enable_bitmapscan = off');
        $classes = array_column(app(ShippingClasses::class)->all(), 'id', 'name');
        $this->stocked('GRIND', '10', ['shipping_class_id' => $classes['Alleen afhalen']]);
        $this->stocked('BAK', '10', ['shipping_class_id' => $classes['Europallet']]);
        $this->stocked('DOOS', '100', ['weight_grams' => 10], ['pack_size' => 10, 'min_qty' => 20]);
        $id = $this->shopOrder(100);
        $before = DB::table('web_orders')->where('id', $id)->value('shipping_excl_cents');

        $this->byCustomer($id, [['op' => 'add', 'code' => 'GRIND', 'qty' => 1]])->assertConflict()->assertJsonPath('code', 'change_not_deliverable');
        $this->byCustomer($id, [['op' => 'add', 'code' => 'DOOS', 'qty' => 1]])->assertConflict()->assertJsonPath('code', 'quantity_terms');
        $this->byCustomer($id, [['op' => 'add', 'code' => 'DOOS', 'qty' => 25]])->assertConflict()->assertJsonPath('code', 'quantity_terms');
        $this->byCustomer($id, [$this->qty($id, 151)])->assertConflict()->assertJsonPath('code', 'not_enough_stock');
        $this->byCustomer($id, [['op' => 'add', 'code' => 'SPR-1', 'qty' => 51]])->assertConflict()->assertJsonPath('code', 'not_enough_stock');
        // Nothing of that stays behind, also not the stock the order holds.
        $this->assertSame($before, DB::table('web_orders')->where('id', $id)->value('shipping_excl_cents'));
        $this->assertSame(0, DB::table('web_order_changes')->count());
        $this->assertEquals(100, StockReservation::query()->where('web_order_id', $id)->sum('quantity'));

        // What the order holds itself counts as available: 150 on the shelf, 100 of them for this order.
        $this->byCustomer($id, [$this->qty($id, 150)])->assertOk();
        $this->assertEquals(150, StockReservation::query()->where('web_order_id', $id)->sum('quantity'));
        // A pallet article brings its own shipping cost.
        $this->byCustomer($id, [['op' => 'add', 'code' => 'BAK', 'qty' => 1]])->assertOk();
        $this->assertGreaterThan(0, DB::table('web_orders')->where('id', $id)->value('shipping_excl_cents'));

        // Staff may add it all, and read in the log that it cannot be delivered this way.
        $this->byStaff($id, [['op' => 'add', 'code' => 'GRIND', 'qty' => 1], ['op' => 'add', 'code' => 'DOOS', 'qty' => 1]])->assertOk();
        $this->getJson('/api/webshop/orders/'.$id)->assertJsonPath('edit.changes.0.summary.2.op', 'undeliverable');
    }

    public function test_a_paid_order_never_gets_higher_shipping_cost(): void
    {
        $id = $this->shopOrder(1);
        DB::table('web_orders')->where('id', $id)->update(['pay_status' => 'betaald', 'paid_at' => now()]);
        $this->stocked('ZWAAR', '10', ['weight_grams' => 4000]);
        $this->byCustomer($id, [['op' => 'add', 'code' => 'ZWAAR', 'qty' => 1]])->assertConflict()->assertJsonPath('code', 'shipping_cost_rises');
        $this->byCustomer($id, [$this->qty($id, 3)])->assertOk();

        $this->byStaff($id, [['op' => 'add', 'code' => 'ZWAAR', 'qty' => 1]])->assertOk();
        $this->assertSame(0, DB::table('web_orders')->where('id', $id)->value('shipping_excl_cents'));
        $this->getJson('/api/webshop/orders/'.$id)->assertJsonPath('edit.changes.0.summary.1.op', 'shipping_kept')->assertJsonPath('edit.changes.0.summary.1.to_cents', 740);
    }

    public function test_a_customer_change_locks_the_customer_and_then_the_stock_like_the_checkout(): void
    {
        $id = $this->shopOrder(5);
        $log = [];
        DB::listen(static function (QueryExecuted $query) use (&$log): void {
            $lock = str_contains($query->sql, 'pg_advisory_xact_lock') ? ($query->bindings[0] ?? null) : null;
            if (is_string($lock)) {
                $log[] = explode(':', $lock)[0];
            } elseif (str_contains($query->sql, 'stock_reservations')) {
                $log[] = 'read';
            }
        });
        $this->byCustomer($id, [$this->qty($id, 10)])->assertOk();

        $this->assertSame(['on-account', 'stock_reserve', 'read'], array_slice($log, 0, 3));
    }

    public function test_a_customer_cannot_add_what_the_shop_shows_as_not_deliverable(): void
    {
        $this->stocked('WEG', '10', ['stock_display' => 'niet_leverbaar']);
        $id = $this->shopOrder(100);
        $this->byCustomer($id, [['op' => 'add', 'code' => 'WEG', 'qty' => 1]])->assertConflict()->assertJsonPath('code', 'not_enough_stock');

        // An article that became undeliverable after the order can only go down.
        DB::table('articles')->where('code', 'SPR-1')->update(['stock_display' => 'niet_leverbaar']);
        $this->byCustomer($id, [$this->qty($id, 101)])->assertConflict()->assertJsonPath('code', 'not_enough_stock');
        $this->byCustomer($id, [$this->qty($id, 90)])->assertOk();

        // Staff still may.
        $this->byStaff($id, [['op' => 'add', 'code' => 'WEG', 'qty' => 1]])->assertOk();
    }
}
