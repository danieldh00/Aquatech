<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * The CMS pages in Vue with Inertia SSR (ADR 0154, Melding: TAK-0161): Over ons, fixed pages, knowledge base and
 * advice. The test addresses under /test/ always draw the new page; the real addresses only while `shopVueCms` is on,
 * otherwise (and on any failure) the old storefront answers the same request via X-Accel-Redirect.
 */
final class ShopCmsPageTest extends TestCase
{
    use RefreshDatabase;

    /** The view model the storefront returns for a page (its content does not matter here). */
    private const MODEL = ['root' => '../', 'page' => ['kind' => 'content']];

    /** Every page address of the CMS pages, below the shop root. */
    private const PATHS = ['over-ons/', 'pagina/verzenden/', 'kennisbank/', 'kennisbank/tips/', 'kennisbank/tips/waterdruk-meten/', 'advies/', 'advies/beregening/'];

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
        config(['services.storefront.url' => 'http://storefront.test:8081', 'inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        // The storefront path; the tests of the model built here turn it back on.
        app(Settings::class)->set('shopPhpModels', false);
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
        app(Settings::class)->set('shopPhpModels', true);
        app(Settings::class)->set('shopVueCms', true);
        foreach (['over-ons/' => 'about', 'kennisbank/' => 'knowledge-index', 'advies/' => 'advice-index'] as $path => $kind) {
            $this->fakeSsr();

            $this->getRaw('/'.$path)->assertOk();

            Http::assertNotSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://storefront.test:8081'));
            $this->assertSame($kind, data_get(self::drawnModel(), 'page.kind'), $path);
        }
    }

    public function test_the_cms_test_address_builds_the_model_here_with_one_step_up(): void
    {
        app(Settings::class)->set('shopPhpModels', true);
        $this->fakeSsr();

        $this->getRaw('/test/over-ons/')->assertOk();

        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && data_get($request->data(), 'props.rootPrefix') === '../' && $request['component'] === 'Shop/CmsPage');
        Http::assertNotSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://storefront.test:8081'));
    }

    public function test_a_page_this_app_cannot_build_still_comes_from_the_storefront(): void
    {
        app(Settings::class)->set('shopPhpModels', true);
        app(Settings::class)->set('shopVueCms', true);
        $this->fakeStorefront();

        $this->getRaw('/pagina/algemene-voorwaarden/')->assertOk();

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/pagina/algemene-voorwaarden/');
    }

    public function test_a_cms_preview_keeps_the_storefront_model(): void
    {
        app(Settings::class)->set('shopPhpModels', true);
        $this->fakeStorefront();

        $this->getRaw('/test/over-ons/?voorbeeld=1')->assertOk();

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/over-ons/?voorbeeld=1');
    }

    /**
     * Fakes a storefront that answers a view model and an SSR server that draws it.
     */
    private function fakeStorefront(): void
    {
        Http::fake([
            'storefront.test:8081/*' => Http::response(self::MODEL, 200, ['X-Shop-View-Model' => '1', 'Cache-Control' => 'private, no-cache', 'Set-Cookie' => 'aquatech_gezien=1; Path=/']),
            'ssr.test:13714/*' => Http::response(['head' => ['<title>Pagina</title>'], 'body' => '<body></body>']),
        ]);
    }

    public function test_every_test_address_draws_the_page_from_the_matching_view_model(): void
    {
        foreach (self::PATHS as $path) {
            $this->fakeStorefront();

            $this->getRaw('/test/'.$path.'?q=druppel%20slang')->assertOk();

            Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/'.$path.'?q=druppel%20slang');
            Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['component'] === 'Shop/CmsPage' && $request['props'] === ['model' => self::MODEL, 'rootPrefix' => '../']);
        }
    }

    public function test_a_test_address_falls_back_to_the_old_page_when_drawing_fails(): void
    {
        Http::fake(fn () => throw new ConnectionException('weg'));

        $this->getRaw('/test/kennisbank/tips/?q=slang')->assertRedirect('/kennisbank/tips/?q=slang');
    }

    public function test_the_switch_is_off_and_hands_every_page_to_the_old_storefront(): void
    {
        app(Settings::class)->set('shopVueCms', false);
        Http::fake();

        foreach (self::PATHS as $path) {
            $response = $this->getRaw('/'.$path);
            $response->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop')->assertHeader('X-Robots-Tag', 'noindex');
            $this->assertSame('', $response->getContent());
        }
        Http::assertNothingSent();
    }

    public function test_with_the_switch_on_every_page_is_drawn_with_the_visitors_cookie_passed_on(): void
    {
        app(Settings::class)->set('shopVueCms', true);

        foreach (self::PATHS as $path) {
            $this->fakeStorefront();

            $response = $this->getRaw('/'.$path);

            $response->assertOk()->assertHeaderMissing('X-Accel-Redirect');
            $this->assertStringContainsString('aquatech_gezien=1', (string) $response->headers->get('Set-Cookie'));
            Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/'.$path);
            Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['props'] === ['model' => self::MODEL, 'rootPrefix' => '']);
        }
    }

    public function test_the_storefronts_own_answers_pass_through_unchanged(): void
    {
        app(Settings::class)->set('shopVueCms', true);
        Http::fake(['storefront.test:8081/*' => Http::response('<h1>Pagina niet gevonden</h1>', 404, ['Content-Type' => 'text/html; charset=utf-8'])]);

        $this->getRaw('/kennisbank/tips/bestaat-niet/')->assertStatus(404)->assertSee('Pagina niet gevonden', false);
    }

    public function test_an_address_without_trailing_slash_goes_to_the_old_storefront_which_redirects_it(): void
    {
        app(Settings::class)->set('shopVueCms', true);
        Http::fake();

        $this->get('/kennisbank')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
        $this->get('/over-ons')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
        Http::assertNothingSent();
    }

    public function test_with_the_switch_on_a_failure_hands_the_page_to_the_old_storefront(): void
    {
        app(Settings::class)->set('shopVueCms', true);
        Http::fake([
            'storefront.test:8081/*' => Http::response(self::MODEL, 200, ['X-Shop-View-Model' => '1']),
            'ssr.test:13714/*' => Http::response(['error' => 'kapot'], 500),
        ]);
        $this->getRaw('/advies/')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');

        Http::fake(fn () => throw new ConnectionException('weg'));
        $this->getRaw('/advies/')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
    }

    public function test_other_methods_and_deeper_addresses_go_to_the_old_storefront(): void
    {
        app(Settings::class)->set('shopVueCms', true);
        Http::fake();

        $this->post('/pagina/verzenden/')->assertHeader('X-Accel-Redirect', '@old_shop');
        $this->getRaw('/kennisbank/tips/a/b/')->assertHeader('X-Accel-Redirect', '@old_shop');
        $this->getRaw('/over-ons/extra/')->assertHeader('X-Accel-Redirect', '@old_shop');
        Http::assertNothingSent();
    }
}
