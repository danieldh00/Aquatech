<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Orderpick\Shipment;
use App\Domains\Orderpick\ShipmentLine;
use App\Domains\Webshop\IncomingDeliveries;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\NoOrderStock;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\StockAvailability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WebshopOn;
use Tests\Support\ShopCustomerSession;
use Tests\TestCase;

/**
 * Backorders in the shop (TAK-0046): per line ordered, delivered and open with an expected date, the label in the order
 * list and the overview of open backorder lines, only for the own customer.
 */
final class CustomerBackordersTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    /** @var array<string, string> */
    private array $headers = [];

    /** @var array<string, string> */
    private array $expected = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->app->instance(OrderStock::class, new NoOrderStock);
        $this->mock(IncomingDeliveries::class)->shouldReceive('expectedOn')
            ->andReturnUsing(fn (array $articleIds): array => array_filter($this->expected, static fn (string $id): bool => in_array($id, $articleIds, true), ARRAY_FILTER_USE_KEY));
        $this->headers = $this->shopHeaders();
    }

    /**
     * An order on account of the customer with two lines (SPR-1 x2, KK-32 x10).
     */
    private function order(string $customerId): string
    {
        $id = $this->postJson('/api/shop/orders', [
            'customer_id' => $customerId, 'name' => 'Jan Tuin', 'email' => 'jan@example.nl',
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'form_ms' => 5000, 'shipping_method' => 'dpd', 'shipping_excl_cents' => 595, 'payment_method' => 'rekening',
            'lines' => [['code' => 'SPR-1', 'qty' => 2], ['code' => 'KK-32', 'qty' => 10]],
        ], ShopCustomerSession::headers($this->headers, $customerId))->assertCreated()->json('order.id');
        $this->assertIsString($id);

        return $id;
    }

    private function ship(string $orderId, string $code, int $qty, ?string $tracking = null): void
    {
        $line = WebOrder::query()->findOrFail($orderId)->lines->firstWhere('code', $code);
        $this->assertNotNull($line);
        $shipment = new Shipment;
        $shipment->forceFill(['web_order_id' => $orderId, 'number' => 1 + Shipment::query()->where('web_order_id', $orderId)->count(), 'shipped_by_name' => 'Magazijn', 'carrier' => 'dpd', 'tracking_code' => $tracking])->save();
        $shipmentLine = new ShipmentLine;
        $shipmentLine->forceFill(['shipment_id' => $shipment->id, 'web_order_line_id' => $line->id, 'qty' => $qty])->save();
    }

    public function test_order_page_shows_ordered_delivered_and_backorder_per_line_with_the_expected_date(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $article = $this->shopArticle('KK-32', 500);
        $customer = $this->customer();
        $order = $this->order($customer->id);
        $url = '/api/shop/orders/'.$order;
        $headers = ShopCustomerSession::headers($this->headers, $customer->id);

        // Nothing shipped: no backorder, just open.
        $this->getJson($url, $headers)->assertOk()->assertJsonPath('order.fulfilment.has_backorder', false)
            ->assertJsonPath('order.fulfilment.lines.1.status', 'open')->assertJsonPath('order.fulfilment.lines.1.backorder', 0);

        $this->ship($order, 'SPR-1', 2);
        $this->ship($order, 'KK-32', 4, 'TT123');
        $this->expected[$article->id] = '2026-12-28';
        $response = $this->getJson($url, $headers)->assertOk()
            ->assertJsonPath('order.fulfilment.has_backorder', true)
            ->assertJsonPath('order.fulfilment.lines.0.code', 'SPR-1')
            ->assertJsonPath('order.fulfilment.lines.0.status', 'geleverd')
            ->assertJsonPath('order.fulfilment.lines.0.backorder', 0)
            ->assertJsonPath('order.fulfilment.lines.1.ordered', 10)
            ->assertJsonPath('order.fulfilment.lines.1.delivered', 4)
            ->assertJsonPath('order.fulfilment.lines.1.backorder', 6)
            ->assertJsonPath('order.fulfilment.lines.1.status', 'deels_geleverd')
            ->assertJsonPath('order.fulfilment.lines.1.expected_on', '2026-12-28')
            ->assertJsonPath('order.fulfilment.shipments.1.tracking_code', 'TT123');
        $this->assertStringNotContainsString('reason', (string) $response->getContent());

        // No purchase order with a date: the shop shows "Levertijd volgt".
        $this->expected = [];
        $this->getJson($url, $headers)->assertOk()->assertJsonPath('order.fulfilment.lines.1.expected_on', null);
    }

    public function test_list_labels_orders_with_an_open_backorder_and_the_overview_lists_the_open_lines(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $article = $this->shopArticle('KK-32', 500);
        $customer = $this->customer();
        $partly = $this->order($customer->id);
        $untouched = $this->order($customer->id);
        $done = $this->order($customer->id);
        $this->ship($partly, 'KK-32', 4);
        $this->ship($done, 'SPR-1', 2);
        $this->ship($done, 'KK-32', 10);
        $this->expected[$article->id] = '2026-12-28';

        $orders = $this->getJson('/api/shop/account/orders', ShopCustomerSession::headers($this->headers, $customer->id))->assertOk()->json('data');
        $this->assertIsArray($orders);
        $flags = [];
        foreach ($orders as $row) {
            $this->assertIsArray($row);
            $this->assertIsString($row['id']);
            $flags[$row['id']] = $row['has_backorder'];
        }
        $this->assertTrue($flags[$partly]);
        $this->assertFalse($flags[$untouched]);
        $this->assertFalse($flags[$done]);

        $lines = $this->getJson('/api/shop/account/backorders', ShopCustomerSession::headers($this->headers, $customer->id))->assertOk()->json('data');
        $this->assertIsArray($lines);
        $this->assertCount(2, $lines);
        $this->assertSame([$partly, $partly], array_column($lines, 'order_id'));
        $this->assertSame(['SPR-1', 'KK-32'], array_column($lines, 'code'));
        $this->assertSame([2, 6], array_column($lines, 'backorder'));
        $this->assertSame([null, '2026-12-28'], array_column($lines, 'expected_on'));
    }

    public function test_a_customer_never_sees_the_backorders_of_another_customer(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $this->shopArticle('KK-32', 500);
        $customer = $this->customer();
        $other = $this->customer();
        $order = $this->order($customer->id);
        $this->ship($order, 'KK-32', 4);

        $this->getJson('/api/shop/orders/'.$order, ShopCustomerSession::headers($this->headers, $other->id))->assertNotFound();
        $this->getJson('/api/shop/account/backorders', ShopCustomerSession::headers($this->headers, $other->id))->assertOk()->assertJsonPath('data', []);
        $this->getJson('/api/shop/account/backorders')->assertUnauthorized();
        // The shop client token alone no longer names a customer (Melding: TAK-0203).
        $this->getJson('/api/shop/account/backorders', $this->headers)->assertUnauthorized();
        $this->getJson('/api/shop/customers/'.$customer->id.'/backorders', $this->headers)->assertNotFound();
    }
}
