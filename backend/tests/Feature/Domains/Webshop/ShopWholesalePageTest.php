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
 * The wholesale window in Vue with Inertia SSR (ADR 0154, Melding: TAK-0171). The test address /test/groothandel/ always draws the new page;
 * the real address /groothandel/ only while `shopVueWholesale` is on,
 * otherwise (and on any failure) the old storefront answers the same request via X-Accel-Redirect.
 */
final class ShopWholesalePageTest extends TestCase
{
    use RefreshDatabase;

    /** The view model the storefront returns for a page (its content does not matter here). */
    private const MODEL = ['root' => '../', 'page' => ['kind' => 'wholesale']];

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
        // These tests prove the storefront path; the model built here is in ShopWholesaleNativePageTest.
        app(Settings::class)->set('shopPhpModels', false);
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

        $this->getRaw('/test/groothandel/?x=1')->assertOk();

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/groothandel/?x=1');
        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['component'] === 'Shop/WholesalePage' && $request['props'] === ['model' => self::MODEL, 'rootPrefix' => '../']);
    }

    public function test_the_test_address_falls_back_to_the_old_page_when_drawing_fails(): void
    {
        Http::fake(fn () => throw new ConnectionException('weg'));

        $this->getRaw('/test/groothandel/?x=2')->assertRedirect('/groothandel/?x=2');
    }

    public function test_the_switch_is_off_and_hands_the_page_to_the_old_storefront(): void
    {
        app(Settings::class)->set('shopVueWholesale', false);
        Http::fake();

        $response = $this->getRaw('/groothandel/');
        $response->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop')->assertHeader('X-Robots-Tag', 'noindex');
        $this->assertSame('', $response->getContent());
        Http::assertNothingSent();
    }

    public function test_with_the_switch_on_the_page_is_drawn_with_the_visitors_cookie_passed_on(): void
    {
        app(Settings::class)->set('shopVueWholesale', true);
        $this->fakeStorefront();

        $response = $this->getRaw('/groothandel/');

        $response->assertOk()->assertHeaderMissing('X-Accel-Redirect');
        $this->assertStringContainsString('aquatech_gezien=1', (string) $response->headers->get('Set-Cookie'));
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/groothandel/');
        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['props'] === ['model' => self::MODEL, 'rootPrefix' => '']);
    }

    public function test_the_storefronts_own_answers_pass_through_unchanged(): void
    {
        app(Settings::class)->set('shopVueWholesale', true);
        Http::fake(['storefront.test:8081/*' => Http::response('', 302, ['Location' => 'app/'])]);

        $this->getRaw('/groothandel/')->assertStatus(302)->assertHeader('Location', 'app/');
    }

    public function test_with_the_switch_on_a_failure_hands_the_page_to_the_old_storefront(): void
    {
        app(Settings::class)->set('shopVueWholesale', true);
        Http::fake([
            'storefront.test:8081/*' => Http::response(self::MODEL, 200, ['X-Shop-View-Model' => '1']),
            'ssr.test:13714/*' => Http::response(['error' => 'kapot'], 500),
        ]);
        $this->getRaw('/groothandel/')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');

        Http::fake(fn () => throw new ConnectionException('weg'));
        $this->getRaw('/groothandel/')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
    }

    public function test_an_address_without_trailing_slash_and_deeper_paths_go_to_the_old_storefront(): void
    {
        app(Settings::class)->set('shopVueWholesale', true);
        Http::fake();

        $this->getRaw('/groothandel')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
        // The actions of the window are Laravel's (Melding: TAK-0184): a POST never goes to the old storefront.
        $this->post('/groothandel/')->assertHeaderMissing('X-Accel-Redirect');
        $this->getRaw('/groothandel/extra/')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
        Http::assertNothingSent();
    }
}
