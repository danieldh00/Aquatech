<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Dashboard\KpiSettings;
use App\Domains\Invoices\Invoice;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Domains\Webshop\MeasurementSettings;
use App\Domains\Webshop\Orders\OrderConfirmationMail;
use App\Domains\Webshop\Orders\OrderPaymentReminderMail;
use App\Domains\Webshop\Orders\OrderPaymentReminders;
use App\Domains\Webshop\Orders\OrderPlacer;
use App\Domains\Webshop\Orders\OrderReservations;
use App\Domains\Webshop\Orders\UnpaidOrders;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use App\Domains\Webshop\Terms\ShopTermsVersions;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\FakePayments;
use Tests\Support\FakesPdok;
use Tests\TestCase;

/**
 * Every customer of the shop, a guest too, can pay up front by bank transfer (Melding: TAK-0660): also without a payment
 * provider, with the bank details on the page and in the mail, and then as a prepaid sales order: it keeps its stock, is
 * not picked before "Betaling ontvangen" and gets its invoice there.
 */
final class BankTransferCheckoutTest extends TestCase
{
    use FakesPdok, RefreshDatabase, StockTestHelpers, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.microsoft_graph.tenant_id' => 'tenant', 'services.microsoft_graph.client_id' => 'client', 'services.microsoft_graph.client_secret' => 'secret', 'mail.from.address' => 'shop@example.nl']);
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        Mail::fake();
        $this->fakePdok();
        Http::fake(['ssr.test:13714/*' => static fn (ClientRequest $request) => Http::response(['head' => [], 'body' => '<body>'.json_encode(['events' => data_get($request->data(), 'props.model.head.events'), 'page' => data_get($request->data(), 'props.model.page')]).'</body>'])]);
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'webshop-gast' => true, 'webshop-analytics' => true]);
        app(Settings::class)->set('shopPublicUrl', 'https://shop.test/');
        app(Settings::class)->set('quoteProfile', ['companyName' => 'Algemeen BV', 'iban' => 'NL91ABNA0417164300']);
        app(MeasurementSettings::class)->save(['analytics_id' => 'G-ABC123DEF4']);
        $article = $this->shopArticle('SPR-1', 1000);
        $this->actingAs(User::factory()->staff()->create());
        $this->receive($article, '10');
        $this->app['auth']->forgetGuards();
    }

    /**
     * @param  list<string>  $cookies
     * @param  array<string, string>|null  $form  null: a visit of the page
     * @return TestResponse<Response>
     */
    private function shop(string $uri, array $cookies = [], ?array $form = null): TestResponse
    {
        $cart = 'aquatech_winkelwagen='.rtrim(strtr(base64_encode((string) json_encode([['SPR-1', 1]])), '+/', '-_'), '=');
        $server = ['REQUEST_METHOD' => $form === null ? 'GET' : 'POST', 'REQUEST_URI' => $uri, 'QUERY_STRING' => (string) parse_url($uri, PHP_URL_QUERY), 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => '203.0.113.9',
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_COOKIE' => implode('; ', [$cart, ...$cookies])];
        parse_str($server['QUERY_STRING'], $query);

        return TestResponse::fromBaseResponse($this->app->handle(new Request($query, $form ?? [], [], [], [], $server, $form === null ? null : http_build_query($form))));
    }

    /**
     * @param  array<string, string>  $fields
     * @param  list<string>  $cookies
     * @return TestResponse<Response>
     */
    private function order(array $fields = [], array $cookies = []): TestResponse
    {
        return $this->shop('/afrekenen/', $cookies, [
            'guest' => 'ja', 'name' => 'Jan Tuin', 'email' => 'jan@example.nl', 'phone' => '', 'street' => 'Hoofdstraat 1', 'postcode' => '8071ab', 'city' => 'Nunspeet', 'country' => 'NL',
            'deliveryForm' => '1', 'deliverySame' => 'ja', 'shippingMethod' => 'dpd', 'paymentMethod' => 'overboeking', 'terms' => 'ja',
            'termsVersion' => ShopTermsVersions::mark(app(NativeShopPages::class)->termsTexts(Request::create('/'))), 'expectedTotal' => '19.05',
            'orderKey' => Str::uuid()->toString(), 'opened' => (string) ((int) floor(microtime(true) * 1000) - 5000), ...$fields,
        ]);
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private static function page(TestResponse $response, string $key): mixed
    {
        preg_match('#<body>(.*)</body>#s', (string) $response->getContent(), $match);

        return data_get(json_decode($match[1] ?? '', true), $key);
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private static function text(TestResponse $response, string $key): string
    {
        $value = self::page($response, $key);

        return is_string($value) ? $value : '';
    }

    public function test_a_guest_orders_by_bank_transfer_without_online_payment(): void
    {
        $this->assertSame(['overboeking'], self::page($this->shop('/afrekenen/?gast=1')->assertOk(), 'page.payment.options'));

        $response = $this->order()->assertStatus(303);
        $order = WebOrder::query()->sole();
        // To the thank-you page, not to a payment page.
        $response->assertHeader('Location', "../bestelling/{$order->id}/?bedankt=1");
        $this->assertTrue($order->isPrepaidSale());
        $this->assertSame(WebOrder::PAY_OPEN, $order->pay_status);
        $this->assertEqualsWithDelta(14, now()->diffInDays($order->stock_hold_until), 0.1);

        preg_match('/aquatech_shopgast=[^;]+/', implode("\n", $response->headers->all('set-cookie')), $cookie);
        $page = $this->shop("/bestelling/{$order->id}/?bedankt=1", [$cookie[0] ?? ''])->assertOk();
        $details = "Maak €\u{00A0}19,05 over naar NL91ABNA0417164300 ten name van Algemeen BV, onder vermelding van {$order->number}.";
        $this->assertSame($details, self::page($page, 'page.payment.prepay.transfer'));
        $this->assertFalse(self::page($page, 'page.payment.prepay.online'));
        $this->assertGreaterThan(20, self::page($page, 'page.payment.prepay.qr.size'));
        $this->assertStringContainsString('zodra je betaling binnen is', self::text($page, 'page.thanksText'));
        $this->assertStringContainsString('"payment_type":"overboeking"', self::text($page, 'events'));
        Mail::assertQueued(OrderConfirmationMail::class, static fn (OrderConfirmationMail $mail): bool => in_array($details, $mail->paragraphs, true));
    }

    public function test_the_order_waits_for_the_payment_and_is_then_invoiced_and_picked(): void
    {
        $this->order()->assertStatus(303);
        $order = WebOrder::query()->sole();
        $this->actingAs(User::factory()->admin()->create());
        $pick = ['lines' => [['line_id' => WebOrderLine::query()->where('web_order_id', $order->id)->sole()->id, 'qty' => 1]], 'shipment_count' => 0];
        $this->postJson('/api/orderpick/orders/'.$order->id.'/pick', $pick)->assertClientError();
        $this->getJson('/api/webshop/orders?payment=waiting')->assertOk()->assertJsonPath('data.0.bank_transfer', true);

        // Longer than an online order may wait: it stays, with its stock, and gets one reminder after a week.
        $this->travel(5)->days();
        app(UnpaidOrders::class)->expire();
        app(OrderReservations::class)->release();
        app(OrderPaymentReminders::class)->send();
        Mail::assertNotQueued(OrderPaymentReminderMail::class);
        $this->assertSame(WebOrder::NEW, $order->refresh()->status);
        $this->assertNull($order->reservation_released_at);
        $this->travel(3)->days();
        app(OrderPaymentReminders::class)->send();
        app(OrderPaymentReminders::class)->send();
        Mail::assertQueued(OrderPaymentReminderMail::class, 1);
        // After the term the stock is free again; the order still stands.
        $this->travel(7)->days();
        app(UnpaidOrders::class)->expire();
        app(OrderReservations::class)->release();
        $this->assertSame(WebOrder::NEW, $order->refresh()->status);
        $this->assertNotNull($order->reservation_released_at);

        // Without the money it is no turnover and nothing to ship; after the payment it is.
        $figures = function (): array {
            $tiles = collect((array) $this->getJson('/api/kpis')->assertOk()->json('kpis'));

            return [data_get($tiles->firstWhere('key', 'webshop_nieuw'), 'value'), data_get($tiles->firstWhere('key', 'webshop_omzet'), 'value')];
        };
        app(Settings::class)->set(KpiSettings::KEY, ['items' => [['key' => 'webshop_nieuw', 'enabled' => true], ['key' => 'webshop_omzet', 'enabled' => true]], 'period' => 'jaar']);
        $this->assertSame([0, 0], $figures());
        $this->assertSame(0, Invoice::query()->count());
        $this->postJson('/api/webshop/orders/'.$order->id.'/payment-received', ['due_cents' => 1905])->assertOk()->assertJsonPath('order.pay_status', 'betaald');
        $this->assertSame([1, 1905], $figures());
        $this->assertSame(Invoice::PAID, Invoice::query()->where('web_order_id', $order->id)->sole()->status);
        $this->postJson('/api/orderpick/orders/'.$order->id.'/pick', $pick)->assertCreated();
    }

    public function test_an_online_order_still_lapses(): void
    {
        FakePayments::use();
        $this->assertSame(['online', 'overboeking'], self::page($this->shop('/afrekenen/?gast=1')->assertOk(), 'page.payment.options'));
        $this->order(['paymentMethod' => 'online'])->assertStatus(303);
        $order = WebOrder::query()->sole();
        $this->assertFalse($order->isPrepaidSale());
        $this->travel(2)->days();
        app(UnpaidOrders::class)->expire();
        $this->assertSame(WebOrder::CANCELLED, $order->refresh()->status);
    }

    public function test_without_bank_details_the_choice_is_not_there_and_the_office_is_told(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->getJson('/api/webshop/payment')->assertOk()->assertJsonPath('transfer_ready', true);
        app(Settings::class)->set('quoteProfile', ['companyName' => 'Algemeen BV', 'iban' => '']);
        $this->getJson('/api/webshop/payment')->assertOk()->assertJsonPath('transfer_ready', false);
        $this->app['auth']->forgetGuards();
        // No way to pay at all: a guest cannot check out, a form sent anyway makes no order.
        $this->order();
        $this->assertSame(0, WebOrder::query()->count());
        FakePayments::use();
        $this->assertSame(['online'], self::page($this->shop('/afrekenen/?gast=1')->assertOk(), 'page.payment.options'));
        $this->order()->assertStatus(400)->assertSee('Kies hoe je wilt betalen.');
        $this->assertSame(0, WebOrder::query()->count());
    }

    public function test_orders_by_bank_transfer_cannot_hold_the_stock_without_end(): void
    {
        // A guest: two open orders per e-mail address, three per visitor, also days later.
        foreach (['a@example.nl', 'a@example.nl', 'b@example.nl'] as $email) {
            $this->order(['email' => $email])->assertStatus(303);
        }
        $this->travel(3)->days();
        $this->order(['email' => 'c@example.nl'])->assertStatus(429);
        $this->assertSame(3, WebOrder::query()->count());

        // A failed online payment does not take the order out of the count: it still holds its stock.
        WebOrder::query()->update(['pay_status' => WebOrder::PAY_FAILED]);
        $this->order(['email' => 'c@example.nl'])->assertStatus(429);
        $this->assertSame(2, WebOrder::holdingUnpaid(WebOrder::query()->where('email', 'a@example.nl'))->count());

        // A customer with an account: a ceiling too.
        $user = User::factory()->withRole('klant')->create();
        $customer = $this->customer('particulier', ['user_id' => $user->id, 'on_account_allowed' => false]);
        $session = 'aquatech_shopsessie='.app(ShopSessions::class)->start($user);
        $open = WebOrder::query()->orderBy('number')->firstOrFail();
        for ($number = 1; $number <= OrderPlacer::TRANSFERS_OPEN; $number++) {
            $copy = $open->replicate(['guest_token_hash', 'guest_token_sealed', 'idempotency_key_hash', 'idempotency_request_hash']);
            $copy->forceFill(['customer_id' => $customer->id, 'number' => 'WEB-T-'.$number, 'created_at' => now()->subDay()])->save();
        }
        $this->order(['guest' => ''], [$session])->assertStatus(409)->assertSee('Je hebt nog bestellingen openstaan die niet betaald zijn.');

        // Once their stock is free again they no longer count.
        $this->travel(15)->days();
        app(OrderReservations::class)->release();
        $this->assertSame(0, WebOrder::holdingUnpaid(WebOrder::query()->whereNull('customer_id'))->count());
        $this->order(['email' => 'a@example.nl'])->assertStatus(303);
    }

    public function test_an_anonymous_order_never_holds_stock_for_good_and_mails_no_free_text(): void
    {
        // 0 days = an order on account keeps its stock until it is shipped. That is not for an order anybody can place.
        app(Settings::class)->set('shopPaymentOptions', ['account_hold_days' => 0]);
        $this->assertNull(app(OrderReservations::class)->accountHoldUntil());
        $this->order(['note' => 'Lees dit eens'])->assertStatus(303);
        $order = WebOrder::query()->sole();
        $this->assertSame('Lees dit eens', $order->note);
        $this->assertTrue($order->stock_hold_until?->isSameDay(now()->addDays(14)));
        Mail::assertQueued(OrderConfirmationMail::class, static fn (OrderConfirmationMail $mail): bool => str_contains(implode("\n", $mail->paragraphs), $order->number)
            && ! str_contains(implode("\n", $mail->paragraphs), 'Lees dit eens'));
    }
}
