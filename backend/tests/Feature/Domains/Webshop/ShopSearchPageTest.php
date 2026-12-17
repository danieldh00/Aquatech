<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Settings\Settings;
use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * The search page in Vue with Inertia SSR (ADR 0154, Melding: TAK-0158): the test address /test/zoeken/ always
 * draws the new page (and tells the storefront it is no real search); the real address only while `shopVueSearch` is on,
 * otherwise (and on any failure) the old storefront answers the same request via X-Accel-Redirect.
 */
final class ShopSearchPageTest extends TestCase
{
    use RefreshDatabase;

    /** The view model the storefront returns for a page (its content does not matter here). */
    private const MODEL = ['root' => '../', 'query' => 'druppel'];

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
        // These tests prove the old path (models from the old storefront); the model built here: ShopSearchNativePageTest.
        app(Settings::class)->set(NativeShopPages::SWITCH, false);
    }

    /**
     * Fakes a storefront that answers a view model and an SSR server that draws it.
     */
    private function fakeStorefront(): void
    {
        Http::fake([
            'storefront.test:8081/*' => Http::response(self::MODEL, 200, ['X-Shop-View-Model' => '1', 'Cache-Control' => 'private, no-cache', 'Set-Cookie' => 'aquatech_gezien=1; Path=/']),
            'ssr.test:13714/*' => Http::response(['head' => ['<title>Zoeken</title>'], 'body' => '<body></body>']),
        ]);
    }

    public function test_the_test_address_always_draws_the_page_and_marks_the_visit_as_test(): void
    {
        $this->fakeStorefront();

        $this->call('GET', '/test/zoeken/?voorraad=1&q=druppel%20slang', [], [], [], ['HTTP_COOKIE' => 'aquatech_session=abc'])->assertOk()->assertHeader('Set-Cookie');

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/zoeken/?voorraad=1&q=druppel%20slang' && $request->header('Cookie') === ['aquatech_session=abc'] && $request->header('X-Shop-Test') === ['1']);
        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['component'] === 'Shop/SearchPage' && $request['props'] === ['model' => self::MODEL, 'rootPrefix' => '../']);
    }

    public function test_the_page_reports_what_the_view_model_and_the_render_cost(): void
    {
        $this->fakeStorefront();

        $this->get('/test/zoeken/?q=slang')->assertHeader('Server-Timing');
        $this->assertMatchesRegularExpression('/^model;dur=\d+\.\d, ssr;dur=\d+\.\d$/', (string) $this->get('/test/zoeken/?q=slang')->headers->get('Server-Timing'));
    }

    public function test_a_test_address_falls_back_to_the_old_page_when_drawing_fails(): void
    {
        Http::fake(fn () => throw new ConnectionException('weg'));

        $this->get('/test/zoeken/?q=slang')->assertRedirect('/zoeken/?q=slang');
    }

    public function test_the_switch_is_off_and_hands_the_page_to_the_old_storefront(): void
    {
        app(Settings::class)->set('shopVueSearch', false);
        Http::fake();

        $response = $this->getRaw('/zoeken/?q=slang');
        $response->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop')->assertHeader('X-Robots-Tag', 'noindex');
        $this->assertSame('', $response->getContent());
        Http::assertNothingSent();
    }

    public function test_with_the_switch_on_the_page_is_drawn_and_a_real_visit_is_not_marked_as_test(): void
    {
        app(Settings::class)->set('shopVueSearch', true);
        $this->fakeStorefront();

        $response = $this->getRaw('/zoeken/?voorraad=1&q=druppel+slang');

        $response->assertOk()->assertHeaderMissing('X-Accel-Redirect');
        $this->assertStringContainsString('aquatech_gezien=1', (string) $response->headers->get('Set-Cookie'));
        $this->assertStringContainsString('<title>Zoeken</title>', (string) $response->getContent());
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/zoeken/?voorraad=1&q=druppel+slang' && $request->header('X-Shop-Test') === []);
        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['props'] === ['model' => self::MODEL, 'rootPrefix' => '']);
    }

    public function test_the_storefronts_own_answers_pass_through_unchanged(): void
    {
        app(Settings::class)->set('shopVueSearch', true);
        Http::fake(['storefront.test:8081/*' => Http::response('', 429, ['Retry-After' => '30'])]);

        $this->getRaw('/zoeken/?q=a')->assertStatus(429)->assertHeader('Retry-After', '30');
    }

    public function test_an_address_without_trailing_slash_goes_to_the_old_storefront_which_redirects_it(): void
    {
        app(Settings::class)->set('shopVueSearch', true);
        Http::fake();

        $this->get('/zoeken?q=slang')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
        Http::assertNothingSent();
    }

    public function test_with_the_switch_on_a_failure_hands_the_page_to_the_old_storefront(): void
    {
        app(Settings::class)->set('shopVueSearch', true);
        Http::fake([
            'storefront.test:8081/*' => Http::response(self::MODEL, 200, ['X-Shop-View-Model' => '1']),
            'ssr.test:13714/*' => Http::response(['error' => 'kapot'], 500),
        ]);
        $this->getRaw('/zoeken/?q=a')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');

        Http::fake(fn () => throw new ConnectionException('weg'));
        $this->getRaw('/zoeken/?q=a')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
    }

    public function test_other_methods_and_addresses_go_to_the_old_storefront(): void
    {
        app(Settings::class)->set('shopVueSearch', true);
        Http::fake();

        $this->post('/zoeken/')->assertHeader('X-Accel-Redirect', '@old_shop');
        $this->getRaw('/zoeken/a/b/')->assertHeader('X-Accel-Redirect', '@old_shop');
        Http::assertNothingSent();
    }
}
