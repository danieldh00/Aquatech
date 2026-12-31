<?php

namespace Tests\Feature\Domains\Webshop;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * The real product page /product/ in Vue with Inertia SSR (ADR 0154, Melding: TAK-0154); the old storefront is gone
 * (TAK-0201).
 */
final class LiveShopProductPageTest extends TestCase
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
        // The storefront path; ShopProductNativePageTest covers the model built here.
    }

    public function test_other_methods_and_addresses_under_product_get_the_404_page_here(): void
    {
        $this->withoutOldShop();

        self::answeredHere($this->post('/product/druppelslang-16/'), 404);
        self::answeredHere($this->getRaw('/product/'), 404);
        self::answeredHere($this->getRaw('/product/a/b/c/'), 404);
    }

    public function test_an_address_without_trailing_slash_is_redirected_here(): void
    {
        Http::fake();

        self::answeredHere($this->get('/product/druppelslang-16'), 302)->assertHeader('Location', 'druppelslang-16/');
        Http::assertNothingSent();
    }
}
