<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\MollieGateway;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\Orders\PaymentGateway;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderPaid;
use App\Domains\Webshop\StockAvailability;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Orders through the webshop API (ADR 0046): placing, access per customer or guest token, and online payment
 * with the outcome asked from Mollie.
 */
final class ShopOrdersTest extends TestCase
{
    use RefreshDatabase, WebshopTestHelpers;

    /** What the fake Mollie answers on GET: status and amount of the payment. */
    private string $mollieStatus = 'open';

    private string $mollieAmount = '';

    private string $mollieOrderId = '';

    protected function setUp(): void
    {
        parent::setUp();
        // Orders are about pricing and payment here; stock levels have their own tests (domain Stock).
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->app->instance(PaymentGateway::class, new MollieGateway('test_key'));
        Http::fake(function (ClientRequest $request) {
            if ($request->method() === 'POST') {
                $amount = data_get($request->data(), 'amount.value');
                $orderId = data_get($request->data(), 'metadata.order_id');
                $this->mollieAmount = is_string($amount) ? $amount : '';
                $this->mollieOrderId = is_string($orderId) ? $orderId : '';
            }

            return Http::response([
                'id' => 'tr_test1234',
                'status' => $request->method() === 'POST' ? 'open' : $this->mollieStatus,
                'amount' => ['currency' => 'EUR', 'value' => $this->mollieAmount],
                'metadata' => ['order_id' => $this->mollieOrderId],
                '_links' => ['checkout' => ['href' => 'https://www.mollie.com/checkout/test']],
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function order(array $fields = []): array
    {
        return [
            'customer_id' => null,
            'name' => 'Jan Tuin',
            'email' => 'Jan@Example.NL',
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071aa', 'city' => 'Nunspeet', 'country' => 'nl'],
            'shipping_method' => 'dpd',
            'shipping_excl_cents' => 595,
            'payment_method' => 'online',
            'lines' => [['code' => 'SPR-1', 'qty' => 2]],
            ...$fields,
        ];
    }

    public function test_only_a_shop_client_places_orders_and_input_is_checked(): void
    {
        $this->postJson('/api/shop/orders', $this->order())->assertUnauthorized();
        $this->postJson('/api/shop/orders', $this->order(['lines' => [], 'shipping_method' => 'drone']), $this->shopHeaders())
            ->assertUnprocessable()->assertJsonValidationErrors(['lines', 'shipping_method']);
        $this->postJson('/api/shop/orders', $this->order(['address' => ['street' => 'x']]), $this->shopHeaders())
            ->assertUnprocessable()->assertJsonValidationErrors(['address.name', 'address.city']);
    }

    public function test_guessing_shop_tokens_is_limited(): void
    {
        for ($attempt = 0; $attempt < 120; $attempt++) {
            $this->getJson('/api/shop/orders/00000000-0000-4000-8000-000000000000', ['Authorization' => 'Bearer shp_wrong'])->assertUnauthorized();
        }
        $this->getJson('/api/shop/orders/00000000-0000-4000-8000-000000000000', ['Authorization' => 'Bearer shp_wrong'])->assertTooManyRequests();
    }

    public function test_guest_order_is_priced_here_and_only_seen_with_its_token(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $headers = $this->shopHeaders();

        $response = $this->postJson('/api/shop/orders', $this->order(), $headers)->assertCreated()
            ->assertJsonPath('order.number', 'WEB-'.now('Europe/Amsterdam')->year.'-0001')
            ->assertJsonPath('order.guest', true)
            ->assertJsonPath('order.email', 'jan@example.nl')
            ->assertJsonPath('order.address.postcode', '8071AA')
            ->assertJsonPath('order.pay_status', 'open')
            // 2 x 12,10 incl. + shipping 5,95 + 1,25 VAT.
            ->assertJsonPath('order.lines.0.line_incl_cents', 2420)
            ->assertJsonPath('order.shipping_vat_cents', 125)
            ->assertJsonPath('order.total_incl_cents', 3140)
            ->assertJsonMissingPath('order.guest_token_hash');
        $token = $response->json('guest_token');
        $this->assertIsString($token);
        $id = $response->json('order.id');
        $this->assertIsString($id);
        $this->assertSame(hash('sha256', $token), DB::table('web_orders')->where('id', $id)->value('guest_token_hash'));

        $this->getJson('/api/shop/orders/'.$id, $headers + ['X-Guest-Token' => $token])->assertOk()->assertJsonPath('order.lines.0.qty', 2);
        $this->getJson('/api/shop/orders/'.$id, $headers)->assertNotFound();
        $this->getJson('/api/shop/orders/'.$id, $headers + ['X-Guest-Token' => 'gst_wrong'])->assertNotFound();

        $this->postJson('/api/shop/orders', $this->order(), $headers)->assertCreated()
            ->assertJsonPath('order.number', 'WEB-'.now('Europe/Amsterdam')->year.'-0002');
    }

    public function test_guest_pays_online_and_online_needs_a_provider(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $headers = $this->shopHeaders();
        $this->postJson('/api/shop/orders', $this->order(['payment_method' => 'rekening']), $headers)
            ->assertUnprocessable()->assertJsonPath('code', 'guest_online_only');
        $this->postJson('/api/shop/orders', $this->order(['shipping_method' => 'ophalen']), $headers)
            ->assertUnprocessable()->assertJsonPath('code', 'pickup_is_free');

        $this->app->forgetInstance(PaymentGateway::class);
        $this->app->offsetUnset(PaymentGateway::class);
        $this->postJson('/api/shop/orders', $this->order(), $headers)->assertConflict()->assertJsonPath('code', 'payment_unavailable');
        $this->assertSame(0, WebOrder::query()->count());
    }

    public function test_business_customer_orders_on_account_and_sees_only_own_orders(): void
    {
        $this->shopArticle('SPR-1', 1000, ['business_price_cents' => 800]);
        $customer = $this->customer('zakelijk');
        $other = $this->customer();
        $headers = $this->shopHeaders();
        $spy = new class implements OrderStock
        {
            /** @var list<list<array{article_id: string, qty: int}>> */
            public array $calls = [];

            public function reserve(WebOrder $order, array $lines): void
            {
                $this->calls[] = $lines;
            }

            public function release(WebOrder $order): void {}
        };
        $this->app->instance(OrderStock::class, $spy);

        $id = $this->postJson('/api/shop/orders', $this->order(['customer_id' => $customer->id, 'payment_method' => 'rekening']), $headers)
            ->assertCreated()
            ->assertJsonPath('guest_token', null)
            ->assertJsonPath('order.customer_group', 'zakelijk')
            ->assertJsonPath('order.prices_excl', true)
            ->assertJsonPath('order.pay_status', null)
            // 2 x 8,00 + 5,95 excl.; VAT 21%.
            ->assertJsonPath('order.excl_cents', 2195)
            ->json('order.id');
        $this->assertIsString($id);
        $this->assertSame([[['article_id' => DB::table('articles')->value('id'), 'qty' => 2]]], $spy->calls);

        $this->getJson('/api/shop/orders/'.$id.'?customer_id='.$customer->id, $headers)->assertOk();
        $this->getJson('/api/shop/orders/'.$id.'?customer_id='.$other->id, $headers)->assertNotFound();
        $this->getJson('/api/shop/customers/'.$customer->id.'/orders', $headers)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/shop/customers/'.$other->id.'/orders', $headers)->assertOk()->assertJsonCount(0, 'data');

        $this->postJson('/api/shop/orders', $this->order(['customer_id' => $customer->id, 'lines' => [['code' => 'NOPE', 'qty' => 1]]]), $headers)
            ->assertConflict()->assertJsonPath('code', 'cart_not_orderable')->assertJsonPath('cart.missing.0', 'NOPE');
        $this->postJson('/api/shop/orders', $this->order(['customer_id' => '00000000-0000-4000-8000-000000000000']), $headers)
            ->assertNotFound()->assertJsonPath('code', 'customer_not_found');
    }

    public function test_payment_outcome_comes_from_mollie_and_paid_is_set_once(): void
    {
        Event::fake([WebOrderPaid::class]);
        $this->shopArticle('SPR-1', 1000);
        $headers = $this->shopHeaders();
        $placed = $this->postJson('/api/shop/orders', $this->order(), $headers)->assertCreated();
        $id = $placed->json('order.id');
        $token = $placed->json('guest_token');
        $this->assertIsString($id);
        $this->assertIsString($token);
        $guest = $headers + ['X-Guest-Token' => $token];

        $this->postJson('/api/shop/orders/'.$id.'/payment', ['redirect_url' => 'https://shop.test/bestelling'], $headers)->assertNotFound();
        $this->postJson('/api/shop/orders/'.$id.'/payment', ['redirect_url' => 'javascript:alert(1)'], $guest)->assertUnprocessable();
        $this->postJson('/api/shop/orders/'.$id.'/payment', ['redirect_url' => 'https://shop.test/bestelling'], $guest)
            ->assertOk()->assertJsonPath('checkout_url', 'https://www.mollie.com/checkout/test');
        $this->assertSame('31.40', $this->mollieAmount);

        // The webhook body proves nothing: Mollie still says open.
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1234'])->assertOk();
        $this->assertSame('open', WebOrder::query()->whereKey($id)->value('pay_status'));

        // A paid payment of another order does not count.
        $this->mollieStatus = 'paid';
        $realOrder = $this->mollieOrderId;
        $this->mollieOrderId = '00000000-0000-4000-8000-000000000000';
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1234'])->assertOk();
        $this->assertSame('open', WebOrder::query()->whereKey($id)->value('pay_status'));

        $this->mollieOrderId = $realOrder;
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1234'])->assertOk();
        $this->postJson('/api/shop/orders/'.$id.'/payment/sync', [], $guest)->assertOk()->assertJsonPath('pay_status', 'betaald');
        Event::assertDispatchedTimes(WebOrderPaid::class, 1);
        $this->postJson('/api/shop/orders/'.$id.'/payment', ['redirect_url' => 'https://shop.test/bestelling'], $guest)
            ->assertConflict()->assertJsonPath('code', 'already_paid');

        $this->post('/api/public/webshop/payments/00000000-0000-4000-8000-000000000000', ['id' => 'tr_test1234'])->assertOk();
    }

    public function test_order_of_another_tenant_is_not_found(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $customer = $this->customer();
        $headers = $this->shopHeaders();
        $id = $this->postJson('/api/shop/orders', $this->order(['customer_id' => $customer->id, 'payment_method' => 'rekening']), $headers)
            ->assertCreated()->json('order.id');
        $this->assertIsString($id);
        DB::table('web_orders')->where('id', $id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);

        $this->getJson('/api/shop/orders/'.$id.'?customer_id='.$customer->id, $headers)->assertNotFound();
        $this->getJson('/api/shop/customers/'.$customer->id.'/orders', $headers)->assertOk()->assertJsonCount(0, 'data');
    }
}
