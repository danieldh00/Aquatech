<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Settings\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The shop product page rendered with Inertia SSR at /test/product/ (ADR 0154, Melding: TAK-0151).
 */
class ShopProductPageTest extends TestCase
{
    /** The view model the storefront returns for a page (its content does not matter here). */
    private const MODEL = ['root' => '../../', 'product' => ['code' => 'DS.16']];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.storefront.url' => 'http://storefront.test:8081', 'inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        // The storefront path; ShopProductNativePageTest covers the model built here.
        app(Settings::class)->set('shopPhpModels', false);
    }

    public function test_renders_the_view_model_with_ssr_and_keeps_the_storefront_headers(): void
    {
        Http::fake([
            'storefront.test:8081/*' => Http::response(self::MODEL, 200, ['X-Shop-View-Model' => '1', 'Content-Security-Policy' => "default-src 'none'", 'Cache-Control' => 'private, no-cache', 'X-Robots-Tag' => 'noindex', 'Set-Cookie' => 'aquatech_btw=excl; Path=/']),
            'ssr.test:13714/*' => Http::response(['head' => ['<title>Druppelslang</title>'], 'body' => "<body>\n<main>Pagina</main>\n</body>"]),
        ]);

        $response = $this->call('GET', '/test/product/druppelslang-16/?v=DS.16', [], [], [], ['HTTP_COOKIE' => 'aquatech_session=abc', 'HTTP_USER_AGENT' => 'Test', 'REMOTE_ADDR' => '203.0.113.9']);

        $response->assertOk();
        $this->assertSame("<!doctype html>\n<html lang=\"nl\">\n<head><title>Druppelslang</title></head>\n<body>\n<main>Pagina</main>\n</body>\n</html>\n", $response->getContent());
        $this->assertSame('text/html; charset=utf-8', $response->headers->get('Content-Type'));
        $this->assertSame("default-src 'none'", $response->headers->get('Content-Security-Policy'));
        // Symfony writes the cache directives in its own order; the directives are the same.
        $this->assertTrue($response->headers->hasCacheControlDirective('private') && $response->headers->hasCacheControlDirective('no-cache'));
        $this->assertNull($response->headers->get('X-Shop-View-Model'));
        $this->assertStringContainsString('aquatech_btw=excl', (string) $response->headers->get('Set-Cookie'));
        Http::assertSent(function (ClientRequest $request): bool {
            if (! str_starts_with($request->url(), 'http://storefront.test:8081/')) {
                return false;
            }

            return $request->url() === 'http://storefront.test:8081/__shop-vm/product/druppelslang-16/?v=DS.16'
                && $request->header('X-Shop-View-Model') === ['1']
                && $request->header('Cookie') === ['aquatech_session=abc']
                && $request->header('Cf-Connecting-Ip') === ['203.0.113.9'];
        });
        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render')
            && $request['component'] === 'Shop/ProductPage' && $request['props'] === ['model' => self::MODEL, 'rootPrefix' => '../']);
    }

    public function test_a_packaging_address_goes_to_the_packaging_view_model(): void
    {
        Http::fake([
            'storefront.test:8081/*' => Http::response(self::MODEL, 200, ['X-Shop-View-Model' => '1']),
            'ssr.test:13714/*' => Http::response(['head' => [], 'body' => '<body></body>']),
        ]);

        $this->get('/test/product/druppelslang-16/doos12/')->assertOk();

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/product/druppelslang-16/doos12/');
    }

    public function test_an_unchanged_page_is_answered_with_not_modified(): void
    {
        Http::fake([
            'storefront.test:8081/*' => Http::response(self::MODEL, 200, ['X-Shop-View-Model' => '1', 'Cache-Control' => 'private, no-cache']),
            'ssr.test:13714/*' => Http::response(['head' => [], 'body' => '<body></body>']),
        ]);

        $etag = (string) $this->get('/test/product/druppelslang-16/')->assertOk()->headers->get('ETag');
        $this->assertStringStartsWith('W/"', $etag);

        $again = $this->get('/test/product/druppelslang-16/', ['If-None-Match' => $etag]);
        $again->assertStatus(304);
        $this->assertSame('', $again->getContent());
    }

    public function test_passes_a_not_found_page_of_the_storefront_through(): void
    {
        Http::fake(['storefront.test:8081/*' => Http::response('<!doctype html><h1>Niet gevonden</h1>', 404, ['Content-Type' => 'text/html; charset=utf-8', 'X-Robots-Tag' => 'noindex'])]);

        $response = $this->get('/test/product/bestaat-niet/');

        $response->assertNotFound();
        $this->assertSame('<!doctype html><h1>Niet gevonden</h1>', $response->getContent());
        $this->assertSame('noindex', $response->headers->get('X-Robots-Tag'));
        Http::assertSentCount(1);
    }

    public function test_passes_a_redirect_of_the_storefront_through(): void
    {
        Http::fake(['storefront.test:8081/*' => Http::response('', 301, ['Location' => '../nieuwe-naam/'])]);

        $this->get('/test/product/oude-naam/')->assertStatus(301)->assertHeader('Location', '../nieuwe-naam/');
    }

    public function test_sends_the_visitor_to_the_old_page_when_ssr_fails(): void
    {
        Http::fake([
            'storefront.test:8081/*' => Http::response(self::MODEL, 200, ['X-Shop-View-Model' => '1']),
            'ssr.test:13714/*' => Http::response(['error' => 'kapot'], 500),
        ]);

        $this->get('/test/product/druppelslang-16/?v=DS.16')->assertRedirect('/product/druppelslang-16/?v=DS.16');
    }

    public function test_sends_the_visitor_to_the_old_page_when_the_storefront_is_unreachable(): void
    {
        Http::fake(fn () => throw new ConnectionException('weg'));

        $this->get('/test/product/druppelslang-16/')->assertRedirect('/product/druppelslang-16/');
    }

    public function test_refuses_an_address_with_other_characters(): void
    {
        Http::fake();

        $this->get('/test/product/a%20b/')->assertNotFound();
        // Dot segments never become a path step on the storefront.
        $this->get('/test/product/%2E%2E/')->assertNotFound();
        $this->get('/test/product/druppelslang-16/%2E%2E/')->assertNotFound();
        Http::assertNothingSent();
    }
}
