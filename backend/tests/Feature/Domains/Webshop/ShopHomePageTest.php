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
 * The home page in Vue with Inertia SSR (ADR 0154, Melding: TAK-0163). The test address /test/ always draws the new page;
 * the real address / only while `shopVueHome` is on,
 * otherwise (and on any failure) the old storefront answers the same request via X-Accel-Redirect.
 */
final class ShopHomePageTest extends TestCase
{
    use AnswersWithoutOldShop, RefreshDatabase;

    /** The view model the storefront returns for a page (its content does not matter here). */
    private const MODEL = ['root' => '../', 'page' => ['kind' => 'home']];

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

    public function test_the_home_page_model_is_built_here_without_asking_the_storefront(): void
    {
        app(Settings::class)->set('shopPhpModels', true);
        app(Settings::class)->set('shopVueHome', true);
        $this->fakeSsr();

        $response = $this->getRaw('/');

        $response->assertOk();
        $this->assertStringContainsString('model;dur=', (string) $response->headers->get('Server-Timing'));
        Http::assertNotSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://storefront.test:8081'));
        $model = self::drawnModel();
        $this->assertSame('home', data_get($model, 'page.kind'));
        $this->assertSame('', data_get($model, 'root'));
        $this->assertIsArray(data_get($model, 'page.hero'));
    }

    public function test_the_home_test_address_builds_the_model_here_with_one_step_up(): void
    {
        app(Settings::class)->set('shopPhpModels', true);
        $this->fakeSsr();

        $this->getRaw('/test/')->assertOk();

        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && data_get($request->data(), 'props.rootPrefix') === '../' && $request['component'] === 'Shop/HomePage');
        Http::assertNotSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://storefront.test:8081'));
    }

    public function test_a_home_preview_keeps_the_storefront_model(): void
    {
        app(Settings::class)->set('shopPhpModels', true);
        $this->fakeStorefront();

        $this->getRaw('/test/?voorbeeld=1')->assertOk();

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/?voorbeeld=1');
    }

    public function test_when_drawing_the_home_model_built_here_fails_a_short_503_answers_never_the_old_page(): void
    {
        app(Settings::class)->set('shopPhpModels', true);
        app(Settings::class)->set('shopVueHome', true);
        Http::fake(['ssr.test:13714/*' => Http::response(['error' => 'kapot'], 500)]);

        self::answeredHere($this->getRaw('/'), 503);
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

    public function test_the_test_address_draws_the_page_from_the_view_model(): void
    {
        $this->fakeStorefront();

        $this->getRaw('/test/?x=1')->assertOk();

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/?x=1');
        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['component'] === 'Shop/HomePage' && $request['props'] === ['model' => self::MODEL, 'rootPrefix' => '../']);
    }

    public function test_the_test_address_falls_back_to_the_old_page_when_drawing_fails(): void
    {
        Http::fake(fn () => throw new ConnectionException('weg'));

        $this->getRaw('/test/?aanvraag=ja')->assertRedirect('/?aanvraag=ja');
    }

    public function test_the_switch_is_off_and_hands_the_page_to_the_old_storefront(): void
    {
        app(Settings::class)->set('shopVueHome', false);
        Http::fake();

        $response = $this->getRaw('/');
        $response->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop')->assertHeader('X-Robots-Tag', 'noindex');
        $this->assertSame('', $response->getContent());
        Http::assertNothingSent();
    }

    public function test_with_the_switch_on_the_page_is_drawn_with_the_visitors_cookie_passed_on(): void
    {
        app(Settings::class)->set('shopVueHome', true);
        $this->fakeStorefront();

        $response = $this->getRaw('/');

        $response->assertOk()->assertHeaderMissing('X-Accel-Redirect');
        $this->assertStringContainsString('aquatech_gezien=1', (string) $response->headers->get('Set-Cookie'));
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/');
        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['props'] === ['model' => self::MODEL, 'rootPrefix' => '']);
    }

    public function test_the_storefronts_own_answers_pass_through_unchanged(): void
    {
        app(Settings::class)->set('shopVueHome', true);
        Http::fake(['storefront.test:8081/*' => Http::response('', 302, ['Location' => 'app/'])]);

        $this->getRaw('/')->assertStatus(302)->assertHeader('Location', 'app/');
    }

    public function test_with_the_switch_on_a_failure_hands_the_page_to_the_old_storefront(): void
    {
        app(Settings::class)->set('shopVueHome', true);
        Http::fake([
            'storefront.test:8081/*' => Http::response(self::MODEL, 200, ['X-Shop-View-Model' => '1']),
            'ssr.test:13714/*' => Http::response(['error' => 'kapot'], 500),
        ]);
        $this->getRaw('/')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');

        Http::fake(fn () => throw new ConnectionException('weg'));
        $this->getRaw('/')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
    }
}
