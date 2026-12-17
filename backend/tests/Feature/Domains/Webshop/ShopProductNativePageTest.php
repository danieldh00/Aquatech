<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Settings\Settings;
use App\Domains\Webshop\Storefront\Models\ShopCatalogue;
use App\Domains\Webshop\Storefront\Models\ShopModelSource;
use App\Domains\Webshop\Storefront\Models\ShopProductFeed;
use App\Domains\Webshop\Storefront\Models\ShopPublicContent;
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
 * The product page model built in this app instead of by the old storefront (Melding: TAK-0183): the real and the test
 * address draw the page from the model built here, a visit counts in the funnel (not for robots), and a product or
 * packaging that does not exist still gets the storefront's 404 page.
 */
final class ShopProductNativePageTest extends TestCase
{
    use RefreshDatabase;

    /** The code and packaging of the product the tests visit (set by cacheFeed). */
    private string $code = '';

    private string $packCode = '';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.storefront.url' => 'http://storefront.test:8081', 'inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        app(Settings::class)->set('shopPhpModels', true);
        app(Settings::class)->set('shopVueProduct', true);
    }

    protected function tearDown(): void
    {
        Cache::store('file')->forget(ShopModelSource::cacheKey(app(ShopPublicContent::class)->published()['tree']));
        parent::tearDown();
    }

    /**
     * GET that keeps the trailing slash: the test client trims it from the URI, nginx never does.
     *
     * @param  array<string, string>  $server  Extra server variables.
     * @return TestResponse<Response>
     */
    private function getRaw(string $uri, array $server = []): TestResponse
    {
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $request = new Request($query, [], [], [], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'QUERY_STRING' => (string) parse_url($uri, PHP_URL_QUERY), 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'HTTP_USER_AGENT' => 'Mozilla/5.0', ...$server]);

        return TestResponse::fromBaseResponse($this->app->handle($request));
    }

    /**
     * Puts the catalogue of the first product parity feed in the cache the shop pages read, and gives the slug of the
     * article with a packaging.
     */
    private function cacheFeed(): string
    {
        /** @var array{feeds: list<array<string, mixed>>} $golden */
        $golden = json_decode((string) file_get_contents(__DIR__.'/../../../Fixtures/Pariteit/winkelmodellen-producten.json'), true, 512, JSON_THROW_ON_ERROR);
        $feed = $golden['feeds'][0];
        $tree = app(ShopPublicContent::class)->published()['tree'];
        $articles = [];
        /** @var list<array<string, mixed>> $feedArticles */
        $feedArticles = $feed['articles'];
        foreach ($feedArticles as $article) {
            $articles[is_string($article['code'] ?? null) ? $article['code'] : ''] = $article;
        }
        $catalogue = ShopCatalogue::build($feed, $tree);
        Cache::store('file')->put(ShopModelSource::cacheKey($tree), ['catalogue' => $catalogue, 'articles' => $articles, 'specs' => $feed['specs'] ?? [], 'product' => ShopProductFeed::of($feed)], 60);
        // The first product without subartikelen whose article has a packaging for everyone.
        foreach ($catalogue['products'] as $product) {
            $code = $product['code'] ?? null;
            $slug = $product['slug'] ?? null;
            $packaging = is_string($code) ? data_get($articles, [$code, 'packagings', 0]) : null;
            if (is_string($code) && is_string($slug) && ($product['subItems'] ?? []) === [] && is_array($packaging) && ($packaging['audience'] ?? null) === 'iedereen' && is_string($packaging['code'] ?? null)) {
                $this->code = $code;
                $this->packCode = $packaging['code'];

                return $slug;
            }
        }
        $this->fail('The parity feed has no product with a packaging');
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
            if (! str_starts_with($request->url(), 'http://ssr.test:13714/render') || $request['component'] !== 'Shop/ProductPage') {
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
        return (int) DB::table('shop_funnel_days')->where('step', 'product')->sum('hits');
    }

    public function test_the_product_page_model_is_built_here_and_the_visit_counts(): void
    {
        $slug = $this->cacheFeed();
        Http::fake(['ssr.test:13714/*' => Http::response(['head' => ['<title>Product</title>'], 'body' => '<body></body>'])]);

        $this->getRaw('/product/'.$slug.'/')->assertOk();

        Http::assertNotSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://storefront.test:8081'));
        $drawn = self::drawn();
        $this->assertSame('', $drawn['rootPrefix']);
        $this->assertSame($this->code, data_get($drawn['model'], 'product.code'));
        $this->assertSame('../../', $drawn['model']['root']);
        $this->assertSame(1, self::funnelHits());
    }

    public function test_a_robot_is_not_counted(): void
    {
        $slug = $this->cacheFeed();
        Http::fake(['ssr.test:13714/*' => Http::response(['head' => [], 'body' => '<body></body>'])]);

        $this->getRaw('/product/'.$slug.'/', ['HTTP_USER_AGENT' => 'Googlebot/2.1'])->assertOk();
        $this->getRaw('/product/'.$slug.'/', ['HTTP_USER_AGENT' => ''])->assertOk();

        $this->assertSame(0, self::funnelHits());
    }

    public function test_the_packaging_page_on_the_test_address_is_built_here(): void
    {
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true]);
        $slug = $this->cacheFeed();
        Http::fake(['ssr.test:13714/*' => Http::response(['head' => [], 'body' => '<body></body>'])]);
        $this->getRaw('/test/product/'.$slug.'/'.strtolower($this->packCode).'/')->assertOk();

        $drawn = self::drawn();
        $this->assertSame('../', $drawn['rootPrefix']);
        $this->assertSame('../../../', $drawn['model']['root']);
        $this->assertSame($this->packCode, data_get($drawn['model'], 'pack.packCode'));
    }

    public function test_an_unknown_product_or_packaging_still_comes_from_the_storefront(): void
    {
        $slug = $this->cacheFeed();
        Http::fake([
            'storefront.test:8081/*' => Http::response(['root' => '../../'], 404, ['X-Shop-View-Model' => '1']),
            'ssr.test:13714/*' => Http::response(['head' => [], 'body' => '<body></body>']),
        ]);

        $this->getRaw('/product/bestaat-niet/');
        $this->getRaw('/product/'.$slug.'/geen-verpakking/');

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/product/bestaat-niet/');
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/product/'.$slug.'/geen-verpakking/');
        $this->assertSame(0, self::funnelHits());
    }
}
