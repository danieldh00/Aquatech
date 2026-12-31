<?php

namespace Tests\Feature\Domains\Webshop;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * The checkout and order pages in Vue with Inertia SSR (ADR 0154, Melding: TAK-0179). The test addresses always draw
 * the new page; the real addresses /afrekenen/ and /bestelling/<id>/ the same. The checkout form itself is handled in
 * PHP (CheckoutFormTest, Melding: TAK-0181).
 */
final class ShopOrderPageTest extends TestCase
{
    use AnswersWithoutOldShop, RefreshDatabase, WebshopOn;

    /** An order id as the storefront uses it. */
    private const ORDER = '0b7c3e52-7c4e-4f43-9a51-2a7d5d0f1c11';

    /**
     * Sends a request that keeps the trailing slash (the test client trims it from the URI, nginx never does).
     *
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    private function sendRaw(string $method, string $uri, string $body = '', array $headers = []): TestResponse
    {
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $server = ['REQUEST_METHOD' => $method, 'REQUEST_URI' => $uri, 'QUERY_STRING' => (string) parse_url($uri, PHP_URL_QUERY), 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost'];
        foreach ($headers as $name => $value) {
            $key = strtoupper(str_replace('-', '_', $name));
            $server[$key === 'CONTENT_TYPE' ? $key : 'HTTP_'.$key] = $value;
        }
        $request = new Request($query, [], [], [], [], $server, $body);

        return TestResponse::fromBaseResponse($this->app->handle($request));
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
    }

    public function test_addresses_without_slash_and_the_other_order_addresses_are_answered_here(): void
    {
        $this->withoutOldShop();

        self::answeredHere($this->sendRaw('GET', '/afrekenen?gast=1'), 302)->assertHeader('Location', 'afrekenen/');
        self::answeredHere($this->sendRaw('GET', '/bestelling/'.self::ORDER), 302)->assertHeader('Location', self::ORDER.'/');
        foreach (['/bestelling/'.self::ORDER.'/onbekend/', '/afrekenen/iets/'] as $uri) {
            self::answeredHere($this->sendRaw('GET', $uri), 404);
        }
        self::answeredHere($this->sendRaw('POST', '/bestelling/'.self::ORDER.'/betalen/', 'x=1'), 404);
    }

    public function test_other_methods_on_the_form_addresses_get_the_404_page_here(): void
    {
        $this->withoutOldShop();

        self::answeredHere($this->sendRaw('PUT', '/afrekenen/', 'a=1'), 404);
        self::answeredHere($this->sendRaw('GET', '/bestelling/'.self::ORDER.'/account/'), 404);
    }
}
