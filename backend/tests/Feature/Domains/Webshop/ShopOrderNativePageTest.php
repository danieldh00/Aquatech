<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Article;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Domains\Webshop\MeasurementSettings;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\NoOrderStock;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\StockAvailability;
use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use App\Domains\Webshop\Terms\ShopTermsVersions;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Domains\Orderpick\OrderpickTestHelpers;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\FakePayments;
use Tests\Support\FakesPdok;
use Tests\TestCase;

/**
 * The checkout and order pages with their view model built in this app instead of by the old storefront (Melding:
 * TAK-0183): the login wall, the guest and account forms, the way back to the cart, the form shown again, and the order
 * page with the personal link of a guest, the neutral page without access and the blocks of a signed-in customer. The
 * old storefront is never asked (its fake fails the test).
 */
final class ShopOrderNativePageTest extends TestCase
{
    use FakesPdok, OrderpickTestHelpers, RefreshDatabase, StockTestHelpers, WebshopTestHelpers;

    private const string CODE = 'SPR-1';

    /** How often the fake payment provider was asked. */
    private FakePayments $payments;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->app->instance(OrderStock::class, new NoOrderStock);
        $this->payments = FakePayments::use();
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        Mail::fake();
        $this->fakePdok();
        Http::fake([
            'ec.europa.eu/*' => Http::response('', 503),
            'ssr.test:13714/*' => fn (ClientRequest $request) => Http::response([
                'head' => ['<title>x</title>'],
                'body' => '<body>'.json_encode(['events' => data_get($request->data(), 'props.model.head.events'), 'page' => data_get($request->data(), 'props.model.page')]).'</body>',
            ]),
        ]);
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'webshop-gast' => true]);
        app(Settings::class)->set('shopPublicUrl', 'https://shop.test/');
        // 10.00 excl. VAT = 12.10 incl.
        $this->shopArticle(self::CODE, 1000);
    }

    protected function tearDown(): void
    {
        Cache::store('file')->flush();
        parent::tearDown();
    }

    /**
     * A request as nginx passes it: raw URI, cookies as one header.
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

    /** The cart cookie with this article. */
    private static function cart(int $qty = 1): string
    {
        return 'aquatech_winkelwagen='.rtrim(strtr(base64_encode((string) json_encode([[self::CODE, $qty]])), '+/', '-_'), '=');
    }

    /**
     * The drawn model parts.
     *
     * @param  TestResponse<Response>  $response
     * @return array{events: mixed, page: array<string, mixed>}
     */
    private static function drawn(TestResponse $response): array
    {
        $drawn = json_decode(Str::between((string) $response->getContent(), '<body>', '</body>'), true);
        self::assertIsArray($drawn);
        self::assertIsArray($drawn['page']);

        /** @var array{events: mixed, page: array<string, mixed>} $drawn */
        return $drawn;
    }

    private static function funnel(string $step): int
    {
        return (int) DB::table('shop_funnel_days')->where('step', $step)->sum('hits');
    }

    /**
     * A guest order paid online (or failed), and its token.
     *
     * @return array{0: string, 1: string}
     */
    private function guestOrder(bool $paid = false): array
    {
        $this->stock();
        $id = $this->placeOrder([['code' => self::CODE, 'qty' => 1]], ['customer_id' => null, 'payment_method' => 'online']);
        $token = 'gst_'.Str::random(40);
        DB::table('web_orders')->where('id', $id)->update(['customer_id' => null, 'guest_token_hash' => WebOrder::hashToken($token), 'name' => 'Jan Tuin', 'email' => 'jan@example.nl',
            'pay_status' => $paid ? WebOrder::PAY_PAID : WebOrder::PAY_FAILED, ...($paid ? ['paid_at' => now()] : [])]);

        return [$id, $token];
    }

    /** Puts stock of the article in the warehouse (as a staff member, who then leaves again). */
    private function stock(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $this->receive(Article::query()->where('code', self::CODE)->firstOrFail(), '10');
        auth()->forgetGuards();
    }

    public function test_a_visitor_without_account_meets_the_login_wall_and_it_counts(): void
    {
        $response = $this->send('GET', '/afrekenen/', [self::cart()])->assertOk();

        $response->assertHeader('Cache-Control', 'no-store, private');
        $page = self::drawn($response)['page'];
        $this->assertSame(['kind' => 'checkout-login', 'guestAllowed' => true], $page);
        $this->assertSame(1, self::funnel('checkout_login'));
        $this->assertSame(0, self::funnel('checkout'));
    }

    public function test_a_guest_gets_the_form_with_online_payment_only(): void
    {
        $drawn = self::drawn($this->send('GET', '/afrekenen/?gast=1', [self::cart(2)])->assertOk());

        $page = $drawn['page'];
        $this->assertSame('checkout', $page['kind']);
        $this->assertTrue($page['guest']);
        $this->assertSame(['options' => ['online'], 'selected' => 'online'], $page['payment']);
        $this->assertSame('Bestellen en betalen', $page['submit']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', Arr::string($page, 'orderKey'));
        $this->assertStringStartsWith('2 × ', Arr::string($page, 'summary.items.0.text'));
        $this->assertNull($page['dropship']);
        $this->assertSame(1, self::funnel('checkout'));
    }

    public function test_a_signed_in_customer_gets_the_form_with_the_account_details(): void
    {
        $user = User::factory()->withRole('klant')->create(['name' => 'Jan Tuin', 'email' => 'jan@example.nl']);
        $this->customer('particulier', ['user_id' => $user->id, 'email' => 'jan@example.nl', 'company_name' => 'Tuin BV']);
        $session = app(ShopSessions::class)->start($user);

        $page = self::drawn($this->send('GET', '/afrekenen/', [self::cart(), 'aquatech_shopsessie='.$session])->assertOk())['page'];

        $this->assertSame('checkout', $page['kind']);
        $this->assertFalse($page['guest']);
        $this->assertSame(['Jan Tuin', 'jan@example.nl', 'jan@example.nl', 'Tuin BV', '', 'private'], [$page['name'], $page['email'], $page['accountEmail'], $page['company'], $page['vatNumber'], $page['vat']]);
    }

    public function test_an_empty_cart_goes_back_and_ordering_off_is_the_404_page(): void
    {
        $this->send('GET', '/afrekenen/?gast=1')->assertStatus(302)->assertHeader('Location', '../winkelwagen/');
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => false]);
        $this->assertSame('not-found', self::drawn($this->send('GET', '/afrekenen/', [self::cart()])->assertNotFound())['page']['kind']);
        $this->assertSame(0, self::funnel('checkout') + self::funnel('checkout_login'));
    }

    public function test_the_test_address_draws_the_same_page_without_counting(): void
    {
        $this->send('GET', '/test/afrekenen/?gast=1', [self::cart()])->assertOk();

        $this->assertSame(0, self::funnel('checkout'));
    }

    public function test_an_update_of_the_totals_shows_the_form_again_with_the_values(): void
    {
        $mark = ShopTermsVersions::mark(app(NativeShopPages::class)->termsTexts(Request::create('/')));
        $page = self::drawn($this->send('POST', '/afrekenen/', [self::cart()], 'guest=ja&action=update&name=Piet&country=NL&terms=ja&termsVersion='.$mark.'&orderKey=5f2b8c1e-1234-4abc-9def-0123456789ab')->assertOk())['page'];

        $this->assertSame('checkout', $page['kind']);
        $this->assertSame('Piet', $page['name']);
        $this->assertTrue($page['terms']);
        $this->assertSame('5f2b8c1e-1234-4abc-9def-0123456789ab', $page['orderKey']);
    }

    public function test_the_personal_link_becomes_a_cookie_and_a_wrong_one_is_refused(): void
    {
        [$id, $token] = $this->guestOrder(true);

        $response = $this->send('GET', "/bestelling/{$id}/?k={$token}")->assertStatus(302)->assertHeader('Location', './');
        $response->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString("aquatech_shopgast={$id}.{$token}", (string) $response->headers->get('Set-Cookie'));

        $wrong = $this->send('GET', "/bestelling/{$id}/?k=gst_".str_repeat('x', 40))->assertNotFound();
        $wrong->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertSame('guest-link-invalid', self::drawn($wrong)['page']['kind']);

        // After two years the right link stops too.
        DB::table('web_orders')->where('id', $id)->update(['created_at' => now()->subYears(2)->subDay()]);
        $this->assertSame('guest-link-invalid', self::drawn($this->send('GET', "/bestelling/{$id}/?k={$token}")->assertNotFound())['page']['kind']);
    }

    /** Melding: TAK-0596. Google Ads and Tag Manager get the purchase too when Google Analytics is off. */
    public function test_the_purchase_is_in_the_page_for_advertising_alone(): void
    {
        [$id, $token] = $this->guestOrder(true);
        $open = fn (): mixed => data_get(self::drawn($this->send('GET', "/bestelling/{$id}/?bedankt=1", ["aquatech_shopgast={$id}.{$token}"])->assertOk()), 'events');
        $this->assertStringNotContainsString('purchase', (string) json_encode($open()));

        app(MeasurementSettings::class)->save(['ads_id' => 'AW-123456789', 'ads_label' => 'AbC-dEf', 'tag_manager_id' => 'GTM-ABC1234']);
        foreach (['webshop-ads', 'webshop-tagmanager'] as $module) {
            app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'webshop-gast' => true, $module => true]);
            $events = $open();
            $this->assertIsString($events, $module);
            $this->assertSame(1, substr_count($events, '"name":"purchase"'), $module);
            $this->assertStringNotContainsString('jan@example.nl', $events);
        }
    }

    public function test_a_guest_sees_the_order_and_a_stranger_the_neutral_page(): void
    {
        [$id, $token] = $this->guestOrder(true);

        $page = self::drawn($this->send('GET', "/bestelling/{$id}/?bedankt=1", ["aquatech_shopgast={$id}.{$token}"])->assertOk())['page'];
        $this->assertSame('order', $page['kind']);
        $this->assertTrue($page['guest']);
        $this->assertTrue($page['thanks']);
        $this->assertSame(['email' => 'jan@example.nl', 'error' => ''], $page['accountOffer']);
        $this->assertNull($page['edit']);
        $this->assertSame('paid', data_get($page, 'payment.state'));

        $this->assertSame('guest-no-access', self::drawn($this->send('GET', "/bestelling/{$id}/")->assertOk())['page']['kind']);
    }

    public function test_a_customer_sees_the_edit_block_of_an_open_order(): void
    {
        $this->stock();
        $user = User::factory()->withRole('klant')->create(['name' => 'Jan Tuin', 'email' => 'jan@example.nl']);
        $customer = $this->customer('particulier', ['user_id' => $user->id, 'email' => 'jan@example.nl']);
        $id = $this->placeOrder([['code' => self::CODE, 'qty' => 2]], ['customer_id' => $customer->id]);
        $session = app(ShopSessions::class)->start($user);

        $response = $this->send('GET', "/bestelling/{$id}/?wijziging=ok", ['aquatech_shopsessie='.$session])->assertOk();

        $response->assertHeader('Cache-Control', 'no-store, private');
        $page = self::drawn($response)['page'];
        $this->assertSame('order', $page['kind']);
        $this->assertFalse($page['guest']);
        $this->assertSame(true, data_get($page, 'edit.allowed'));
        $this->assertSame('Je bestelling is gewijzigd. We hebben je een nieuwe bevestiging gestuurd.', data_get($page, 'edit.message.text'));
        $this->assertSame(2, data_get($page, 'edit.lines.0.qty'));
        $this->assertNull($page['accountOffer']);
    }

    public function test_reloading_an_open_online_order_asks_the_provider_at_most_once_in_a_few_seconds(): void
    {
        [$id, $token] = $this->guestOrder();
        $order = WebOrder::query()->findOrFail($id);
        DB::table('web_orders')->where('id', $id)->update(['pay_status' => WebOrder::PAY_OPEN]);
        DB::table('web_order_payments')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $order->tenant_id, 'web_order_id' => $id, 'provider_id' => 'tr_open1', 'status' => 'open', 'amount_cents' => $order->total_incl_cents, 'created_at' => now(), 'updated_at' => now()]);
        $cookie = ["aquatech_shopgast={$id}.{$token}"];

        $this->send('GET', "/bestelling/{$id}/", $cookie)->assertOk();
        $this->send('GET', "/bestelling/{$id}/", $cookie)->assertOk();
        $this->assertSame(1, $this->payments->asked);

        $this->travel(6)->seconds();
        $this->send('GET', "/bestelling/{$id}/", $cookie)->assertOk();
        $this->assertSame(2, $this->payments->asked);
    }
}
