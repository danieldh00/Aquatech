<?php

namespace Tests\Feature\Domains\Orderpick;

use App\Domains\Articles\Article;
use App\Domains\Orderpick\OrderShipped;
use App\Domains\Orderpick\OrderSource;
use App\Domains\Orderpick\PickOrder;
use App\Domains\Stock\StockLevel;
use App\Domains\Stock\StockMovement;
use App\Domains\Stock\StockReservation;
use App\Domains\Webshop\Orders\FulfilmentOrders;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\TestCase;

/**
 * The orderpick app (ADR 0055): the list and one order without prices or address, a pick as one shipment, partial
 * delivery with the rest on backorder, stock leaving the reservation, and the packing slip.
 */
final class OrderpickTest extends TestCase
{
    use OrderpickTestHelpers, RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withOnlinePayment();
    }

    public function test_routes_need_login_and_the_right_orderpick(): void
    {
        $this->getJson('/api/orderpick/orders')->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('voorraad.volledig')->create());
        $this->getJson('/api/orderpick/orders')->assertForbidden();
        $this->postJson('/api/orderpick/orders/00000000-0000-4000-8000-000000000000/pick', [])->assertForbidden();
        $this->putJson('/api/orderpick/orders/00000000-0000-4000-8000-000000000000/shipments/00000000-0000-4000-8000-000000000000/tracking', ['tracking_code' => 'X1'])->assertForbidden();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/orderpick/orders')->assertOk();
        $this->getJson('/api/orderpick/orders/00000000-0000-4000-8000-000000000000')->assertNotFound();
    }

    public function test_list_shows_orders_to_pick_without_prices_or_customer_details(): void
    {
        $this->stocked('SPR-1', '10');
        $onAccount = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]]);
        $this->placeOrder([['code' => 'SPR-1', 'qty' => 1]], ['payment_method' => 'online', 'customer_id' => null]);
        $this->actingAs(User::factory()->withRole('picker')->create());

        $response = $this->getJson('/api/orderpick/orders')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $onAccount)
            ->assertJsonPath('data.0.pieces', 2)
            ->assertJsonPath('data.0.ready_pieces', 2)
            ->assertJsonPath('data.0.waiting_for_stock', false);
        $this->assertStringNotContainsString('cents', (string) $response->getContent());
        $this->assertStringNotContainsString('Dorpsstraat', (string) $response->getContent());
        $this->assertStringNotContainsString('Jan Tuin', (string) $response->getContent());
    }

    public function test_detail_sorts_on_location_and_gives_the_codes_to_scan(): void
    {
        $first = $this->stocked('SPR-1', '10', ['ean' => '8712345678906']);
        $second = $this->stocked('SPR-2', '10');
        $this->packaging($second, 'DOOS', 3, ['ean' => '8712345678913']);
        StockLevel::query()->where('article_id', $first->id)->update(['location' => 'B10']);
        StockLevel::query()->where('article_id', $second->id)->update(['location' => 'B2']);
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 1], ['code' => 'SPR-2@DOOS', 'qty' => 2]]);
        $this->actingAs(User::factory()->withRole('picker')->create());

        $response = $this->getJson('/api/orderpick/orders/'.$order)->assertOk()
            ->assertJsonPath('order.lines.0.code', 'SPR-2@DOOS')
            ->assertJsonPath('order.lines.0.location', 'B2')
            ->assertJsonPath('order.lines.0.scan_codes', ['8712345678913', 'SPR-2@DOOS'])
            ->assertJsonPath('order.lines.0.packaging.factor', 3)
            ->assertJsonPath('order.lines.1.scan_codes', ['8712345678906', 'SPR-1'])
            ->assertJsonPath('order.shipment_count', 0)
            ->assertJsonPath('order.label.needed', true)
            ->assertJsonPath('order.label.available', false);
        $this->assertStringNotContainsString('cents', (string) $response->getContent());
        $this->assertStringNotContainsString('Dorpsstraat', (string) $response->getContent());
    }

    public function test_detail_follows_the_walking_route_with_packaging_locations_and_no_location_last(): void
    {
        $anchors = $this->stocked('GRA-1', '10');
        $couplings = $this->stocked('KOP-1', '10');
        $this->stocked('ZZZ-1', '10');
        $this->packaging($anchors, 'DOOS', 5, ['location' => '20C-1']);
        StockLevel::query()->where('article_id', $anchors->id)->update(['location' => '40C-3']);
        StockLevel::query()->where('article_id', $couplings->id)->update(['location' => '40C-10']);
        $this->actingAs(User::factory()->admin()->create());
        // Route: 40C-10 before 40C-2 on purpose, 20C-1 last; 40C-3 is not in the route.
        foreach (['40C-10', '20C-1'] as $code) {
            $this->postJson('/api/stock/locations', ['code' => $code])->assertCreated();
        }
        $order = $this->placeOrder([['code' => 'ZZZ-1', 'qty' => 1], ['code' => 'GRA-1@DOOS', 'qty' => 1], ['code' => 'GRA-1', 'qty' => 2], ['code' => 'KOP-1', 'qty' => 1]]);
        $this->actingAs(User::factory()->withRole('picker')->create());

        $this->getJson('/api/orderpick/orders/'.$order)->assertOk()
            ->assertJsonPath('order.lines.0.code', 'KOP-1')
            ->assertJsonPath('order.lines.0.location', '40C-10')
            ->assertJsonPath('order.lines.1.code', 'GRA-1@DOOS')
            ->assertJsonPath('order.lines.1.location', '20C-1')
            ->assertJsonPath('order.lines.2.code', 'GRA-1')
            ->assertJsonPath('order.lines.2.location', '40C-3')
            ->assertJsonPath('order.lines.3.code', 'ZZZ-1')
            ->assertJsonPath('order.lines.3.location', '');
    }

    public function test_partial_pick_ships_part_keeps_the_rest_reserved_and_the_last_pick_ships_the_order(): void
    {
        Event::fake([OrderShipped::class]);
        $article = $this->stocked('SPR-1', '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 3]]);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $line = $this->lineId($order, 'SPR-1');

        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $line, 'qty' => 1]], 'shipment_count' => 0])
            ->assertCreated()->assertJsonPath('complete', false)->assertJsonPath('shipment.number', 1)->assertJsonPath('shipment.lines.0.qty', 1);
        $this->assertSame(WebOrder::NEW, WebOrder::query()->whereKey($order)->value('status'));
        $this->assertEquals(9, $this->onHand($article));
        $this->assertEquals(2, $this->reserved($order));
        $movement = StockMovement::query()->where('article_id', $article->id)->where('kind', StockMovement::ISSUE)->sole();
        $this->assertSame('webshop:'.WebOrder::query()->whereKey($order)->sole()->number, $movement->source);
        Event::assertNotDispatched(OrderShipped::class);

        // Someone else's view of the order is outdated now.
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $line, 'qty' => 2]], 'shipment_count' => 0])
            ->assertConflict()->assertJsonPath('code', 'changed');
        $this->getJson('/api/orderpick/orders/'.$order)->assertOk()->assertJsonPath('order.lines.0.remaining', 2)->assertJsonPath('order.shipment_count', 1);

        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $line, 'qty' => 2]], 'shipment_count' => 1])
            ->assertCreated()->assertJsonPath('complete', true)->assertJsonPath('shipment.number', 2);
        $this->assertSame(WebOrder::SHIPPED, WebOrder::query()->whereKey($order)->value('status'));
        $this->assertEquals(7, $this->onHand($article));
        $this->assertSame(0, StockReservation::query()->where('web_order_id', $order)->count());
        Event::assertDispatched(OrderShipped::class, fn (OrderShipped $event): bool => $event->orderId === $order);
        $this->assertSame(2, DB::table('audit_log')->where('event', 'orderpick.picked')->count());
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $line, 'qty' => 1]], 'shipment_count' => 2])
            ->assertConflict()->assertJsonPath('code', 'not_pickable');
    }

    public function test_the_same_pick_key_again_returns_the_first_shipment_and_books_nothing(): void
    {
        $article = $this->stocked('SPR-1', '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 3]]);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $line = $this->lineId($order, 'SPR-1');
        $key = (string) Str::uuid();
        $body = ['lines' => [['line_id' => $line, 'qty' => 1]], 'shipment_count' => 0, 'client_id' => $key];

        $first = $this->postJson('/api/orderpick/orders/'.$order.'/pick', $body)->assertCreated()->json('shipment.id');
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', $body)
            ->assertCreated()->assertJsonPath('shipment.id', $first)->assertJsonPath('complete', false);

        $this->assertEquals(9, $this->onHand($article));
        $this->assertSame(1, DB::table('web_order_shipments')->where('web_order_id', $order)->count());
        $this->assertSame(1, DB::table('audit_log')->where('event', 'orderpick.picked')->count());
        // The same key with other pieces is refused, not answered with the first shipment.
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $line, 'qty' => 2]]] + $body)->assertConflict()->assertJsonPath('code', 'changed');
        // Another key is a real second pick, and the outdated count is still refused.
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['client_id' => (string) Str::uuid()] + $body)->assertConflict()->assertJsonPath('code', 'changed');
    }

    public function test_the_tracking_code_of_a_shipment_can_be_set_and_cleared(): void
    {
        $this->stocked('SPR-1', '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 1]]);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $shipment = $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 1]], 'shipment_count' => 0])
            ->assertCreated()->json('shipment.id');
        $this->assertIsString($shipment);
        $url = '/api/orderpick/orders/'.$order.'/shipments/'.$shipment.'/tracking';

        $this->putJson($url, ['tracking_code' => 'JVGL 0603 1234'])->assertOk()->assertJsonPath('shipment.tracking_code', 'JVGL 0603 1234');
        $this->getJson('/api/orderpick/orders/'.$order)->assertOk()->assertJsonPath('order.shipments.0.tracking_code', 'JVGL 0603 1234');
        $this->putJson($url, ['tracking_code' => 'bad<code>'])->assertUnprocessable();
        $this->putJson($url, ['tracking_code' => ''])->assertOk()->assertJsonPath('shipment.tracking_code', null);
        $this->putJson('/api/orderpick/orders/'.$order.'/shipments/00000000-0000-4000-8000-000000000000/tracking', ['tracking_code' => 'X1'])->assertNotFound();
        $this->putJson('/api/orderpick/orders/00000000-0000-4000-8000-000000000000/shipments/'.$shipment.'/tracking', ['tracking_code' => 'X1'])->assertNotFound();
        $this->assertSame(2, DB::table('audit_log')->where('event', 'orderpick.tracking_set')->count());
        // A shipment with a made label keeps the code of that label.
        DB::table('web_order_shipments')->where('id', $shipment)->update(['label_at' => now(), 'tracking_code' => 'DPD123']);
        $this->putJson($url, ['tracking_code' => 'OTHER1'])->assertConflict()->assertJsonPath('code', 'has_label');
        $this->assertSame('DPD123', DB::table('web_order_shipments')->where('id', $shipment)->value('tracking_code'));
    }

    public function test_a_tracking_code_typed_with_the_shipment_is_stored_and_checked(): void
    {
        $this->stocked('SPR-1', '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]]);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $line = $this->lineId($order, 'SPR-1');

        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $line, 'qty' => 1]], 'shipment_count' => 0, 'tracking_code' => 'bad<code>'])
            ->assertUnprocessable();
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $line, 'qty' => 1]], 'shipment_count' => 0, 'tracking_code' => ' 3SABC 123 '])
            ->assertCreated()->assertJsonPath('shipment.tracking_code', '3SABC 123');
        $this->assertSame('3SABC 123', DB::table('web_order_shipments')->where('web_order_id', $order)->value('tracking_code'));
    }

    public function test_the_backorder_list_shows_open_lines_of_partly_shipped_orders_to_voorraad_only(): void
    {
        $this->stocked('SPR-1', '10');
        $this->stocked('SPR-2', '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 5]]);
        $this->placeOrder([['code' => 'SPR-2', 'qty' => 1]]);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 2]], 'shipment_count' => 0])->assertCreated();
        $this->actingAs(User::factory()->withRights('magazijn.volledig')->create());
        $this->getJson('/api/orderpick/backorders')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->getJson('/api/orderpick/backorders')->assertOk()->assertJsonCount(1, 'data')->json('data');
        $this->assertSame(3, $rows[0]['remaining']);
        $this->assertSame(2, $rows[0]['shipped']);
        $this->assertSame('onvoldoende_voorraad', $rows[0]['reason']);
    }

    public function test_the_backorder_list_finds_a_backorder_behind_many_pickable_orders(): void
    {
        $this->stocked('SPR-1', '1000');
        $first = $this->placeOrder([['code' => 'SPR-1', 'qty' => 5]]);
        for ($index = 0; $index < 200; $index++) {
            $this->placeOrder([['code' => 'SPR-1', 'qty' => 1]]);
        }
        DB::table('web_orders')->where('id', $first)->update(['created_at' => now()->addDay()]);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$first.'/pick', ['lines' => [['line_id' => $this->lineId($first, 'SPR-1'), 'qty' => 2]], 'shipment_count' => 0])->assertCreated();

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/orderpick/backorders')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.order_id', $first);
    }

    public function test_an_order_without_partial_delivery_ships_in_one_go_or_not_at_all(): void
    {
        $article = $this->stocked('SPR-1', '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 5]]);
        $line = $this->lineId($order, 'SPR-1');

        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->putJson("/api/webshop/orders/{$order}/allow-partial", ['allow' => false])->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson("/api/webshop/orders/{$order}/allow-partial", ['allow' => 'misschien'])->assertUnprocessable();
        $this->putJson("/api/webshop/orders/{$order}/allow-partial", ['allow' => false])->assertOk()->assertJsonPath('order.allow_partial', false);

        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/orderpick/orders/'.$order)->assertOk()->assertJsonPath('order.allow_partial', false);
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $line, 'qty' => 2]], 'shipment_count' => 0])
            ->assertConflict()->assertJsonPath('code', 'partial_not_allowed');
        $this->assertEquals(10, $this->onHand($article));
        $this->assertSame(0, DB::table('web_order_backorder_log')->count());
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $line, 'qty' => 5]], 'shipment_count' => 0])->assertCreated()->assertJsonPath('complete', true);

        // A shipped order can no longer be switched.
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson("/api/webshop/orders/{$order}/allow-partial", ['allow' => true])->assertConflict()->assertJsonPath('code', 'not_open');
    }

    public function test_a_line_left_on_backorder_is_logged_with_its_reason(): void
    {
        $article = $this->stocked('SPR-1', '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 5]]);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $line = $this->lineId($order, 'SPR-1');

        // Without a reason the default is "onvoldoende voorraad".
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $line, 'qty' => 2]], 'shipment_count' => 0])->assertCreated();
        $entry = DB::table('web_order_backorder_log')->where('web_order_id', $order)->sole();
        $this->assertSame(3, $entry->qty);
        $this->assertSame('onvoldoende_voorraad', $entry->reason);
        $this->assertNull($entry->stock_before);
        $this->getJson('/api/orderpick/orders/'.$order)->assertOk()->assertJsonPath('order.backorder_log.0.qty', 3)->assertJsonPath('order.backorder_log.0.stock_before', null);
        $this->assertEquals(8, $this->onHand($article));
    }

    public function test_a_picker_without_the_right_voorraad_cannot_correct_the_stock(): void
    {
        $article = $this->stocked('SPR-1', '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 5]]);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $line = $this->lineId($order, 'SPR-1');

        $this->postJson('/api/orderpick/orders/'.$order.'/pick', [
            'lines' => [['line_id' => $line, 'qty' => 1]], 'shipment_count' => 0,
            'backorder' => [['line_id' => $line, 'reason' => 'voorraad_klopte_niet', 'actual_stock' => 1000000]],
        ])->assertForbidden()->assertJsonPath('code', 'stock_right');
        $this->assertEquals(10, $this->onHand($article));
        $this->assertSame(0, StockMovement::query()->where('kind', StockMovement::CORRECTION)->count());
        $this->assertSame(0, DB::table('web_order_backorder_log')->count());
    }

    public function test_wrong_stock_is_corrected_to_the_counted_quantity_and_logged(): void
    {
        $article = $this->stocked('SPR-1', '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 5]]);
        $this->actingAs(User::factory()->admin()->create());
        $line = $this->lineId($order, 'SPR-1');

        $this->postJson('/api/orderpick/orders/'.$order.'/pick', [
            'lines' => [['line_id' => $line, 'qty' => 1]], 'shipment_count' => 0,
            'backorder' => [['line_id' => $line, 'reason' => 'voorraad_klopte_niet', 'actual_stock' => 1]],
        ])->assertCreated();

        $this->assertEquals(0, $this->onHand($article));
        $this->assertSame(StockMovement::CORRECTION, StockMovement::query()->where('article_id', $article->id)->where('kind', StockMovement::CORRECTION)->sole()->kind);
        $entry = DB::table('web_order_backorder_log')->where('web_order_id', $order)->sole();
        $this->assertSame('voorraad_klopte_niet', $entry->reason);
        $this->assertSame(10, $entry->stock_before);
        $this->assertSame(1, $entry->stock_after);
        $this->getJson('/api/orderpick/orders/'.$order)->assertOk()->assertJsonPath('order.backorder_log.0.stock_before', 10)->assertJsonPath('order.backorder_log.0.stock_after', 1);
    }

    public function test_wrong_stock_without_a_counted_quantity_is_refused(): void
    {
        $this->stocked('SPR-1', '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 5]]);
        $this->actingAs(User::factory()->admin()->create());
        $line = $this->lineId($order, 'SPR-1');

        $this->postJson('/api/orderpick/orders/'.$order.'/pick', [
            'lines' => [['line_id' => $line, 'qty' => 1]], 'shipment_count' => 0,
            'backorder' => [['line_id' => $line, 'reason' => 'voorraad_klopte_niet']],
        ])->assertStatus(422)->assertJsonPath('code', 'actual_stock_required');
        $this->assertSame(0, DB::table('web_order_backorder_log')->count());
    }

    public function test_a_counted_stock_below_what_is_in_the_shipment_is_refused(): void
    {
        $article = $this->stocked('SPR-1', '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 5]]);
        $this->actingAs(User::factory()->admin()->create());
        $line = $this->lineId($order, 'SPR-1');

        $this->postJson('/api/orderpick/orders/'.$order.'/pick', [
            'lines' => [['line_id' => $line, 'qty' => 3]], 'shipment_count' => 0,
            'backorder' => [['line_id' => $line, 'reason' => 'voorraad_klopte_niet', 'actual_stock' => 1]],
        ])->assertStatus(422)->assertJsonPath('code', 'actual_stock_low');
        $this->assertEquals(10, $this->onHand($article));
        $this->assertSame(0, DB::table('web_order_backorder_log')->count());
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', [
            'lines' => [['line_id' => $line, 'qty' => 3]], 'shipment_count' => 0,
            'backorder' => [['line_id' => $line, 'reason' => 'iets-anders']],
        ])->assertUnprocessable();
    }

    public function test_a_failed_mark_as_shipped_rolls_the_whole_pick_back(): void
    {
        Event::fake([OrderShipped::class]);
        $article = $this->stocked('SPR-1', '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]]);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $real = app(FulfilmentOrders::class);
        $this->app->bind(OrderSource::class, fn (): OrderSource => new class($real) implements OrderSource
        {
            public function __construct(private readonly FulfilmentOrders $real) {}

            public function pickable(int $limit): array
            {
                return $this->real->pickable($limit);
            }

            public function withBackorders(int $limit, array $shortIds = []): array
            {
                return $this->real->withBackorders($limit, $shortIds);
            }

            public function untouched(): array
            {
                return $this->real->untouched();
            }

            public function inPicking(array $articleIds, CarbonImmutable $since): array
            {
                return $this->real->inPicking($articleIds, $since);
            }

            public function find(string $id): ?PickOrder
            {
                return $this->real->find($id);
            }

            public function lockForShipping(string $id): ?PickOrder
            {
                return $this->real->lockForShipping($id);
            }

            public function markShipped(string $id): bool
            {
                return false;
            }

            public function markSlipsPrinted(array $ids): void
            {
                $this->real->markSlipsPrinted($ids);
            }

            public function setPicking(string $id, ?CarbonImmutable $startedAt, ?string $startedBy, ?CarbonImmutable $pickedAt): void
            {
                $this->real->setPicking($id, $startedAt, $startedBy, $pickedAt);
            }

            public function hasOpenSupplement(string $id): bool
            {
                return $this->real->hasOpenSupplement($id);
            }
        });

        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 2]], 'shipment_count' => 0])
            ->assertConflict()->assertJsonPath('code', 'changed');
        $this->assertSame(0, DB::table('web_order_shipments')->where('web_order_id', $order)->count());
        $this->assertEquals(10, $this->onHand($article));
        $this->assertEquals(2, $this->reserved($order));
        Event::assertNotDispatched(OrderShipped::class);
    }

    public function test_lines_without_a_stock_article_ship_with_the_last_pick_and_book_no_stock(): void
    {
        Event::fake([OrderShipped::class]);
        $article = $this->stocked('SPR-1', '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]]);
        $position = 2;
        foreach ([['Arbeid', 'ARBEID', 3], ['Korting 5%', 'KORTING', 1], ['Verdeler', 'VAL-MANIFOLD', 1]] as [$name, $code, $qty]) {
            $line = new WebOrderLine;
            $line->forceFill([
                'web_order_id' => $order, 'position' => $position++, 'article_id' => null, 'code' => $code, 'base_code' => $code, 'name' => $name, 'unit' => 'st',
                'qty' => $qty, 'vat_rate' => 21, 'unit_excl_cents' => 1000, 'unit_incl_cents' => 1210, 'line_excl_cents' => 1000 * $qty, 'line_incl_cents' => 1210 * $qty,
            ])->save();
        }
        $this->actingAs(User::factory()->withRole('picker')->create());

        // Nothing to scan for them: the picker only sees the stock line.
        $this->getJson('/api/orderpick/orders/'.$order)->assertOk()->assertJsonCount(1, 'order.lines')->assertJsonPath('order.lines.0.code', 'SPR-1');

        $body = ['lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 2]], 'shipment_count' => 0, 'client_id' => (string) Str::uuid()];
        $first = $this->postJson('/api/orderpick/orders/'.$order.'/pick', $body)
            ->assertCreated()->assertJsonPath('complete', true)->assertJsonCount(4, 'shipment.lines')->json('shipment.id');
        // The same pick again (lost answer) returns the first shipment although the server added lines to it.
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', $body)->assertCreated()->assertJsonPath('shipment.id', $first);
        $this->assertSame(WebOrder::SHIPPED, WebOrder::query()->whereKey($order)->value('status'));
        $this->assertEquals(8, $this->onHand($article));
        $this->assertSame(1, StockMovement::query()->where('kind', StockMovement::ISSUE)->count());
        Event::assertDispatched(OrderShipped::class, fn (OrderShipped $event): bool => $event->orderId === $order);
    }

    public function test_a_partial_pick_leaves_the_non_stock_lines_for_the_last_shipment(): void
    {
        $this->stocked('SPR-1', '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 3]]);
        $line = new WebOrderLine;
        $line->forceFill([
            'web_order_id' => $order, 'position' => 2, 'article_id' => null, 'code' => 'ARBEID', 'base_code' => 'ARBEID', 'name' => 'Arbeid', 'unit' => 'st',
            'qty' => 2, 'vat_rate' => 21, 'unit_excl_cents' => 1000, 'unit_incl_cents' => 1210, 'line_excl_cents' => 2000, 'line_incl_cents' => 2420,
        ])->save();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $spr = $this->lineId($order, 'SPR-1');

        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $spr, 'qty' => 1]], 'shipment_count' => 0])
            ->assertCreated()->assertJsonPath('complete', false)->assertJsonCount(1, 'shipment.lines');
        $this->assertSame(0, (int) DB::table('web_order_backorder_log')->where('web_order_line_id', $line->id)->count());
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $line->id, 'qty' => 1]], 'shipment_count' => 1])->assertUnprocessable()->assertJsonPath('code', 'unknown_line');
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $spr, 'qty' => 2]], 'shipment_count' => 1])
            ->assertCreated()->assertJsonPath('complete', true)->assertJsonCount(2, 'shipment.lines');
        $this->assertSame(WebOrder::SHIPPED, WebOrder::query()->whereKey($order)->value('status'));
    }

    public function test_a_labour_line_left_open_after_all_stock_shipped_can_still_be_picked(): void
    {
        $this->stocked('SPR-1', '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 1]]);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $stock = $this->lineId($order, 'SPR-1');
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $stock, 'qty' => 1]], 'shipment_count' => 0])->assertCreated();
        // Legacy state: all stock shipped, a labour line was left behind on an open order.
        $line = new WebOrderLine;
        $line->forceFill([
            'web_order_id' => $order, 'position' => 2, 'article_id' => null, 'code' => 'ARBEID', 'base_code' => 'ARBEID', 'name' => 'Arbeid', 'unit' => 'st',
            'qty' => 1, 'vat_rate' => 21, 'unit_excl_cents' => 1000, 'unit_incl_cents' => 1210, 'line_excl_cents' => 1000, 'line_incl_cents' => 1210,
        ])->save();
        WebOrder::query()->whereKey($order)->update(['status' => WebOrder::NEW]);

        $this->getJson('/api/orderpick/orders')->assertOk()->assertJsonPath('data.0.waiting_for_stock', false);
        $this->getJson('/api/orderpick/orders/'.$order)->assertOk()->assertJsonCount(1, 'order.lines')->assertJsonPath('order.lines.0.code', 'ARBEID');
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $line->id, 'qty' => 1]], 'shipment_count' => 1])
            ->assertCreated()->assertJsonPath('complete', true);
    }

    public function test_an_order_with_only_non_stock_lines_can_be_picked_and_shipped(): void
    {
        $this->stocked('SPR-1', '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 1]]);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $stock = $this->lineId($order, 'SPR-1');
        WebOrderLine::query()->whereKey($stock)->update(['article_id' => null, 'code' => 'ARBEID', 'base_code' => 'ARBEID']);

        $this->getJson('/api/orderpick/orders')->assertOk()->assertJsonPath('data.0.waiting_for_stock', false);
        $this->getJson('/api/orderpick/orders/'.$order)->assertOk()->assertJsonCount(1, 'order.lines');
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $stock, 'qty' => 1]], 'shipment_count' => 0])
            ->assertCreated()->assertJsonPath('complete', true);
        $this->assertSame(WebOrder::SHIPPED, WebOrder::query()->whereKey($order)->value('status'));
    }

    public function test_a_packaging_line_books_the_base_units(): void
    {
        $article = $this->stocked('SPR-1', '10');
        $this->packaging($article, 'DOOS', 3);
        $order = $this->placeOrder([['code' => 'SPR-1@DOOS', 'qty' => 2]]);
        $this->actingAs(User::factory()->withRole('picker')->create());

        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $this->lineId($order, 'SPR-1@DOOS'), 'qty' => 2]], 'shipment_count' => 0])
            ->assertCreated()->assertJsonPath('complete', true);
        $this->assertEquals(4, $this->onHand($article));
    }

    public function test_invalid_picks_are_refused_and_book_nothing(): void
    {
        $article = $this->stocked('SPR-1', '5');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]]);
        $other = $this->placeOrder([['code' => 'SPR-1', 'qty' => 1]]);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $line = $this->lineId($order, 'SPR-1');

        $this->postJson('/api/orderpick/orders/'.$order.'/pick', [])->assertUnprocessable()->assertJsonValidationErrors(['lines', 'shipment_count']);
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => 'x', 'qty' => -1]], 'shipment_count' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors(['lines.0.line_id', 'lines.0.qty']);
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $line, 'qty' => 3]], 'shipment_count' => 0])
            ->assertUnprocessable()->assertJsonPath('code', 'too_many');
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $line, 'qty' => 0]], 'shipment_count' => 0])
            ->assertUnprocessable()->assertJsonPath('code', 'nothing_picked');
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $this->lineId($other, 'SPR-1'), 'qty' => 1]], 'shipment_count' => 0])
            ->assertUnprocessable()->assertJsonPath('code', 'unknown_line');

        // The shelf holds less than the system says: nothing leaves, the order stays as it was.
        StockLevel::query()->where('article_id', $article->id)->update(['on_hand' => '1.0000']);
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $line, 'qty' => 2]], 'shipment_count' => 0])
            ->assertConflict()->assertJsonPath('code', 'not_enough_stock')->assertJsonPath('short', [$article->id]);
        $this->assertSame(0, DB::table('web_order_shipments')->count());
        $this->assertSame(0, StockMovement::query()->where('kind', StockMovement::ISSUE)->count());
    }

    public function test_unpaid_and_cancelled_orders_cannot_be_picked(): void
    {
        $this->stocked('SPR-1', '5');
        $online = $this->placeOrder([['code' => 'SPR-1', 'qty' => 1]], ['payment_method' => 'online', 'customer_id' => null]);
        $cancelled = $this->placeOrder([['code' => 'SPR-1', 'qty' => 1]]);
        DB::table('web_orders')->where('id', $cancelled)->update(['status' => WebOrder::CANCELLED]);
        $this->actingAs(User::factory()->withRole('picker')->create());

        $this->getJson('/api/orderpick/orders/'.$online)->assertConflict()->assertJsonPath('code', 'not_pickable');
        $this->postJson('/api/orderpick/orders/'.$cancelled.'/pick', ['lines' => [['line_id' => $this->lineId($cancelled, 'SPR-1'), 'qty' => 1]], 'shipment_count' => 0])
            ->assertConflict()->assertJsonPath('code', 'not_pickable');

        DB::table('web_orders')->where('id', $online)->update(['pay_status' => WebOrder::PAY_PAID]);
        $this->getJson('/api/orderpick/orders/'.$online)->assertOk();
    }

    public function test_an_order_of_another_organisation_is_not_found(): void
    {
        $this->stocked('SPR-1', '5');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 1]]);
        $line = $this->lineId($order, 'SPR-1');
        $this->actingAs(User::factory()->withRole('picker')->create());
        $shipment = $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $line, 'qty' => 1]], 'shipment_count' => 0])->assertCreated()->json('shipment.id');
        $this->assertIsString($shipment);
        $other = Tenant::query()->create(['name' => 'Andere organisatie'])->id;
        DB::table('web_order_lines')->where('web_order_id', $order)->update(['tenant_id' => $other]);
        DB::table('web_order_shipments')->where('web_order_id', $order)->update(['tenant_id' => $other]);
        DB::table('web_orders')->where('id', $order)->update(['tenant_id' => $other]);
        $this->actingAs(User::factory()->withRole('picker')->create());

        $this->getJson('/api/orderpick/orders')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/orderpick/orders/'.$order)->assertNotFound();
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $line, 'qty' => 1]], 'shipment_count' => 0])->assertNotFound();
        $this->getJson('/api/orderpick/orders/'.$order.'/shipments/00000000-0000-4000-8000-000000000000/packing-slip.pdf')->assertNotFound();
        $this->putJson('/api/orderpick/orders/'.$order.'/shipments/'.$shipment.'/tracking', ['tracking_code' => 'X1'])->assertNotFound();

        $this->actingAs(User::factory()->admin()->create());
        $this->putJson("/api/webshop/orders/{$order}/allow-partial", ['allow' => false])->assertNotFound();
        $this->assertTrue((bool) DB::table('web_orders')->where('id', $order)->value('allow_partial'));
    }

    public function test_packing_slip_of_a_shipment(): void
    {
        $this->stocked('SPR-1', '5');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]]);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $shipment = $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 1]], 'shipment_count' => 0])
            ->assertCreated()->json('shipment.id');
        $this->assertIsString($shipment);

        $response = $this->get('/api/orderpick/orders/'.$order.'/shipments/'.$shipment.'/packing-slip.pdf')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->get('/api/orderpick/orders/'.$order.'/shipments/00000000-0000-4000-8000-000000000000/packing-slip.pdf')->assertNotFound();
        $this->assertSame(1, DB::table('audit_log')->where('event', 'orderpick.packing_slip')->count());
    }

    public function test_pre_pick_slips_of_several_orders_in_one_pdf_and_marked_printed(): void
    {
        $this->stocked('SPR-1', '5');
        $first = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]]);
        $second = $this->placeOrder([['code' => 'SPR-1', 'qty' => 1]]);
        $this->actingAs(User::factory()->withRights('voorraad.volledig')->create());
        $this->postJson('/api/orderpick/packing-slips', ['ids' => [$first]])->assertForbidden();
        $this->actingAs(User::factory()->withRole('picker')->create());

        $this->getJson('/api/orderpick/orders')->assertOk()->assertJsonPath('data.0.slip_printed_at', null);
        $response = $this->postJson('/api/orderpick/packing-slips', ['ids' => [$first, $second]])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
        $this->assertSame(2, DB::table('web_orders')->whereNotNull('packing_slip_printed_at')->count());
        $this->getJson('/api/orderpick/orders')->assertOk()->assertJsonPath('data.0.slip_printed_at', fn ($value): bool => is_string($value));
        $this->assertSame(1, DB::table('audit_log')->where('event', 'orderpick.packing_slips')->count());

        $this->postJson('/api/orderpick/packing-slips', ['ids' => []])->assertUnprocessable();
        $this->postJson('/api/orderpick/packing-slips', ['ids' => ['niet-een-uuid']])->assertUnprocessable();
    }

    public function test_pre_pick_slips_refuse_an_order_that_cannot_be_picked_and_print_nothing(): void
    {
        $this->stocked('SPR-1', '5');
        $ready = $this->placeOrder([['code' => 'SPR-1', 'qty' => 1]]);
        $this->actingAs(User::factory()->withRole('picker')->create());

        $this->postJson('/api/orderpick/packing-slips', ['ids' => [$ready, '00000000-0000-4000-8000-000000000000']])
            ->assertConflict()->assertJsonPath('code', 'slips_refused');
        $this->assertSame(0, DB::table('web_orders')->whereNotNull('packing_slip_printed_at')->count());

        DB::table('web_orders')->where('id', $ready)->update(['dropshipping' => true, 'dropship_proof_email' => 'bewijs@example.nl']);
        $this->postJson('/api/orderpick/packing-slips', ['ids' => [$ready]])->assertConflict()->assertJsonPath('code', 'slips_refused');
    }

    public function test_writing_needs_the_module_orderpick(): void
    {
        $this->stocked('SPR-1', '5');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 1]]);
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['orderpick' => false]]);
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 1]], 'shipment_count' => 0])
            ->assertStatus(409)->assertJsonPath('code', 'module_off');
    }

    private function onHand(Article $article): float
    {
        return (float) StockLevel::query()->where('article_id', $article->id)->sole()->on_hand;
    }

    private function reserved(string $orderId): float
    {
        return (float) StockReservation::query()->where('web_order_id', $orderId)->sole()->quantity;
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function stocked(string $code, string $quantity, array $fields = []): Article
    {
        $article = $this->shopArticle($code, 1000, $fields);
        $this->actingAs(User::factory()->staff()->create());
        $this->receive($article, $quantity);

        return $article;
    }

    public function test_an_article_without_stock_keeping_is_ordered_and_picked_without_stock(): void
    {
        $this->stocked('SPR-1', '5');
        $free = $this->shopArticle('KIT-1', 1000, ['stock_managed' => false]);
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 1], ['code' => 'KIT-1', 'qty' => 3]]);
        $this->assertFalse(StockReservation::query()->where('article_id', $free->id)->exists());
        $this->actingAs(User::factory()->withRole('picker')->create());

        $detail = $this->getJson('/api/orderpick/orders/'.$order)->assertOk();
        $lines = array_column((array) $detail->json('order.lines'), 'ready', 'code');
        $this->assertSame(3, $lines['KIT-1']);
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['shipment_count' => 0, 'lines' => [
            ['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 1], ['line_id' => $this->lineId($order, 'KIT-1'), 'qty' => 3],
        ]])->assertCreated()->assertJsonPath('complete', true);

        $this->assertFalse(StockMovement::query()->where('article_id', $free->id)->exists());
        $this->assertFalse(StockReservation::query()->where('article_id', $free->id)->exists());
    }
}
