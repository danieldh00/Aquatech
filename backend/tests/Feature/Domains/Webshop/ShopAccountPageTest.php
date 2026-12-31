<?php

namespace Tests\Feature\Domains\Webshop;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * The shop's account pages in Vue with Inertia SSR (ADR 0154, Melding: TAK-0168). The test addresses under /test/
 * always draw the new page; the real addresses draw the same page (the old storefront and its switches are gone,
 * TAK-0201).
 */
final class ShopAccountPageTest extends TestCase
{
    use AnswersWithoutOldShop, RefreshDatabase, WebshopOn;

    /**
     * A request that keeps the trailing slash: the test client trims it from the URI, nginx never does.
     *
     * @return TestResponse<Response>
     */
    private function sendRaw(string $uri, string $method = 'GET', string $cookie = ''): TestResponse
    {
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $server = ['REQUEST_METHOD' => $method, 'REQUEST_URI' => $uri, 'QUERY_STRING' => (string) parse_url($uri, PHP_URL_QUERY), 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost'];
        if ($cookie !== '') {
            $server['HTTP_COOKIE'] = $cookie;
        }
        $request = new Request($query, [], [], [], [], $server);

        return TestResponse::fromBaseResponse($this->app->handle($request));
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        // These tests prove the old path (models from the old storefront); the models built here: ShopAccountNativePageTest.
    }

    // The project list, quote PDF and accept forms are answered by Laravel itself (ShopFormsTest).
    public function test_with_the_switch_on_deeper_paths_and_addresses_without_slash_are_answered_here(): void
    {
        $this->withoutOldShop();

        // Without slash: the address with slash, without the query (withSlash in storefront.js, Melding: TAK-0183).
        foreach (['/inloggen?next=x' => 'inloggen/', '/bestellingen' => 'bestellingen/', '/winkelwagen/offerte' => 'offerte/'] as $uri => $location) {
            self::answeredHere($this->sendRaw($uri), 302)->assertHeader('Location', $location);
        }
        // Another method on a page address: the shop's 404 page.
        self::answeredHere($this->sendRaw('/account/projectlijsten/x/', 'POST'), 404);
        // The account forms and the quote request are Laravel's since TAK-0184 (ShopAccountFormsTest, ShopFormsTest).
    }
}
