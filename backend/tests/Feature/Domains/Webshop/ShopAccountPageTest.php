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
 * The shop's account pages in Vue with Inertia SSR (ADR 0154, Melding: TAK-0168). The test addresses under /test/ always
 * draw the new page; the real addresses only while `shopVueAccount` is on, otherwise (and on any failure, any other
 * method or a deeper path) the old storefront answers the same request via X-Accel-Redirect.
 */
final class ShopAccountPageTest extends TestCase
{
    use AnswersWithoutOldShop, RefreshDatabase;

    /** The view model the storefront returns for a page (its content does not matter here). */
    private const MODEL = ['root' => '../', 'page' => ['kind' => 'login']];

    /** Every real account page address with trailing slash. */
    private const PAGES = ['inloggen/', 'registreren/', 'wachtwoord-vergeten/', 'wachtwoord-herstellen/', 'e-mail-bevestigen/', 'account/', 'account/projectlijsten/', 'account/projectlijsten/a1b2c3d4-0000-4000-8000-000000000001/', 'account/offertes/', 'account/offertes/q-7/', 'bestellingen/', 'winkelwagen/offerte/'];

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
        config(['services.storefront.url' => 'http://storefront.test:8081', 'inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        // These tests prove the old path (models from the old storefront); the models built here: ShopAccountNativePageTest.
        app(Settings::class)->set(NativeShopPages::SWITCH, false);
    }

    /**
     * Fakes a storefront that answers a view model and an SSR server that draws it.
     */
    private function fakeStorefront(): void
    {
        Http::fake([
            'storefront.test:8081/*' => Http::response(self::MODEL, 200, ['X-Shop-View-Model' => '1', 'Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer', 'Set-Cookie' => '__Host-aquatech_session=vernieuwd; Path=/; Secure; HttpOnly']),
            'ssr.test:13714/*' => Http::response(['head' => ['<title>Pagina</title>'], 'body' => '<body></body>']),
        ]);
    }

    public function test_every_test_address_draws_the_page_from_the_view_model_of_the_same_path(): void
    {
        $this->fakeStorefront();

        foreach (self::PAGES as $page) {
            $this->sendRaw('/test/'.$page.'?melding=fout&b=2')->assertOk();
            Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/'.$page.'?melding=fout&b=2' && $request->hasHeader('X-Shop-Test', '1'));
        }
        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['component'] === 'Shop/AccountPage' && $request['props'] === ['model' => self::MODEL, 'rootPrefix' => '../']);
    }

    public function test_the_test_address_falls_back_to_the_old_page_when_drawing_fails(): void
    {
        Http::fake(fn () => throw new ConnectionException('weg'));

        $this->sendRaw('/test/wachtwoord-herstellen/?token=x&email=a')->assertRedirect('/wachtwoord-herstellen/?token=x&email=a');
    }

    public function test_the_switch_is_off_and_hands_every_page_to_the_old_storefront(): void
    {
        app(Settings::class)->set('shopVueAccount', false);
        Http::fake();

        foreach (self::PAGES as $page) {
            $response = $this->sendRaw('/'.$page);
            $response->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop')->assertHeader('X-Robots-Tag', 'noindex');
            $this->assertSame('', $response->getContent());
        }
        Http::assertNothingSent();
    }

    public function test_with_the_switch_on_the_page_is_drawn_for_the_same_visitor(): void
    {
        app(Settings::class)->set('shopVueAccount', true);
        $this->fakeStorefront();

        $response = $this->sendRaw('/account/?bevestiging=ja', 'GET', '__Host-aquatech_session=abc');

        $response->assertOk()->assertHeaderMissing('X-Accel-Redirect')->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('__Host-aquatech_session=vernieuwd', (string) $response->headers->get('Set-Cookie'));
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/account/?bevestiging=ja' && $request->hasHeader('Cookie', '__Host-aquatech_session=abc') && ! $request->hasHeader('X-Shop-Test'));
        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['props'] === ['model' => self::MODEL, 'rootPrefix' => '']);
    }

    public function test_the_storefronts_redirects_and_not_found_pass_through_unchanged(): void
    {
        app(Settings::class)->set('shopVueAccount', true);
        Http::fake(['storefront.test:8081/*' => Http::sequence()
            ->push('', 302, ['Location' => '../inloggen/'])
            ->push('<h1>Niet gevonden</h1>', 404, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store'])]);

        $this->sendRaw('/bestellingen/')->assertStatus(302)->assertHeader('Location', '../inloggen/');
        $this->sendRaw('/account/offertes/onbekend/')->assertStatus(404)->assertSee('Niet gevonden', false);
    }

    // The project list, quote PDF and accept forms are answered by Laravel itself (ShopFormsTest).
    public function test_with_the_switch_on_deeper_paths_and_addresses_without_slash_are_answered_here(): void
    {
        app(Settings::class)->set('shopVueAccount', true);
        $this->withoutOldShop();

        // Without slash: the address with slash, without the query (withSlash in storefront.js, Melding: TAK-0183).
        foreach (['/inloggen?next=x' => 'inloggen/', '/bestellingen' => 'bestellingen/', '/winkelwagen/offerte' => 'offerte/'] as $uri => $location) {
            self::answeredHere($this->sendRaw($uri), 302)->assertHeader('Location', $location);
        }
        // Another method on a page address: the shop's 404 page.
        self::answeredHere($this->sendRaw('/account/projectlijsten/x/', 'POST'), 404);
        // The account forms and the quote request are Laravel's since TAK-0184 (ShopAccountFormsTest, ShopFormsTest).
    }

    public function test_with_the_switch_on_a_failure_hands_the_page_to_the_old_storefront(): void
    {
        app(Settings::class)->set('shopVueAccount', true);
        Http::fake([
            'storefront.test:8081/*' => Http::response(self::MODEL, 200, ['X-Shop-View-Model' => '1']),
            'ssr.test:13714/*' => Http::response(['error' => 'kapot'], 500),
        ]);
        $this->sendRaw('/inloggen/')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');

        Http::fake(fn () => throw new ConnectionException('weg'));
        $this->sendRaw('/inloggen/')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
    }
}
