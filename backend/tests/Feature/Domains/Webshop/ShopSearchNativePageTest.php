<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Settings\Settings;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\StockAvailability;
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
 * The search page model built in this app instead of by the old storefront (Melding: TAK-0183): the matches of the
 * catalogue, a search without result recorded for Beheer (never from the test address or with the stock filter) and
 * the storefront's limit of 40 searches a minute per visitor.
 */
final class ShopSearchNativePageTest extends TestCase
{
    use RefreshDatabase, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::store('file')->flush();
        config(['services.storefront.url' => 'http://storefront.test:8081', 'inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        app(Settings::class)->set('shopPhpModels', true);
        app(Settings::class)->set('shopVueSearch', true);
        $this->shopArticle('SP-100', 450, ['name' => 'Sproeier Rainbird 5004']);
        $this->shopArticle('DR-16', 1000, ['name' => 'Druppelslang 16 mm']);
        Http::fake(['ssr.test:13714/*' => Http::response(['head' => ['<title>Zoeken</title>'], 'body' => '<body></body>'])]);
    }

    protected function tearDown(): void
    {
        // The catalogue and groups the shop pages cache in the file store must not leak into the next test.
        Cache::store('file')->flush();
        parent::tearDown();
    }

    /**
     * GET as nginx passes it, with the raw query of the address.
     *
     * @return TestResponse<Response>
     */
    private function visit(string $uri, string $ip = '10.0.0.1'): TestResponse
    {
        $query = (string) parse_url($uri, PHP_URL_QUERY);
        parse_str($query, $fields);

        return TestResponse::fromBaseResponse($this->app->handle(new Request($fields, [], [], [], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'QUERY_STRING' => $query, 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'HTTP_USER_AGENT' => 'Mozilla/5.0', 'REMOTE_ADDR' => $ip])));
    }

    /**
     * The model the SSR server was last asked to draw for the search page, and its root prefix.
     *
     * @return array{model: array<string, mixed>, rootPrefix: mixed}
     */
    private static function drawn(): array
    {
        $drawn = null;
        Http::assertSent(function (ClientRequest $request) use (&$drawn): bool {
            if (str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['component'] === 'Shop/SearchPage') {
                $drawn = ['model' => data_get($request->data(), 'props.model'), 'rootPrefix' => data_get($request->data(), 'props.rootPrefix')];
            }

            return $drawn !== null;
        });
        self::assertIsArray($drawn);
        self::assertIsArray($drawn['model']);
        Http::assertNotSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://storefront.test:8081'));

        /** @var array{model: array<string, mixed>, rootPrefix: mixed} $drawn */
        return $drawn;
    }

    public function test_the_search_finds_the_catalogue_products(): void
    {
        $this->visit('/zoeken/?q=sproeier')->assertOk();

        $drawn = self::drawn();
        $this->assertSame('', $drawn['rootPrefix']);
        $this->assertSame('sproeier', $drawn['model']['query']);
        $this->assertSame(['SP-100'], array_column(is_array($drawn['model']['cards']) ? $drawn['model']['cards'] : [], 'code'));
        $this->assertSame(['countText' => '1 product', 'truncated' => 0], $drawn['model']['summary']);
        $this->assertSame(0, DB::table('shop_search_misses')->count());
    }

    public function test_a_search_without_result_is_recorded_only_on_the_real_address(): void
    {
        $this->visit('/test/zoeken/?q=xyzzy')->assertOk();
        $this->assertSame('../', self::drawn()['rootPrefix']);
        $this->visit('/zoeken/?q=xyzzy&voorraad=1')->assertOk();
        $this->assertSame(0, DB::table('shop_search_misses')->count());

        $this->visit('/zoeken/?q=xyzzy')->assertOk();
        $this->assertNotNull(self::drawn()['model']['noResults']);
        $this->assertSame(['xyzzy'], DB::table('shop_search_misses')->pluck('term')->all());
    }

    public function test_searches_are_limited_per_visitor(): void
    {
        for ($i = 0; $i < 40; $i++) {
            $this->visit('/zoeken/?q=sproeier')->assertOk();
        }
        $this->visit('/zoeken/?q=sproeier')->assertStatus(429)->assertJsonPath('error', 'rate_limited');
        $this->visit('/zoeken/?q=sproeier', '10.0.9.9')->assertOk();
    }
}
