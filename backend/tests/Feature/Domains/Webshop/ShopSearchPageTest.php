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
 * The search page in Vue with Inertia SSR (ADR 0154, Melding: TAK-0158): the test address /test/zoeken/ always draws
 * the new page; the real address draw the same page (the old storefront and its switches are gone, TAK-0201).
 */
final class ShopSearchPageTest extends TestCase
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
        // These tests prove the old path (models from the old storefront); the model built here: ShopSearchNativePageTest.
    }

    /**
     * Fakes a storefront that answers a view model and an SSR server that draws it.
     */
    private function fakeStorefront(): void
    {
        Http::fake([
            'ssr.test:13714/*' => Http::response(['head' => ['<title>Zoeken</title>'], 'body' => '<body></body>']),
        ]);
    }

    public function test_the_page_reports_what_the_view_model_and_the_render_cost(): void
    {
        $this->fakeStorefront();

        $this->get('/test/zoeken/?q=slang')->assertHeader('Server-Timing');
        $this->assertMatchesRegularExpression('/^model;dur=\d+\.\d, ssr;dur=\d+\.\d$/', (string) $this->get('/test/zoeken/?q=slang')->headers->get('Server-Timing'));
    }

    public function test_an_address_without_trailing_slash_is_redirected_here(): void
    {
        Http::fake();

        self::answeredHere($this->getRaw('/zoeken?q=slang'), 302)->assertHeader('Location', 'zoeken/?q=slang');
        Http::assertNothingSent();
    }

    public function test_other_methods_and_addresses_get_the_404_page_here(): void
    {
        $this->withoutOldShop();

        self::answeredHere($this->post('/zoeken/'), 404);
        self::answeredHere($this->getRaw('/zoeken/a/b/'), 404);
    }
}
