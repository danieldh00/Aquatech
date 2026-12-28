<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Article;
use App\Domains\Audit\AuditEntry;
use App\Domains\Settings\Settings;
use App\Domains\Settings\Spam\CaptchaSettings;
use App\Domains\Stock\StockOrderStock;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Domains\Webshop\MeasurementSettings;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\NoOrderStock;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\Orders\PaymentGateway;
use App\Domains\Webshop\Orders\ProviderPayment;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use App\Domains\Webshop\ShippingSettings;
use App\Domains\Webshop\StockAvailability;
use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use App\Domains\Webshop\Terms\ShopTermsVersions;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakesPdok;
use Tests\TestCase;

/**
 * The checkout form handled by Laravel instead of the old storefront (Melding: TAK-0181): every step of its handler in
 * hub/backend/src/webshop/storefront.js and api-web-orders.js place, with the same statuses, redirects and messages.
 * The money comes from the PHP port of the shipping rules (ShippingQuoteParityTest proves it against Node); here the
 * flow: the confirmed total, the order key that never gives a second order, the PDOK addresses, guests and accounts.
 */
final class CheckoutFormTest extends TestCase
{
    use FakesPdok, RefreshDatabase, WebshopTestHelpers;

    /** The checkout view model the storefront returns (the money is put over it in PHP). */
    private const string ORDER_ATTEMPT = '0b7c3e52-7c4e-4f43-9a51-2a7d5d0f1c11';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->app->instance(OrderStock::class, new NoOrderStock);
        $this->app->instance(PaymentGateway::class, new class implements PaymentGateway
        {
            public function available(): bool
            {
                return true;
            }

            public function create(WebOrder $order, string $redirectUrl, string $webhookUrl): ProviderPayment
            {
                return new ProviderPayment('tr_1', 'open', $order->total_incl_cents, 'https://www.mollie.com/checkout/1', $order->id);
            }

            public function fetch(string $providerId): ?ProviderPayment
            {
                return null;
            }
        });
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        Mail::fake();
        $this->fakePdok();
        Http::fake([
            // VIES is not reachable in tests: a typed VAT number is kept unchecked.
            'ec.europa.eu/*' => Http::response('', 503),
            'www.google.com/recaptcha/*' => fn (ClientRequest $request) => Http::response(['success' => $request->data()['response'] === 'goed', 'action' => 'checkout', 'score' => 0.9]),
            'ssr.test:13714/*' => fn (ClientRequest $request) => Http::response([
                'head' => ['<title>x</title>'],
                'body' => '<body>'.json_encode(['shop' => data_get($request->data(), 'props.model.layout.shop'), 'events' => data_get($request->data(), 'props.model.head.events'), 'page' => data_get($request->data(), 'props.model.page')]).'</body>',
            ]),
        ]);
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'webshop-gast' => true]);
        app(Settings::class)->set('shopPublicUrl', 'https://shop.test/');
        // 10.00 excl. VAT = 12.10 incl.; no weight, so the shop's default weight (1 kg): DPD 6.95.
        $this->shopArticle('SPR-1', 1000);
    }

    /**
     * A form as nginx passes it: raw URI, the body as sent, cookies as one header.
     *
     * @param  list<string>  $cookies
     * @param  array<string, string>  $server
     * @return TestResponse<Response>
     */
    private function send(string $body, array $cookies = [], array $server = [], string $uri = '/afrekenen/'): TestResponse
    {
        $server = [
            'REQUEST_METHOD' => 'POST', 'REQUEST_URI' => $uri, 'QUERY_STRING' => (string) parse_url($uri, PHP_URL_QUERY),
            'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => '203.0.113.9',
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_SEC_FETCH_SITE' => 'same-origin',
            'HTTP_COOKIE' => implode('; ', [self::cart([['SPR-1', 1]]), ...$cookies]),
            ...$server,
        ];
        parse_str($body, $form);

        return TestResponse::fromBaseResponse($this->app->handle(new Request([], $form, [], [], [], $server, $body)));
    }

    /**
     * A page visit as nginx passes it.
     *
     * @param  list<string>  $cookies
     * @return TestResponse<Response>
     */
    private function visit(string $uri, array $cookies = []): TestResponse
    {
        $server = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'QUERY_STRING' => (string) parse_url($uri, PHP_URL_QUERY), 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => '203.0.113.9', 'HTTP_COOKIE' => implode('; ', [self::cart([['SPR-1', 1]]), ...$cookies])];
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);

        return TestResponse::fromBaseResponse($this->app->handle(new Request($query, [], [], [], [], $server)));
    }

    /**
     * The cart cookie.
     *
     * @param  list<array{0: string, 1: int}>  $lines
     */
    private static function cart(array $lines): string
    {
        return 'aquatech_winkelwagen='.rtrim(strtr(base64_encode((string) json_encode($lines)), '+/', '-_'), '=');
    }

    /**
     * A guest's checkout form, filled in 5 seconds ago, for delivery to Hoofdstraat 1 in Nunspeet.
     *
     * @param  array<string, string>  $fields
     */
    private static function guestForm(array $fields = []): string
    {
        return http_build_query([
            'guest' => 'ja', 'name' => 'Jan Tuin', 'email' => 'jan@example.nl', 'phone' => '', 'street' => 'Hoofdstraat 1', 'postcode' => '8071ab',
            'city' => 'Ergens', 'country' => 'NL', 'deliveryForm' => '1', 'deliverySame' => 'ja', 'shippingMethod' => 'dpd', 'paymentMethod' => 'online',
            'terms' => 'ja', 'termsVersion' => self::termsMark(), 'expectedTotal' => '19.05', 'orderKey' => self::ORDER_ATTEMPT, 'opened' => (string) ((int) floor(microtime(true) * 1000) - 5000), ...$fields,
        ]);
    }

    private static function termsMark(): string
    {
        return ShopTermsVersions::mark(app(NativeShopPages::class)->termsTexts(Request::create('/')));
    }

    /**
     * The page the SSR server drew (shop, events and page of the view model).
     *
     * @param  TestResponse<Response>  $response
     * @return array<string, mixed>
     */
    private static function drawn(TestResponse $response): array
    {
        preg_match('#<body>(.*)</body>#s', (string) $response->getContent(), $match);
        $data = json_decode($match[1] ?? '', true);
        self::assertIsArray($data);

        /** @var array<string, mixed> */
        return $data;
    }

    public function test_a_guest_order_is_placed_once_with_the_shipping_and_address_worked_out_in_php(): void
    {
        $response = $this->send(self::guestForm())->assertStatus(303);
        $order = WebOrder::query()->sole();
        $response->assertHeader('Location', "../bestelling/{$order->id}/?bedankt=1&betalen=1");
        // 12.10 for the article and 6.95 DPD (default weight 1 kg), shipping stored excl. VAT.
        $this->assertSame(1905, $order->total_incl_cents);
        $this->assertSame(574, $order->shipping_excl_cents);
        $this->assertEquals(['name' => 'Jan Tuin', 'company' => null, 'street' => 'Hoofdstraat', 'house_number' => '1', 'postcode' => '8071 AB', 'city' => 'Nunspeet', 'country' => 'NL'], $order->address);
        $this->assertNull($order->customer_id);
        $this->assertSame('jan@example.nl', $order->email);
        $cookies = implode("\n", $response->headers->all('set-cookie'));
        $this->assertMatchesRegularExpression('/aquatech_winkelwagen=deleted;.*Max-Age=0;/', $cookies);
        // One second less when the clock ticks between making and sending the cookie.
        $this->assertMatchesRegularExpression('/aquatech_shopgast='.$order->id.'\.gst_[A-Za-z0-9]{40};.*Max-Age=(15552000|15551999); path=\/; httponly; samesite=lax/i', $cookies);
        $this->assertSame(1, AuditEntry::query()->where('event', 'webshop_bestelling_geplaatst')->count());

        // The same order key again (a second click, a retry after a time-out): the same order, never a second one.
        $this->send(self::guestForm())->assertStatus(303)->assertHeader('Location', "../bestelling/{$order->id}/?bedankt=1&betalen=1");
        $this->assertSame(1, WebOrder::query()->count());
        $this->assertSame(1, AuditEntry::query()->where('event', 'webshop_bestelling_geplaatst')->count());
        // The same key with other details is refused, without an order.
        $this->send(self::guestForm(['note' => 'Graag achterom']))->assertStatus(409)->assertSee('Deze bestelling is al geplaatst met andere gegevens.');
        $this->assertSame(1, WebOrder::query()->count());
    }

    public function test_the_total_on_the_page_must_be_the_total_of_the_input(): void
    {
        // With a measurement ID the page carries analytics events: after an error only the kind of error.
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'webshop-gast' => true, 'webshop-analytics' => true]);
        app(MeasurementSettings::class)->save('G-ABC123DEF4', '');
        // An update of the totals shows the page again with the amount for this input.
        $page = $this->send(self::guestForm(['action' => 'update', 'expectedTotal' => '']))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $drawn = self::drawn($page);
        $this->assertSame('19.05', data_get($drawn, 'page.expectedTotal'));
        $this->assertSame('€ 19,05', data_get($drawn, 'page.summary.total'));
        $this->assertSame('Jan Tuin', data_get($drawn, 'page.values.name') ?? data_get($drawn, 'page.name'));
        $this->assertSame(0, WebOrder::query()->count());

        // Another total, or none: shown again with the new amount, nothing ordered.
        foreach (['18.00', '', 'abc'] as $shown) {
            $again = $this->send(self::guestForm(['expectedTotal' => $shown]))->assertOk();
            $this->assertSame('Het totaal is bijgewerkt voor je invoer. Controleer het bedrag en plaats je bestelling opnieuw.', data_get(self::drawn($again), 'page.error'));
            $this->assertSame('[{"name":"checkout_error","params":{"type":"total_changed"}}]', data_get(self::drawn($again), 'events'));
        }
        $this->assertSame(0, WebOrder::query()->count());
        // Free from 150 euros: 13 pieces are 157.30 with free DPD.
        $this->send(self::guestForm(['expectedTotal' => '157.30']), [self::cart([['SPR-1', 13]])])->assertStatus(303);
        $this->assertSame(15730, WebOrder::query()->sole()->total_incl_cents);
    }

    public function test_refusals_before_any_work(): void
    {
        // A body over the storefront's 4 KB form limit.
        $this->send(self::guestForm(['notes' => str_repeat('x', 5000)]))->assertStatus(413);
        $this->send(self::guestForm(), [], ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertForbidden()->assertSee('Verzoek van een andere site geweigerd.');
        // Without account and without the guest choice: back to the choice (log in, account or guest).
        $this->send(self::guestForm(['guest' => '']))->assertStatus(303)->assertHeader('Location', './');
        // Ordering as a guest switched off: the same.
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'webshop-gast' => false]);
        $this->send(self::guestForm())->assertStatus(303)->assertHeader('Location', './');
        // Ordering off: not found.
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => false]);
        $this->send(self::guestForm())->assertNotFound();
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'webshop-gast' => true]);
        // An empty cart: to the cart.
        $this->send(self::guestForm(), [self::cart([])])->assertStatus(303)->assertHeader('Location', '../winkelwagen/');
        $this->assertSame(0, WebOrder::query()->count());
    }

    public function test_an_article_without_stock_keeping_is_ordered_and_a_shortage_is_named_in_the_cart(): void
    {
        $this->app->bind(OrderStock::class, StockOrderStock::class);
        $this->shopArticle('125-1', 1000, ['stock_managed' => false]);
        $this->send(self::guestForm(), [self::cart([['125-1', 1]])])->assertStatus(303);
        $this->assertSame(1, WebOrder::query()->count());

        // SPR-1 is kept in stock and has none; the page still thought it was there.
        $this->send(self::guestForm(['orderKey' => '0b7c3e52-7c4e-4f43-9a51-2a7d5d0f1c12']))->assertStatus(303)->assertHeader('Location', '../winkelwagen/?tekort=SPR-1');
        $this->assertSame(1, WebOrder::query()->count());
        $this->visit('/winkelwagen/?tekort=SPR-1,ANDERS')->assertOk()->assertSee('"short":["Artikel SPR-1"]', false);

        // A packaging has an @ in its code and an own code can have a slash.
        $this->packaging($this->shopArticle('KBI/20', 1000), 'DOOS', 4);
        $lines = self::cart([['KBI/20@DOOS', 1]]);
        $location = $this->send(self::guestForm(['orderKey' => '0b7c3e52-7c4e-4f43-9a51-2a7d5d0f1c13', 'expectedTotal' => '55.35']), [$lines])->assertStatus(303)->headers->get('Location');
        $this->assertSame('../winkelwagen/?tekort=KBI%2F20%40DOOS', $location);
        $this->visit('/winkelwagen/?tekort=KBI%2F20%40DOOS', [$lines])->assertOk()->assertSee('"short":["Artikel KBI', false);
    }

    public function test_the_limits_per_visitor(): void
    {
        for ($i = 0; $i < 40; $i++) {
            RateLimiter::hit('shop-checkout:bestelpoging:203.0.113.9', 3600);
        }
        $this->send(self::guestForm())->assertStatus(429)->assertSee('Te veel bestelpogingen vanaf dit adres. Probeer het later opnieuw.');
        // Updating the total has its own, generous limit.
        $this->send(self::guestForm(['action' => 'update']))->assertOk();
        // Another address may still order; a guest at most 10 orders an hour per address.
        for ($i = 0; $i < 10; $i++) {
            RateLimiter::hit('shop-checkout:gastbestelling:203.0.113.10', 3600);
        }
        $this->send(self::guestForm(), [], ['REMOTE_ADDR' => '203.0.113.10'])->assertStatus(429)->assertSee('Je hebt het afgelopen uur al veel bestellingen geplaatst.');
        $this->assertSame(0, WebOrder::query()->count());
    }

    public function test_a_guest_may_keep_at_most_three_unpaid_orders_open_per_address(): void
    {
        foreach (['a@example.nl', 'b@example.nl', 'c@example.nl'] as $number => $email) {
            $this->send(self::guestForm(['email' => $email, 'orderKey' => '0b7c3e52-7c4e-4f43-9a51-2a7d5d0f1c1'.$number]))->assertStatus(303);
        }
        $this->send(self::guestForm(['email' => 'd@example.nl', 'orderKey' => '0b7c3e52-7c4e-4f43-9a51-2a7d5d0f1c19']))->assertStatus(429)->assertSee('Je hebt nog bestellingen openstaan die niet betaald zijn.');
        $this->assertSame(3, WebOrder::query()->count());
    }

    public function test_dutch_addresses_come_from_postcode_and_house_number(): void
    {
        // Not in the BAG: the form again with the hint to fill it in by hand.
        $unknown = $this->send(self::guestForm(['street' => 'Hoofdstraat 99']))->assertStatus(400);
        $this->assertSame('Het adres klopt niet met de postcode en het huisnummer. Vul postcode en huisnummer in; straat en woonplaats worden dan automatisch ingevuld. Wordt je adres niet gevonden (bijvoorbeeld nieuwbouw)? Vink dan onder het adres aan dat je het zelf invult.', data_get(self::drawn($unknown), 'page.error'));
        $this->send(self::guestForm(['postcode' => '12']))->assertStatus(400)->assertSee('Vul een geldige postcode in, bijvoorbeeld 8071 AB.');
        // A different delivery address is checked too.
        $this->send(self::guestForm(['deliverySame' => '', 'deliveryStreet' => 'Kerkweg 3', 'deliveryPostcode' => '3811AB', 'deliveryCity' => 'Amersfoort']))->assertStatus(400)->assertSee('Wordt het afleveradres niet gevonden');
        // PDOK down: 503 with the same hint.
        $this->pdokDown = true;
        $this->send(self::guestForm(['street' => 'Amersfoortseweg 5', 'postcode' => '3811AB']))->assertStatus(503)->assertSee('Het adres kon nu niet worden gecontroleerd.');
        // Filled in by hand on purpose: ordering goes on with the typed address.
        $this->send(self::guestForm(['street' => 'Nieuwbouwlaan 7', 'city' => 'Nunspeet', 'addressManual' => 'ja']))->assertStatus(303);
        $this->assertSame('Nieuwbouwlaan', WebOrder::query()->sole()->address['street']);
    }

    public function test_the_form_checks_answer_as_the_storefront_did(): void
    {
        $cases = [
            [['shippingMethod' => 'post'], 'Kies een verzendmethode.'],
            [['name' => 'J'], 'Vul je naam in.'],
            [['email' => 'geen-adres'], 'Vul een geldig e-mailadres in.'],
            [['terms' => ''], 'Vink aan dat je akkoord gaat met de algemene voorwaarden en de informatie over verzending en retourneren om te bestellen.'],
            [['paymentMethod' => 'rekening'], 'Kies hoe je wilt betalen.'],
            [['country' => 'DE', 'postcode' => '12345', 'street' => 'Hauptstrasse 1', 'city' => 'Berlin', 'expectedTotal' => '19.05'], 'Bezorging naar dit land is niet mogelijk.'],
        ];
        foreach ($cases as [$fields, $message]) {
            $this->assertSame($message, data_get(self::drawn($this->send(self::guestForm($fields))->assertStatus(400)), 'page.error'), $message);
        }
        $this->assertSame(0, WebOrder::query()->count());
    }

    public function test_a_signed_in_customer_orders_on_account_with_the_account_email(): void
    {
        // Pickup is off until switched on in Beheer > Webshop > Verzenden.
        $shipping = ShippingSettings::defaults();
        $shipping['pickup']['enabled'] = true;
        app(ShippingSettings::class)->save($shipping);
        $user = User::factory()->withRole('klant')->create(['name' => 'Jan Tuin', 'email' => 'jan@account.nl']);
        $customer = $this->customer('particulier', ['user_id' => $user->id, 'email' => 'jan@account.nl']);
        $session = 'aquatech_shopsessie='.app(ShopSessions::class)->start($user);

        $response = $this->send(self::guestForm(['guest' => '', 'email' => 'iemand@anders.nl', 'paymentMethod' => 'rekening', 'shippingMethod' => 'ophalen', 'expectedTotal' => '12.10', 'vatNumber' => 'nl 123456789 b01', 'businessOrder' => 'ja']), [$session])->assertStatus(303);
        $order = WebOrder::query()->sole();
        $response->assertHeader('Location', "../bestelling/{$order->id}/?bedankt=1");
        $this->assertSame($customer->id, $order->customer_id);
        $this->assertSame('jan@account.nl', $order->email);
        $this->assertSame('rekening', $order->payment_method);
        $this->assertSame('ophalen', $order->shipping_method);
        $this->assertSame(1210, $order->total_incl_cents);
        // A private customer's typed VAT number is kept as evidence; the VAT stays.
        $this->assertSame('NL123456789B01', $order->vat_number);
        $this->assertStringNotContainsString('aquatech_shopgast', implode("\n", $response->headers->all('set-cookie')));
        // At most 10 orders an hour per customer.
        for ($i = 1; $i < 10; $i++) {
            $this->send(self::guestForm(['guest' => '', 'paymentMethod' => 'rekening', 'shippingMethod' => 'ophalen', 'expectedTotal' => '12.10', 'orderKey' => sprintf('0b7c3e52-7c4e-4f43-9a51-2a7d5d0f1d%02d', $i)]), [$session])->assertStatus(303);
        }
        $this->send(self::guestForm(['guest' => '', 'paymentMethod' => 'rekening', 'shippingMethod' => 'ophalen', 'expectedTotal' => '12.10', 'orderKey' => '0b7c3e52-7c4e-4f43-9a51-2a7d5d0f1d99']), [$session])
            ->assertStatus(429)->assertSee('Je hebt het afgelopen uur al veel bestellingen geplaatst.');
        $this->assertSame(10, WebOrder::query()->count());
    }

    public function test_a_vat_number_needs_the_tick_for_a_business_order_and_the_terms_are_kept_with_the_order(): void
    {
        $user = User::factory()->withRole('klant')->create(['name' => 'Jan Tuin', 'email' => 'jan@account.nl']);
        $this->customer('particulier', ['user_id' => $user->id, 'email' => 'jan@account.nl', 'on_account_allowed' => false]);
        $session = 'aquatech_shopsessie='.app(ShopSessions::class)->start($user);
        $form = ['guest' => '', 'vatNumber' => 'NL123456789B01'];

        $this->send(self::guestForm($form), [$session])->assertStatus(400)->assertSee('Vink aan dat je zakelijk bestelt, zonder bedenktijd');
        $this->send(self::guestForm([...$form, 'vatNumber' => 'NL12', 'businessOrder' => 'ja']), [$session])->assertStatus(400)->assertSee('Vul een geldig btw-nummer in');
        // On account is not offered without permission, and refused when it is asked for anyway.
        $refused = $this->send(self::guestForm([...$form, 'businessOrder' => 'ja', 'paymentMethod' => 'rekening']), [$session])->assertStatus(400);
        $this->assertSame(['online'], data_get(self::drawn($refused), 'page.payment.options'));
        $this->assertTrue(data_get(self::drawn($refused), 'page.businessOrder'));
        $this->assertSame(0, WebOrder::query()->count());

        $this->send(self::guestForm([...$form, 'businessOrder' => 'ja']), [$session])->assertStatus(303);
        // A tick without a VAT number changes nothing.
        $this->send(self::guestForm(['guest' => '', 'businessOrder' => 'ja', 'orderKey' => '0b7c3e52-7c4e-4f43-9a51-2a7d5d0f1d01']), [$session])->assertStatus(303);
        [$business, $private] = WebOrder::query()->orderBy('number')->get()->all();
        $this->assertTrue($business->ordered_as_business);
        $this->assertFalse($private->ordered_as_business);

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/webshop/orders/'.$business->id)->assertOk()->assertJsonPath('ordered_as_business', true)->assertJsonPath('terms.version', 1);
        $this->getJson('/api/webshop/orders/'.$private->id)->assertOk()->assertJsonPath('terms.version', 1);
        $texts = $this->getJson('/api/webshop/orders/'.$private->id.'/terms')->assertOk()->assertJsonPath('number', 1)->json('texts');
        $this->assertIsArray($texts);
        $this->assertSame(['Algemene voorwaarden', 'Herroepingsrecht', 'Privacyverklaring'], array_column($texts, 'title'));

        // A changed text is the next version; the earlier orders keep theirs.
        $this->putJson('/api/webshop/content/pages/algemene-voorwaarden', ['title' => 'Algemene voorwaarden', 'body' => '<p>Nieuwe regels</p>'])->assertOk();
        $this->postJson('/api/webshop/content/pages/algemene-voorwaarden/publish')->assertOk();
        $this->send(self::guestForm(['orderKey' => '0b7c3e52-7c4e-4f43-9a51-2a7d5d0f1d02']))->assertStatus(303);
        $last = WebOrder::query()->whereNull('customer_id')->sole();
        $this->getJson('/api/webshop/orders/'.$last->id.'/terms')->assertOk()->assertJsonPath('number', 2)->assertJsonPath('texts.0.text', 'Nieuwe regels');
        $this->getJson('/api/webshop/orders/'.$private->id.'/terms')->assertOk()->assertJsonPath('number', 1);
    }

    public function test_the_page_says_why_on_account_is_not_possible_now(): void
    {
        $user = User::factory()->withRole('klant')->create(['email' => 'jan@account.nl']);
        $customer = $this->customer('particulier', ['user_id' => $user->id, 'email' => 'jan@account.nl', 'on_account_limit_cents' => 1904]);
        $session = 'aquatech_shopsessie='.app(ShopSessions::class)->start($user);
        $payment = data_get(self::drawn($this->visit('/afrekenen/', [$session])->assertOk()), 'page.payment');
        $this->assertIsArray($payment);
        $this->assertSame(['online'], $payment['options']);
        $this->assertIsString($payment['note']);
        $this->assertStringContainsString('maximale openstaande bedrag', $payment['note']);

        $customer->forceFill(['on_account_limit_cents' => 1905])->save();
        $payment = data_get(self::drawn($this->visit('/afrekenen/', [$session])->assertOk()), 'page.payment');
        $this->assertSame(['options' => ['rekening', 'online'], 'selected' => 'rekening'], $payment);
    }

    public function test_the_withdrawal_page_goes_to_the_new_page_once_that_part_is_filled_in(): void
    {
        $this->visit('/pagina/herroepingsrecht/')->assertOk();
        $this->actingAs(User::factory()->admin()->create());
        $body = '<h2>Verzending</h2><p>Met DPD.</p><h2>Retourneren</h2><p>Stuur het terug.</p><h2>Herroepingsrecht</h2><p>Je hebt 14 dagen.</p>';
        $publish = function (string $html): void {
            $this->putJson('/api/webshop/content/pages/verzenden-en-retouren', ['title' => 'Verzenden en retouren', 'body' => $html])->assertOk();
            $this->postJson('/api/webshop/content/pages/verzenden-en-retouren/publish')->assertOk();
        };
        $publish($body);
        $this->visit('/pagina/herroepingsrecht/')->assertOk();
        $publish($body.'<h3>Modelformulier voor herroeping</h3><p>Ik deel u hierbij mede dat ik onze overeenkomst herroep.</p>');
        $this->visit('/pagina/herroepingsrecht/')->assertStatus(302)->assertHeader('Location', '../verzenden-en-retouren/#herroepingsrecht');
        $page = data_get(self::drawn($this->visit('/pagina/verzenden-en-retouren/')->assertOk()), 'page.blocks');
        $this->assertStringContainsString('id=\\"herroepingsrecht\\"', (string) json_encode($page));
    }

    public function test_the_captcha_of_the_new_stack_guards_the_form_and_is_on_the_page(): void
    {
        app(CaptchaSettings::class)->save(['enabled' => true, 'provider' => 'recaptcha', 'site_key' => '6LnieuweSleutelVanDeNieuweStackAAAAAAAAA', 'min_score' => 0.5, 'on_unreachable' => 'allow'], 'geheime-sleutel-van-de-captcha-0123');
        $refused = $this->send(self::guestForm(['captchaToken' => 'fout']))->assertStatus(400);
        $this->assertSame('De beveiligingscontrole is mislukt of verlopen. Probeer het opnieuw.', data_get(self::drawn($refused), 'page.error'));
        $this->assertSame('6LnieuweSleutelVanDeNieuweStackAAAAAAAAA', data_get(self::drawn($refused), 'shop.captcha'));
        $this->assertSame(0, WebOrder::query()->count());
        $this->send(self::guestForm(['captchaToken' => 'goed']))->assertStatus(303);
        $this->assertSame(1, WebOrder::query()->count());
    }

    public function test_the_page_itself_shows_the_money_worked_out_in_php(): void
    {
        $page = $this->visit('/afrekenen/?gast=1')->assertOk();
        $drawn = self::drawn($page);
        $this->assertSame('19.05', data_get($drawn, 'page.expectedTotal'));
        $this->assertSame(['online'], data_get($drawn, 'page.payment.options'));
        $this->assertSame('dpd', data_get($drawn, 'page.shipping.options.0.method'));
        // The test address too, without a funnel step.
        $this->assertSame('19.05', data_get(self::drawn($this->visit('/test/afrekenen/?gast=1')->assertOk()), 'page.expectedTotal'));
    }

    public function test_the_form_starts_with_the_address_on_the_customer_card(): void
    {
        $user = User::factory()->withRole('klant')->create(['name' => 'Jan Tuin', 'email' => 'jan@account.nl']);
        $customer = $this->customer('particulier', ['user_id' => $user->id, 'email' => 'jan@account.nl', 'address' => "Dorpsstraat 12a\n8071 AB Nunspeet"]);
        $session = 'aquatech_shopsessie='.app(ShopSessions::class)->start($user);

        $billing = data_get(self::drawn($this->visit('/afrekenen/', [$session])->assertOk()), 'page.billing');
        $this->assertIsArray($billing);
        $this->assertSame(['8071 AB', 'Dorpsstraat 12a', 'Nunspeet'], [$billing['postcode'], $billing['street'], $billing['city']]);

        // Another country has another form, and half an address is not filled in.
        $shipping = ShippingSettings::defaults();
        $shipping['carriers']['dpd']['zones'][] = ['country' => 'BE', 'name' => 'België'] + $shipping['carriers']['dpd']['zones'][0];
        app(ShippingSettings::class)->save($shipping);
        foreach (['country', 'land'] as $name) {
            $this->assertSame('', data_get(self::drawn($this->visit("/afrekenen/?$name=BE", [$session])->assertOk()), 'page.billing.street'), $name);
        }
        $customer->forceFill(['address' => 'Dorpsstraat 12a'])->save();
        $this->assertSame('', data_get(self::drawn($this->visit('/afrekenen/', [$session])->assertOk()), 'page.billing.street'));
    }

    public function test_texts_that_changed_after_the_page_was_opened_are_shown_again_first(): void
    {
        $page = self::drawn($this->send(self::guestForm(['termsVersion' => 'oud']))->assertStatus(409))['page'];

        $this->assertIsArray($page);
        $this->assertIsString($page['error']);
        $this->assertStringContainsString('voorwaarden zijn intussen aangepast', $page['error']);
        $this->assertFalse($page['terms']);
        $this->assertSame(self::termsMark(), $page['termsVersion']);
        $this->assertSame(0, WebOrder::query()->count());
    }

    public function test_an_account_without_a_customer_card_can_open_and_pay_its_order(): void
    {
        $user = User::factory()->withRole('klant')->create(['name' => 'Jan Tuin', 'email' => 'jan@account.nl']);
        $session = 'aquatech_shopsessie='.app(ShopSessions::class)->start($user);
        $response = $this->send(self::guestForm(['guest' => '']), [$session])->assertStatus(303);
        $order = WebOrder::query()->sole();
        $this->assertNull($order->customer_id);
        preg_match('/aquatech_shopgast=[^;]+/', implode("\n", $response->headers->all('set-cookie')), $cookie);
        $this->assertNotSame([], $cookie);
        $this->visit('/bestelling/'.$order->id.'/', [$session])->assertDontSee($order->number);
        $this->visit('/bestelling/'.$order->id.'/', [$session, $cookie[0] ?? ''])->assertOk()->assertSee($order->number);
    }

    public function test_the_same_form_again_opens_the_order_that_holds_the_last_pieces(): void
    {
        $sold = new class implements StockAvailability
        {
            public int $free = 1;

            public function available(array $articleIds): array
            {
                return array_fill_keys($articleIds, $this->free);
            }
        };
        $this->app->instance(StockAvailability::class, $sold);
        app(CaptchaSettings::class)->save(['enabled' => true, 'provider' => 'recaptcha', 'site_key' => '6LnieuweSleutelVanDeNieuweStackAAAAAAAAA', 'min_score' => 0.5, 'on_unreachable' => 'allow'], 'geheime-sleutel-van-de-captcha-0123');
        $this->send(self::guestForm(['captchaToken' => 'goed']))->assertStatus(303);
        $order = WebOrder::query()->sole();
        $sold->free = 0;

        // The second click: the captcha is used and the last piece is held by the order itself.
        $again = $this->send(self::guestForm(['captchaToken' => 'gebruikt', 'email' => 'Jan@Example.nl']))->assertStatus(303);
        $again->assertHeader('Location', "../bestelling/{$order->id}/?bedankt=1&betalen=1");
        $this->assertStringContainsString('aquatech_shopgast='.$order->id, implode("\n", $again->headers->all('set-cookie')));
        $this->assertSame(1, WebOrder::query()->count());

        // Someone else with that key gets no order, and other details are still refused.
        $this->send(self::guestForm(['captchaToken' => 'gebruikt', 'email' => 'ander@example.nl']))->assertHeader('Location', '../winkelwagen/?tekort=SPR-1');
        $sold->free = 5;
        $this->send(self::guestForm(['captchaToken' => 'gebruikt', 'note' => 'Achterom']))->assertStatus(409);
    }

    public function test_an_order_from_a_cart_with_an_old_number_keeps_the_present_code(): void
    {
        Article::query()->where('code', 'SPR-1')->sole()->aliases()->make(['alias' => 'SPR-OUD', 'kind' => 'oud'])->save();
        $this->send(self::guestForm(), [self::cart([['SPR-OUD', 1]])])->assertStatus(303);
        $this->assertSame('SPR-1', WebOrderLine::query()->sole()->code);
    }
}
