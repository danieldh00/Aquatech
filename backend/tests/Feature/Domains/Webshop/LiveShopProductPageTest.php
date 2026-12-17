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
 * The real product page /product/ behind its switch (ADR 0154, Melding: TAK-0154): Vue + SSR while `shopVueProduct`
 * is on, otherwise (and on any failure) the hand-over to the old storefront via X-Accel-Redirect.
 */
final class LiveShopProductPageTest extends TestCase
{
    use RefreshDatabase;

    /** The view model the storefront returns for a page (its content does not matter here). */
    private const MODEL = ['root' => '../../', 'product' => ['code' => 'DS.16']];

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
        // The storefront path; ShopProductNativePageTest covers the model built here.
        app(Settings::class)->set('shopPhpModels', false);
    }

    public function test_the_switch_is_off_and_hands_the_page_to_the_old_storefront(): void
    {
        app(Settings::class)->set('shopVueProduct', false);
        Http::fake();

        $response = $this->getRaw('/product/druppelslang-16/?v=DS.16');

        $response->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop')->assertHeader('X-Robots-Tag', 'noindex');
        $this->assertSame('', $response->getContent());
        Http::assertNothingSent();
    }

    public function test_with_the_switch_on_the_page_is_drawn_with_ssr_without_the_test_prefix(): void
    {
        app(Settings::class)->set('shopVueProduct', true);
        Http::fake([
            'storefront.test:8081/*' => Http::response(self::MODEL, 200, ['X-Shop-View-Model' => '1', 'X-Robots-Tag' => 'noindex']),
            'ssr.test:13714/*' => Http::response(['head' => ['<title>Druppelslang</title>'], 'body' => '<body></body>']),
        ]);

        $response = $this->getRaw('/product/druppelslang-16/doos12/?v=DS.16');

        $response->assertOk()->assertHeaderMissing('X-Accel-Redirect')->assertHeader('X-Robots-Tag', 'noindex');
        $this->assertStringContainsString('<title>Druppelslang</title>', (string) $response->getContent());
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/product/druppelslang-16/doos12/?v=DS.16');
        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['props'] === ['model' => self::MODEL, 'rootPrefix' => '']);
    }

    public function test_with_the_switch_on_a_failure_hands_the_page_to_the_old_storefront(): void
    {
        app(Settings::class)->set('shopVueProduct', true);
        Http::fake([
            'storefront.test:8081/*' => Http::response(self::MODEL, 200, ['X-Shop-View-Model' => '1']),
            'ssr.test:13714/*' => Http::response(['error' => 'kapot'], 500),
        ]);
        $this->getRaw('/product/druppelslang-16/')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');

        Http::fake(fn () => throw new ConnectionException('weg'));
        $this->getRaw('/product/druppelslang-16/')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
    }

    public function test_other_methods_and_addresses_under_product_go_to_the_old_storefront(): void
    {
        app(Settings::class)->set('shopVueProduct', true);
        Http::fake();

        $this->post('/product/druppelslang-16/')->assertHeader('X-Accel-Redirect', '@old_shop');
        $this->getRaw('/product/')->assertHeader('X-Accel-Redirect', '@old_shop');
        $this->getRaw('/product/a%20b/')->assertHeader('X-Accel-Redirect', '@old_shop');
        $this->getRaw('/product/%2E%2E/')->assertHeader('X-Accel-Redirect', '@old_shop');
        $this->getRaw('/product/a/b/c/')->assertHeader('X-Accel-Redirect', '@old_shop');
        Http::assertNothingSent();
    }

    public function test_an_address_without_trailing_slash_goes_to_the_old_storefront_which_redirects_it(): void
    {
        app(Settings::class)->set('shopVueProduct', true);
        Http::fake();

        $this->get('/product/druppelslang-16')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
        Http::assertNothingSent();
    }
}
