<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Article;
use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\Visma\VismaPayload;
use App\Domains\Invoices\WebOrderInvoicer;
use App\Domains\Invoices\WebReturnCreditor;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\NoOrderStock;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\Orders\SettingsPayments;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use App\Domains\Webshop\Orders\WebOrderPaid;
use App\Domains\Webshop\Returns\Returns;
use App\Domains\Webshop\Returns\WebReturn;
use App\Domains\Webshop\Returns\WebReturnLine;
use App\Domains\Webshop\ShippingClasses\ShippingClass;
use App\Domains\Webshop\ShippingSettings;
use App\Domains\Webshop\StockAvailability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakesPdok;
use Tests\TestCase;

/**
 * The whole money flow of the shop end to end, as a guest goes through it (Melding: TAK-0302, audit T-14): cart,
 * Afrekenen, the order placed with totals and shipping worked out on the server, the payment page of Mollie, the
 * webhook that turns the order paid and the order page that thanks the customer. Every step goes through the real
 * routes, controllers and the real Mollie gateway (SettingsPayments, MollieGateway); only Mollie's API itself is a
 * fake (Http::fake on api.mollie.com), so no key or network call is used. Each step's own details are tested in
 * CheckoutFormTest, ShopOrderNativePageTest, ShopOrderVisitFormsTest and ShopOrdersTest; this test fails when the chain
 * breaks anywhere.
 */
final class CheckoutMollieFlowTest extends TestCase
{
    use FakesPdok, RefreshDatabase, WebshopTestHelpers;

    private const string CODE = 'SPR-1';

    private const string PAYMENT_ID = 'tr_flow1234';

    /** What the fake Mollie says about the payment when it is asked (GET). */
    private string $mollieStatus = 'open';

    /** @var array<array-key, mixed> the body the shop sent to create the payment */
    private array $created = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->app->instance(OrderStock::class, new NoOrderStock);
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        Mail::fake();
        Event::fake([WebOrderPaid::class]);
        $this->fakePdok();
        Http::fake([
            'ec.europa.eu/*' => Http::response('', 503),
            'ssr.test:13714/*' => fn (ClientRequest $request) => Http::response([
                'head' => ['<title>x</title>'],
                'body' => '<body>'.json_encode(['page' => data_get($request->data(), 'props.model.page')]).'</body>',
            ]),
            // Mollie: a POST creates the payment (open, with a checkout page), a GET tells its current status.
            'api.mollie.com/*' => function (ClientRequest $request) {
                if ($request->method() === 'POST') {
                    $this->created = $request->data();
                }

                return Http::response([
                    'id' => self::PAYMENT_ID,
                    'status' => $request->method() === 'POST' ? 'open' : $this->mollieStatus,
                    'amount' => data_get($this->created, 'amount'),
                    'metadata' => data_get($this->created, 'metadata'),
                    '_links' => ['checkout' => ['href' => 'https://www.mollie.com/checkout/flow']],
                ]);
            },
        ]);
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'webshop-gast' => true]);
        app(Settings::class)->set('shopPublicUrl', 'https://shop.test/');
        // A test key in the settings: the real gateway is used, its calls end at the fake above.
        app(Settings::class)->set(SettingsPayments::KEY_SETTING, 'test_'.str_repeat('a', 30));
        // 10.00 excl. VAT = 12.10 incl.; no weight, so the shop's default weight (1 kg): DPD 6.95.
        $this->shopArticle(self::CODE, 1000);
    }

    /**
     * A request as nginx passes it: raw URI, the body as sent, cookies as one header.
     *
     * @param  list<string>  $cookies
     * @return TestResponse<Response>
     */
    private function send(string $method, string $uri, array $cookies = [], string $body = ''): TestResponse
    {
        $query = (string) parse_url($uri, PHP_URL_QUERY);
        $server = [
            'REQUEST_METHOD' => $method, 'REQUEST_URI' => $uri, 'QUERY_STRING' => $query, 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost',
            'REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => 'Mozilla/5.0', 'HTTP_COOKIE' => implode('; ', $cookies),
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_SEC_FETCH_SITE' => 'same-origin',
        ];
        parse_str($query, $parameters);
        parse_str($body, $form);

        return TestResponse::fromBaseResponse($this->app->handle(new Request($parameters, $form, [], [], [], $server, $body)));
    }

    /** The cart cookie the shop's own script writes when an article is put in the cart. */
    private static function cart(int $qty): string
    {
        return 'aquatech_winkelwagen='.rtrim(strtr(base64_encode((string) json_encode([[self::CODE, $qty]])), '+/', '-_'), '=');
    }

    /**
     * The page part of the view model the SSR server drew.
     *
     * @param  TestResponse<Response>  $response
     * @return array<string, mixed>
     */
    private static function page(TestResponse $response): array
    {
        $drawn = json_decode(Str::between((string) $response->getContent(), '<body>', '</body>'), true);
        self::assertIsArray($drawn);
        self::assertIsArray($drawn['page'] ?? null);

        /** @var array<string, mixed> */
        return $drawn['page'];
    }

    public function test_a_guest_orders_pays_with_mollie_and_lands_on_the_thank_you_page(): void
    {
        $cart = self::cart(2);

        // Afrekenen as a guest: the page shows the total worked out in PHP (2 x 12.10 + 6.95 DPD).
        $checkout = self::page($this->send('GET', '/afrekenen/?gast=1', [$cart])->assertOk());
        $this->assertSame('checkout', $checkout['kind']);
        $this->assertSame('31.15', $checkout['expectedTotal']);
        $this->assertSame(['online'], data_get($checkout, 'payment.options'));

        // Placing the order: one order with the server's totals, the cart emptied, the guest remembered.
        $form = http_build_query([
            'guest' => 'ja', 'name' => 'Jan Tuin', 'email' => 'jan@example.nl', 'phone' => '', 'street' => 'Hoofdstraat 1', 'postcode' => '8071ab',
            'city' => 'Ergens', 'country' => 'NL', 'deliveryForm' => '1', 'deliverySame' => 'ja', 'shippingMethod' => 'dpd', 'paymentMethod' => 'online',
            'terms' => 'ja', 'termsVersion' => $checkout['termsVersion'], 'expectedTotal' => $checkout['expectedTotal'], 'orderKey' => (string) Str::uuid(),
            'opened' => (string) ((int) floor(microtime(true) * 1000) - 5000),
        ]);
        $placed = $this->send('POST', '/afrekenen/', [$cart], $form)->assertStatus(303);
        $order = WebOrder::query()->sole();
        $placed->assertHeader('Location', "../bestelling/{$order->id}/?bedankt=1&betalen=1");
        $this->assertSame(3115, $order->total_incl_cents);
        $this->assertSame(574, $order->shipping_excl_cents);
        $this->assertSame(WebOrder::ONLINE, $order->payment_method);
        $guest = Str::match('/aquatech_shopgast=([^;]+);/', implode("\n", $placed->headers->all('set-cookie')));
        $this->assertNotSame('', $guest, 'the guest cookie is set');
        $guestCookie = 'aquatech_shopgast='.$guest;

        // The order page thanks the guest and starts the payment by itself.
        $thanks = self::page($this->send('GET', "/bestelling/{$order->id}/?bedankt=1&betalen=1", [$guestCookie])->assertOk());
        $this->assertSame('order', $thanks['kind']);
        $this->assertTrue($thanks['thanks']);

        // To Mollie: the payment is created for the order's total, with the shop's own return page and webhook.
        $this->send('GET', "/bestelling/{$order->id}/betalen/", [$guestCookie])->assertStatus(302)->assertHeader('Location', 'https://www.mollie.com/checkout/flow');
        $this->assertSame(['currency' => 'EUR', 'value' => '31.15'], $this->created['amount'] ?? null);
        $this->assertSame('https://shop.test/bestelling/'.$order->id.'/?betaald=1', $this->created['redirectUrl'] ?? null);
        $this->assertSame('https://shop.test/api/public/webshop/payments/'.$order->id, $this->created['webhookUrl'] ?? null);
        $this->assertSame(WebOrder::PAY_OPEN, $order->refresh()->pay_status);

        // The customer pays; Mollie calls the webhook with only the payment id and the shop asks Mollie for the status.
        $this->mollieStatus = 'paid';
        $this->post('/api/public/webshop/payments/'.$order->id, ['id' => self::PAYMENT_ID])->assertOk();
        $this->assertSame(WebOrder::PAY_PAID, $order->refresh()->pay_status);
        // Paid once: the listeners of this event send the confirmation and make the invoice (tested on their own).
        Event::assertDispatchedTimes(WebOrderPaid::class, 1);

        // Back from Mollie: the order page thanks the customer for the payment.
        $back = self::page($this->send('GET', "/bestelling/{$order->id}/?betaald=1", [$guestCookie])->assertOk());
        $this->assertTrue($back['thanks']);
        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'https://api.mollie.com/')
            && $request->hasHeader('Authorization', 'Bearer test_'.str_repeat('a', 30)));
    }

    /** @return array<string, array{0: int, 1: string, 2: string, 3?: int}> the price of the settings in cents, on the cart page and the total with one article of 12.10, and the rate of a shipping class */
    public static function shippingPrices(): array
    {
        return [
            '10.00 (8.26 + 21% is 9.99)' => [1000, '10', '22.1'],
            '14.95 (12.36 + 21% is 14.96)' => [1495, '14.95', '27.05'],
            'a shipping class of 5.50 excl. VAT' => [666, '6.66', '18.76', 550],
        ];
    }

    #[DataProvider('shippingPrices')]
    public function test_a_shipping_price_incl_vat_is_charged_as_entered_up_to_the_credit_note(int $cents, string $inCart, string $total, ?int $classRate = null): void
    {
        if ($classRate !== null) {
            $class = new ShippingClass;
            $class->forceFill(['name' => 'Doos', 'sort' => 0, 'rate_cents' => $classRate, 'pickup_only' => false, 'island_rule' => 'normaal'])->save();
            Article::query()->where('code', self::CODE)->sole()->forceFill(['shipping_class_id' => $class->id])->save();
        }
        $config = ShippingSettings::defaults();
        $config['carriers']['dpd']['zones'][0]['tiers'] = [['up_to_grams' => 23000, 'price_cents' => $cents]];
        app(ShippingSettings::class)->save($config);
        $cart = self::cart(1);
        $all = 1210 + $cents;

        $this->assertEquals((float) $inCart, data_get(self::page($this->send('GET', '/winkelwagen/', [$cart])->assertOk()), 'shipping.price'));
        $checkout = self::page($this->send('GET', '/afrekenen/?gast=1', [$cart])->assertOk());
        $this->assertSame($total, $checkout['expectedTotal']);
        $placed = $this->send('POST', '/afrekenen/', [$cart], http_build_query([
            'guest' => 'ja', 'name' => 'Jan Tuin', 'email' => 'jan@example.nl', 'phone' => '', 'street' => 'Hoofdstraat 1', 'postcode' => '8071ab',
            'city' => 'Ergens', 'country' => 'NL', 'deliveryForm' => '1', 'deliverySame' => 'ja', 'shippingMethod' => 'dpd', 'paymentMethod' => 'online',
            'terms' => 'ja', 'termsVersion' => $checkout['termsVersion'], 'expectedTotal' => $checkout['expectedTotal'], 'orderKey' => (string) Str::uuid(),
            'opened' => (string) ((int) floor(microtime(true) * 1000) - 5000),
        ]))->assertStatus(303);
        $order = WebOrder::query()->sole();
        $this->assertSame([$cents, $all, $all], [$order->shipping_excl_cents + $order->shipping_vat_cents, $order->excl_cents + $order->vat_cents, $order->total_incl_cents]);

        // The payment at Mollie.
        $guest = 'aquatech_shopgast='.Str::match('/aquatech_shopgast=([^;]+);/', implode("\n", $placed->headers->all('set-cookie')));
        $this->send('GET', "/bestelling/{$order->id}/betalen/", [$guest])->assertStatus(302);
        $this->assertSame(['currency' => 'EUR', 'value' => number_format($all / 100, 2, '.', '')], $this->created['amount'] ?? null);
        $this->mollieStatus = 'paid';
        $this->post('/api/public/webshop/payments/'.$order->id, ['id' => self::PAYMENT_ID])->assertOk();

        // The invoice, and the same amounts in Visma.
        app(WebOrderInvoicer::class)->invoice($order->id);
        $invoice = Invoice::query()->with('lines')->where('web_order_id', $order->id)->sole();
        $this->assertSame([$all, $all, $cents], [$invoice->total_cents, $invoice->excl_cents + $invoice->vat_cents, $invoice->lines->last()?->unit_price_cents]);
        $visma = VismaPayload::invoice($invoice, 'klant', ['producten:21' => 'a', 'overig:21' => 'b'], [], null)['body'] ?? [];
        $this->assertTrue($visma['IncludesVat'] ?? null);
        $this->assertEquals($cents / 100, data_get($visma, 'Rows.2.UnitPrice'));

        // Everything back: exactly what was paid, the shipping included.
        $order->forceFill(['status' => WebOrder::SHIPPED])->save();
        $return = new WebReturn;
        $return->forceFill(['web_order_id' => $order->id, 'number' => 'R2026-0001', 'status' => WebReturn::APPROVED, 'reason' => 'niet_nodig'])->save();
        (new WebReturnLine)->forceFill(['web_return_id' => $return->id, 'web_order_line_id' => WebOrderLine::query()->sole()->id, 'requested_qty' => 1, 'qty' => 1])->save();
        $this->assertSame($all, app(Returns::class)->suggestedRefund($return, $order->refresh()));
        $return->forceFill(['status' => WebReturn::COMPLETED])->save();
        $this->assertSame(-$all, app(WebReturnCreditor::class)->credit($return->id)?->total_cents);
    }
}
