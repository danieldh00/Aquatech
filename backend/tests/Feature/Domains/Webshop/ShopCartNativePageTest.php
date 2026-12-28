<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Settings\Settings;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\StockAvailability;
use App\Domains\Webshop\Storefront\Models\CartPageModel;
use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * The cart page model built in this app instead of by the old storefront (Melding: TAK-0183): the cart cookie priced
 * as the price API does it, the notices of the address and the actions of a business customer; a visit with lines
 * counts in the funnel (not on the test address, not for robots); with ordering off the storefront's 404 page stays.
 */
final class ShopCartNativePageTest extends TestCase
{
    use AnswersWithoutOldShop, RefreshDatabase, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'webshop-offerte' => true]);
        // 10.00 excl. VAT = 12.10 incl.
        $this->shopArticle('SPR-1', 1000);
        Http::fake(['ssr.test:13714/*' => Http::response(['head' => ['<title>Winkelwagen</title>'], 'body' => '<body></body>'])]);
    }

    protected function tearDown(): void
    {
        // The catalogue and groups the shop pages cache in the file store must not leak into the next test.
        Cache::store('file')->flush();
        parent::tearDown();
    }

    /**
     * GET as nginx passes it: raw URI, cookies as one header.
     *
     * @param  list<string>  $cookies
     * @param  array<string, string>  $server
     * @return TestResponse<Response>
     */
    private function visit(string $uri, array $cookies = [], array $server = []): TestResponse
    {
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $request = new Request($query, [], [], [], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'QUERY_STRING' => (string) parse_url($uri, PHP_URL_QUERY), 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'HTTP_USER_AGENT' => 'Mozilla/5.0', 'HTTP_COOKIE' => implode('; ', $cookies), ...$server]);

        return TestResponse::fromBaseResponse($this->app->handle($request));
    }

    /**
     * The cart cookie with these lines.
     *
     * @param  list<array{0: string, 1: int}>  $lines
     */
    private static function cart(array $lines): string
    {
        return 'aquatech_winkelwagen='.rtrim(strtr(base64_encode((string) json_encode($lines)), '+/', '-_'), '=');
    }

    /**
     * The model the SSR server was asked to draw, with the root prefix it got.
     *
     * @return array{model: array<string, mixed>, rootPrefix: mixed}
     */
    private static function drawn(): array
    {
        $drawn = null;
        Http::assertSent(function (ClientRequest $request) use (&$drawn): bool {
            if (! str_starts_with($request->url(), 'http://ssr.test:13714/render') || $request['component'] !== 'Shop/CartPage') {
                return false;
            }
            $drawn = ['model' => data_get($request->data(), 'props.model'), 'rootPrefix' => data_get($request->data(), 'props.rootPrefix')];

            return true;
        });
        self::assertIsArray($drawn);
        self::assertIsArray($drawn['model']);

        /** @var array{model: array<string, mixed>, rootPrefix: mixed} $drawn */
        return $drawn;
    }

    private static function funnelHits(): int
    {
        return (int) DB::table('shop_funnel_days')->where('step', 'cart')->sum('hits');
    }

    public function test_the_cart_page_model_is_built_here_and_the_visit_counts(): void
    {
        $remembered = rtrim(strtr(base64_encode('["categorie","pompen"]'), '+/', '-_'), '=');
        $response = $this->visit('/winkelwagen/?plan=2&niet=ONB-1,X%3Cy', [self::cart([['SPR-1', 3], ['ONB-9', 1]]), 'aquatech_laatste_lijst='.$remembered])->assertOk();

        $response->assertHeader('Cache-Control', 'no-store, private');
        $drawn = self::drawn();
        $this->assertSame('', $drawn['rootPrefix']);
        $page = $drawn['model']['page'];
        $this->assertIsArray($page);
        $this->assertSame(['added' => 2, 'notOrderable' => ['ONB-1', 'Xy'], 'otherUnit' => []], $page['plan']);
        $this->assertSame([['code' => 'SPR-1', 'name' => data_get($page, 'rows.0.name'), 'problem' => false, 'stockNote' => '', 'packProblem' => '', 'unit' => 12.1, 'discount' => null, 'qty' => 3, 'total' => 36.3]], $page['rows']);
        $this->assertSame(['ONB-9'], data_get($page, 'notices.missing'));
        $this->assertSame('categorie/pompen/', $page['continuePath']);
        $this->assertFalse($page['projectList']);
        $this->assertSame('', $page['quote']);
        $this->assertSame('winkelwagen.js', data_get($drawn['model'], 'scripts.extra'));
        $this->assertSame(1, self::funnelHits());
    }

    public function test_an_empty_cart_a_robot_and_the_test_address_are_not_counted(): void
    {
        $this->visit('/winkelwagen/')->assertOk();
        $this->assertTrue(data_get(self::drawn()['model'], 'page.empty'));
        $this->visit('/winkelwagen/', [self::cart([['SPR-1', 1]])], ['HTTP_USER_AGENT' => 'Googlebot/2.1'])->assertOk();
        $this->visit('/test/winkelwagen/', [self::cart([['SPR-1', 1]])])->assertOk();

        $this->assertSame(0, self::funnelHits());
    }

    public function test_a_business_customer_gets_project_lists_and_the_quote_request(): void
    {
        app(Settings::class)->set('shopQuoteRequestMinEuro', 10);
        $user = User::factory()->withRole('klant')->create(['email' => 'inkoop@bedrijf.nl']);
        $this->customer('zakelijk', ['user_id' => $user->id, 'email' => 'inkoop@bedrijf.nl']);
        $session = 'aquatech_shopsessie='.app(ShopSessions::class)->start($user);

        $this->visit('/test/winkelwagen/', [self::cart([['SPR-1', 2]]), $session])->assertOk();

        $drawn = self::drawn();
        $this->assertSame('../', $drawn['rootPrefix']);
        $page = $drawn['model']['page'];
        $this->assertIsArray($page);
        $this->assertTrue($page['projectList']);
        $this->assertSame('link', $page['quote']);
        $this->assertSame(' excl. btw', $page['suffix']);
        $this->assertSame(['business' => true, 'subtotal' => 20, 'byRate' => [['rate' => 21, 'excl' => 20, 'vat' => 4.2, 'incl' => 24.2]], 'total' => 24.2], $page['totals']);
    }

    public function test_with_ordering_off_the_404_page_is_drawn_here(): void
    {
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => false]);
        $this->withoutOldShop();

        self::answeredHere($this->visit('/winkelwagen/'), 404);
    }

    public function test_the_last_list_cookie_counts_lengths_as_javascript(): void
    {
        $encode = static fn (string $kind, string $slug): string => rtrim(strtr(base64_encode((string) json_encode([$kind, $slug])), '+/', '-_'), '=');
        $this->assertSame('groep/'.str_repeat('a', 80).'/', CartPageModel::lastListPath($encode('groep', str_repeat('a', 80))));
        $this->assertSame('', CartPageModel::lastListPath($encode('groep', str_repeat('a', 81))));
        // A standard main category has an underscore in its address (Melding: TAK-0458).
        $this->assertSame('groep/beregening_nieuw/', CartPageModel::lastListPath($encode('groep', 'beregening_nieuw')));
        $request = Request::create('/categorie/x/');
        $this->assertNotNull(NativeShopPages::lastListCookie($request, 'categorie', str_repeat('a', 80)));
        // A slug longer than 80 characters is not remembered (it was before: the length was counted in pairs of bytes).
        $this->assertNull(NativeShopPages::lastListCookie($request, 'categorie', str_repeat('a', 81)));
    }

    public function test_a_promotion_is_called_a_promotion_in_the_cart_of_a_wholesale_customer(): void
    {
        $this->shopArticle('ACT-1', 1000, [], ['promo_kind' => 'pct', 'promo_value' => -2000]);
        $user = User::factory()->withRole('klant')->create();
        $this->customer('zakelijk', ['wholesale' => true, 'user_id' => $user->id]);

        $this->visit('/winkelwagen/', [self::cart([['ACT-1', 1]]), 'aquatech_shopsessie='.app(ShopSessions::class)->start($user)])->assertOk();

        $this->assertSame(['pct' => '20', 'label' => 'actiekorting'], data_get(self::drawn()['model'], 'page.rows.0.discount'));
    }

    public function test_an_empty_cart_still_names_what_could_not_be_added(): void
    {
        $this->visit('/winkelwagen/?zonder=WEG-1')->assertOk();
        $model = self::drawn()['model'];
        $this->assertTrue(data_get($model, 'page.empty'));
        $this->assertSame(['WEG-1'], data_get($model, 'page.notices.leftOut'));
    }
}
