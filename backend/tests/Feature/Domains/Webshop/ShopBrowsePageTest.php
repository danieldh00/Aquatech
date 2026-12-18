<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Settings\Settings;
use App\Domains\Webshop\Storefront\Models\ShopCatalogue;
use App\Domains\Webshop\Storefront\Models\ShopModelSource;
use App\Domains\Webshop\Storefront\Models\ShopPublicContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * The main category and category pages in Vue with Inertia SSR (ADR 0154, Melding: TAK-0155): the test addresses
 * /test/groep/ and /test/categorie/ always draw the new page; the real addresses draw the same page (the old storefront
 * and its switches are gone, TAK-0201).
 */
final class ShopBrowsePageTest extends TestCase
{
    use AnswersWithoutOldShop, RefreshDatabase;

    /** GET that keeps the trailing slash: the test client trims it from the URI, nginx never does. */
    /**
     * @param  array<string, string>  $server  Extra server variables (HTTP_COOKIE, HTTP_X_FORWARDED_PROTO).
     * @return TestResponse<Response>
     */
    private function getRaw(string $uri, array $server = []): TestResponse
    {
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $request = new Request($query, [], [], [], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'QUERY_STRING' => (string) parse_url($uri, PHP_URL_QUERY), 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', ...$server]);

        return TestResponse::fromBaseResponse($this->app->handle($request));
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
    }

    protected function tearDown(): void
    {
        Cache::store('file')->forget(ShopModelSource::cacheKey(app(ShopPublicContent::class)->published()['tree']));
        parent::tearDown();
    }

    /**
     * Puts the catalogue of a parity feed (with packagings and specification filters) in the cache the shop pages read,
     * as if the catalogue feed had just been built.
     */
    private function cacheFeed(): void
    {
        /** @var array{feeds: list<array<string, mixed>>} $golden */
        $golden = json_decode((string) file_get_contents(__DIR__.'/../../../Fixtures/Pariteit/winkelmodellen-lijsten.json'), true, 512, JSON_THROW_ON_ERROR);
        $feed = $golden['feeds'][0];
        $tree = app(ShopPublicContent::class)->published()['tree'];
        $articles = [];
        /** @var list<array<string, mixed>> $feedArticles */
        $feedArticles = $feed['articles'];
        foreach ($feedArticles as $article) {
            $articles[is_string($article['code'] ?? null) ? $article['code'] : ''] = $article;
        }
        Cache::store('file')->put(ShopModelSource::cacheKey($tree), ['catalogue' => ShopCatalogue::build($feed, $tree), 'articles' => $articles, 'specs' => $feed['specs']], 60);
    }

    /**
     * Fakes only the SSR server: the page model comes from this app.
     */
    private function fakeSsr(): void
    {
        Http::fake(['ssr.test:13714/*' => Http::response(['head' => ['<title>Categorie</title>'], 'body' => '<body></body>'])]);
    }

    /**
     * The model the SSR server was asked to draw.
     *
     * @return array<string, mixed>
     */
    private static function drawnModel(): array
    {
        $model = null;
        Http::assertSent(function (ClientRequest $request) use (&$model): bool {
            $model = data_get($request->data(), 'props.model');

            return str_starts_with($request->url(), 'http://ssr.test:13714/render');
        });
        self::assertIsArray($model);

        /** @var array<string, mixed> $model */
        return $model;
    }

    public function test_the_category_page_model_is_built_here_without_asking_the_storefront(): void
    {
        $this->cacheFeed();
        $this->fakeSsr();

        $this->getRaw('/categorie/unidelta-t-stuk-binnendraad/?sorteer=prijs-hoog')->assertOk()->assertHeaderMissing('Set-Cookie');

        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['component'] === 'Shop/BrowsePage' && data_get($request->data(), 'props.rootPrefix') === '');
        $model = self::drawnModel();
        $this->assertTrue($model['hasCategory']);
        $this->assertSame('Unidelta t-stuk binnendraad tyleen koppeling', data_get($model, 'subject.name'));
        $this->assertTrue(data_get($model, 'list.sorts.2.current'));
    }

    public function test_the_test_address_builds_the_main_category_model_here_with_one_step_up(): void
    {
        $this->cacheFeed();
        $this->fakeSsr();
        /** @var string $group */
        $group = data_get(app(ShopModelSource::class)->catalogue(), 'groups.0.slug');

        $this->getRaw('/test/groep/'.$group.'/')->assertOk();

        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && data_get($request->data(), 'props.rootPrefix') === '../');
        $this->assertFalse(self::drawnModel()['hasCategory']);
    }

    public function test_with_ordering_on_the_page_remembers_itself_as_the_last_list(): void
    {
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true]);
        $this->cacheFeed();
        $this->fakeSsr();
        $remembered = rtrim(strtr(base64_encode('["categorie","unidelta-t-stuk-binnendraad"]'), '+/', '-_'), '=');

        $this->getRaw('/categorie/unidelta-t-stuk-binnendraad/', ['HTTP_X_FORWARDED_PROTO' => 'https'])
            ->assertOk()->assertHeader('Set-Cookie', 'aquatech_laatste_lijst='.$remembered.'; path=/; secure; httponly; samesite=lax');
        // The browser already has it: no new cookie.
        $this->getRaw('/categorie/unidelta-t-stuk-binnendraad/', ['HTTP_COOKIE' => 'aquatech_laatste_lijst='.$remembered])
            ->assertOk()->assertHeaderMissing('Set-Cookie');
    }

    public function test_an_address_without_trailing_slash_is_redirected_here(): void
    {
        Http::fake();

        self::answeredHere($this->getRaw('/categorie/druppelslangen?pagina=2'), 302)->assertHeader('Location', 'druppelslangen/?pagina=2');
        Http::assertNothingSent();
    }

    public function test_other_methods_and_addresses_get_the_404_page_here(): void
    {
        $this->withoutOldShop();

        self::answeredHere($this->post('/categorie/druppelslangen/'), 404);
        self::answeredHere($this->getRaw('/groep/'), 404);
        self::answeredHere($this->getRaw('/categorie/a%20b/'), 404);
        self::answeredHere($this->getRaw('/categorie/a/b/'), 404);
    }
}
