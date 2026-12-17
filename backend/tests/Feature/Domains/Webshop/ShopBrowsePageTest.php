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
 * The main category and category pages in Vue with Inertia SSR (ADR 0154, Melding: TAK-0155): the test addresses
 * /test/groep/ and /test/categorie/ always draw the new page; the real addresses only while `shopVueBrowse` is on,
 * otherwise (and on any failure) the old storefront answers the same request via X-Accel-Redirect.
 */
final class ShopBrowsePageTest extends TestCase
{
    use RefreshDatabase;

    /** The view model the storefront returns for a page (its content does not matter here). */
    private const MODEL = ['root' => '../../', 'subject' => ['name' => 'Druppelslangen']];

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
    }

    /**
     * Fakes a storefront that answers a view model and an SSR server that draws it.
     */
    private function fakeStorefront(): void
    {
        Http::fake([
            'storefront.test:8081/*' => Http::response(self::MODEL, 200, ['X-Shop-View-Model' => '1', 'Cache-Control' => 'private, no-cache', 'Set-Cookie' => 'aquatech_laatst=categorie:druppelslangen; Path=/']),
            'ssr.test:13714/*' => Http::response(['head' => ['<title>Druppelslangen</title>'], 'body' => '<body></body>']),
        ]);
    }

    public function test_the_test_addresses_always_draw_the_page_with_the_extra_root_step(): void
    {
        $this->fakeStorefront();

        $this->call('GET', '/test/categorie/druppelslangen/?voorraad=1&sorteer=prijs-laag', [], [], [], ['HTTP_COOKIE' => 'aquatech_session=abc'])->assertOk()
            ->assertHeader('Set-Cookie');
        $this->get('/test/groep/beregening/')->assertOk();

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/categorie/druppelslangen/?voorraad=1&sorteer=prijs-laag' && $request->header('Cookie') === ['aquatech_session=abc']);
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/groep/beregening/');
        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['component'] === 'Shop/BrowsePage' && $request['props'] === ['model' => self::MODEL, 'rootPrefix' => '../']);
    }

    public function test_a_test_address_falls_back_to_the_old_page_when_drawing_fails(): void
    {
        Http::fake(fn () => throw new ConnectionException('weg'));

        $this->get('/test/categorie/druppelslangen/?pagina=2')->assertRedirect('/categorie/druppelslangen/?pagina=2');
    }

    public function test_the_switch_is_off_and_hands_the_page_to_the_old_storefront(): void
    {
        app(Settings::class)->set('shopVueBrowse', false);
        Http::fake();

        foreach (['/categorie/druppelslangen/?voorraad=1', '/groep/beregening/'] as $address) {
            $response = $this->get($address);
            $response->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop')->assertHeader('X-Robots-Tag', 'noindex');
            $this->assertSame('', $response->getContent());
        }
        Http::assertNothingSent();
    }

    public function test_with_the_switch_on_the_page_is_drawn_without_the_test_prefix(): void
    {
        app(Settings::class)->set('shopVueBrowse', true);
        $this->fakeStorefront();

        $response = $this->getRaw('/categorie/druppelslangen/?min=12.5&pagina=2');

        $response->assertOk()->assertHeaderMissing('X-Accel-Redirect');
        $this->assertStringContainsString('aquatech_laatst=categorie:druppelslangen', (string) $response->headers->get('Set-Cookie'));
        $this->assertStringContainsString('<title>Druppelslangen</title>', (string) $response->getContent());
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/categorie/druppelslangen/?min=12.5&pagina=2');
        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['props'] === ['model' => self::MODEL, 'rootPrefix' => '']);
    }

    public function test_the_storefronts_own_answers_pass_through_unchanged(): void
    {
        app(Settings::class)->set('shopVueBrowse', true);
        Http::fake(['storefront.test:8081/*' => Http::response('<html>niet gevonden</html>', 404, ['Content-Type' => 'text/html; charset=utf-8', 'X-Robots-Tag' => 'noindex'])]);

        $this->getRaw('/categorie/bestaat-niet/')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex')->assertSee('niet gevonden', false);
    }

    public function test_an_address_without_trailing_slash_goes_to_the_old_storefront_which_redirects_it(): void
    {
        app(Settings::class)->set('shopVueBrowse', true);
        Http::fake();

        $this->get('/categorie/druppelslangen')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
        Http::assertNothingSent();
    }

    public function test_with_the_switch_on_a_failure_hands_the_page_to_the_old_storefront(): void
    {
        app(Settings::class)->set('shopVueBrowse', true);
        Http::fake([
            'storefront.test:8081/*' => Http::response(self::MODEL, 200, ['X-Shop-View-Model' => '1']),
            'ssr.test:13714/*' => Http::response(['error' => 'kapot'], 500),
        ]);
        $this->getRaw('/groep/beregening/')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');

        Http::fake(fn () => throw new ConnectionException('weg'));
        $this->getRaw('/groep/beregening/')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
    }

    public function test_other_methods_and_addresses_go_to_the_old_storefront(): void
    {
        app(Settings::class)->set('shopVueBrowse', true);
        Http::fake();

        $this->post('/categorie/druppelslangen/')->assertHeader('X-Accel-Redirect', '@old_shop');
        $this->getRaw('/groep/')->assertHeader('X-Accel-Redirect', '@old_shop');
        $this->getRaw('/categorie/a%20b/')->assertHeader('X-Accel-Redirect', '@old_shop');
        $this->getRaw('/categorie/a/b/')->assertHeader('X-Accel-Redirect', '@old_shop');
        Http::assertNothingSent();
    }
}
