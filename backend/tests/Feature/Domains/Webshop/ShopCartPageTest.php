<?php

namespace Tests\Feature\Domains\Webshop;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * The cart page in Vue with Inertia SSR (ADR 0154, Melding: TAK-0164). The test address /test/winkelwagen/ always draws
 * the new page; the real address draw the same page (the old storefront and its switches are gone, TAK-0201).
 */
final class ShopCartPageTest extends TestCase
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
        // The storefront path; ShopCartNativePageTest covers the model built here.
    }

    public function test_an_address_without_trailing_slash_and_other_methods_are_answered_here(): void
    {
        $this->withoutOldShop();

        self::answeredHere($this->getRaw('/winkelwagen?x=1'), 302)->assertHeader('Location', 'winkelwagen/');
        // The cart actions (POST) are Laravel's since TAK-0184 (ShopCartFormsTest); another method gets the 404 page.
        self::answeredHere($this->put('/winkelwagen/'), 404);
        // /winkelwagen/offerte/ is an account page now (TAK-0176); another deeper path gets the 404 page.
        self::answeredHere($this->getRaw('/winkelwagen/samen/'), 404);
    }
}
