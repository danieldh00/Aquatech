<?php

namespace Tests\Feature\Domains\Webshop;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * The CMS pages in Vue with Inertia SSR (ADR 0154, Melding: TAK-0161): Over ons, fixed pages, knowledge base and
 * advice. The test addresses under /test/ always draw the new page; the real addresses draw the same page (the old
 * storefront and its switches are gone, TAK-0201).
 */
final class ShopCmsPageTest extends TestCase
{
    use AnswersWithoutOldShop, RefreshDatabase, WebshopOn;

    /** GET that keeps the trailing slash: the test client trims it from the URI, nginx never does. */
    /** @return TestResponse<Response> */
    private function getRaw(string $uri): TestResponse
    {
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $request = new Request($query, [], [], [], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'QUERY_STRING' => (string) parse_url($uri, PHP_URL_QUERY), 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost']);

        return TestResponse::fromBaseResponse($this->app->handle($request));
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
    }

    /**
     * Fakes only the SSR server: the page model comes from this app.
     */
    private function fakeSsr(): void
    {
        Http::fake(['ssr.test:13714/*' => Http::response(['head' => ['<title>Pagina</title>'], 'body' => '<body></body>'])]);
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

    public function test_the_cms_page_models_are_built_here_without_asking_the_storefront(): void
    {
        foreach (['over-ons/' => 'about', 'kennisbank/' => 'knowledge-index', 'advies/' => 'advice-index'] as $path => $kind) {
            $this->fakeSsr();

            $this->getRaw('/'.$path)->assertOk();

            $this->assertSame($kind, data_get(self::drawnModel(), 'page.kind'), $path);
        }
    }

    public function test_the_cms_test_address_builds_the_model_here_with_one_step_up(): void
    {
        $this->fakeSsr();

        $this->getRaw('/test/over-ons/')->assertOk();

        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && data_get($request->data(), 'props.rootPrefix') === '../' && $request['component'] === 'Shop/CmsPage');
    }

    public function test_a_default_legal_page_and_a_missing_page_are_answered_here(): void
    {
        $this->withoutOldShop();

        self::answeredHere($this->getRaw('/pagina/algemene-voorwaarden/'), 200);
        self::answeredHere($this->getRaw('/pagina/bestaat-niet/'), 404);
    }

    public function test_an_address_without_trailing_slash_is_redirected_here(): void
    {
        Http::fake();

        self::answeredHere($this->get('/kennisbank'), 302)->assertHeader('Location', 'kennisbank/');
        self::answeredHere($this->getRaw('/over-ons?a=1'), 302)->assertHeader('Location', 'over-ons/?a=1');
        Http::assertNothingSent();
    }

    public function test_other_methods_and_deeper_addresses_get_the_404_page_here(): void
    {
        $this->withoutOldShop();

        self::answeredHere($this->post('/pagina/verzenden/'), 404);
        self::answeredHere($this->getRaw('/kennisbank/tips/a/b/'), 404);
        self::answeredHere($this->getRaw('/over-ons/extra/'), 404);
    }
}
