<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * The shop answers every address itself (Melding: TAK-0183): old app addresses are redirected, a page address
 * without slash goes to the address with slash, an address of a page that does not exist gets the shop's 404 page,
 * and the default legal pages and the planner sign-up page are built here. The old storefront is never asked (its
 * fake fails the test). The public /api/health is gone: that address is the secured health API (Melding: TAK-0314).
 */
final class ShopFallbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::store('file')->flush();
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        Http::fake([
            'ssr.test:13714/*' => fn (ClientRequest $request) => Http::response([
                'head' => ['<title>x</title>'],
                'body' => '<body>'.json_encode(['root' => data_get($request->data(), 'props.model.root'), 'head' => data_get($request->data(), 'props.model.head'), 'page' => data_get($request->data(), 'props.model.page')]).'</body>',
            ]),
        ]);
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true]);
    }

    protected function tearDown(): void
    {
        Cache::store('file')->flush();
        parent::tearDown();
    }

    /**
     * A request as nginx passes it: raw URI, optional extra server parameters.
     *
     * @param  array<string, string>  $server
     * @return TestResponse<Response>
     */
    private function send(string $method, string $uri, array $server = []): TestResponse
    {
        $query = (string) parse_url($uri, PHP_URL_QUERY);
        parse_str($query, $parameters);

        return TestResponse::fromBaseResponse($this->app->handle(new Request($parameters, [], [], [], [], [
            'REQUEST_METHOD' => $method, 'REQUEST_URI' => $uri, 'QUERY_STRING' => $query, 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost',
            'REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => 'Mozilla/5.0', ...$server,
        ])));
    }

    /**
     * An address handed over by nginx's catch-all.
     *
     * @return TestResponse<Response>
     */
    private function fallback(string $original, string $method = 'GET'): TestResponse
    {
        return $this->send($method, '/__shop-fallback', ['SHOP_ORIGINAL_URI' => $original]);
    }

    /**
     * The drawn model parts.
     *
     * @param  TestResponse<Response>  $response
     * @return array<string, mixed>
     */
    private static function drawn(TestResponse $response): array
    {
        $drawn = json_decode(Str::between((string) $response->getContent(), '<body>', '</body>'), true);
        self::assertIsArray($drawn);

        /** @var array<string, mixed> $drawn */
        return $drawn;
    }

    public function test_old_app_addresses_are_redirected_as_the_old_app_did(): void
    {
        $this->fallback('/winkel/product/x/?a=1')->assertStatus(301)->assertHeader('Location', '../../../product/x/?a=1');
        $this->fallback('/winkel')->assertStatus(301)->assertHeader('Location', './');
        $this->fallback('/admin')->assertStatus(302)->assertHeader('Location', 'app/beheer/');
        $this->fallback('/admin/users/')->assertStatus(302)->assertHeader('Location', '../../app/beheer/users/');
        $this->fallback('/login?org=x')->assertStatus(302)->assertHeader('Location', 'app/login?org=x');
        $this->fallback('/offertes/')->assertStatus(302)->assertHeader('Location', '../app/offertes/');
        $this->fallback('/manifest.json')->assertStatus(302)->assertHeader('Location', 'app/manifest.json');
    }

    public function test_the_old_service_worker_address_retires_itself(): void
    {
        $response = $this->fallback('/sw.js')->assertOk();
        $this->assertStringContainsString('self.registration.unregister()', (string) $response->getContent());
        $this->assertStringStartsWith('application/javascript', (string) $response->headers->get('Content-Type'));
    }

    public function test_a_page_address_without_slash_goes_to_the_address_with_slash(): void
    {
        $this->fallback('/kennisbank/tips?q=water')->assertStatus(302)->assertHeader('Location', 'tips/?q=water');
        $this->fallback('/inloggen?next=x')->assertStatus(302)->assertHeader('Location', 'inloggen/');
        $this->fallback('/contact?verstuurd=1&x=2')->assertStatus(302)->assertHeader('Location', 'contact/?verstuurd=1');
        $this->fallback('/afrekenen')->assertStatus(302)->assertHeader('Location', 'afrekenen/');
        $this->fallback('/planner?account=1')->assertStatus(302)->assertHeader('Location', 'planner/');
        $this->send('GET', '/product/sproeier?pak=1')->assertStatus(302)->assertHeader('Location', 'sproeier/?pak=1');
        $this->send('GET', '/beregening')->assertStatus(302)->assertHeader('Location', 'beregening/');
        $this->send('GET', '/beregening/rhenen')->assertStatus(302)->assertHeader('Location', 'rhenen/');
        // Without a published place the address still goes to the planner, as before; an unknown place is a 404.
        $this->send('GET', '/beregening/')->assertStatus(302)->assertHeader('Location', '../app/beregening/');
        $this->send('GET', '/beregening/rhenen/')->assertNotFound();
        // An old link to a plan still opens the planner.
        $this->send('GET', '/beregening/?plan=1')->assertStatus(302)->assertHeader('Location', '../app/beregening/?plan=1');
        $this->send('GET', '/groep/beregening')->assertStatus(302)->assertHeader('Location', 'beregening/');
        // A segment that looks like an address of its own stays below the shop (Melding: TAK-0392).
        $this->fallback('/product/http:example.org')->assertStatus(302)->assertHeader('Location', './http:example.org/');
        $this->fallback('/bestelling/https:example.org')->assertStatus(302)->assertHeader('Location', './https:example.org/');
        // Another method gets no redirect but the 404 page.
        $this->fallback('/kennisbank', 'POST')->assertStatus(404);
    }

    public function test_an_unknown_address_gets_the_shops_404_page_with_links_back_to_the_root(): void
    {
        $response = $this->fallback('/bestaat/niet/')->assertStatus(404);
        $drawn = self::drawn($response);
        $this->assertSame('../../', $drawn['root']);
        $this->assertSame(['kind' => 'not-found', 'home' => '../../'], $drawn['page']);
        $this->assertSame('noindex', $response->headers->get('X-Robots-Tag'));

        $this->assertSame('./', data_get(self::drawn($this->fallback('/bestaat-niet')->assertStatus(404)), 'page.home'));
        $this->assertSame('../../', data_get(self::drawn($this->send('GET', '/product/bestaat-niet/')->assertStatus(404)), 'page.home'));
        $this->assertSame('../../', data_get(self::drawn($this->send('GET', '/kennisbank/onbekend/')->assertStatus(404)), 'page.home'));
        $this->assertSame('../../', data_get(self::drawn($this->send('GET', '/groep/bestaat-niet/')->assertStatus(404)), 'page.home'));
    }

    public function test_a_default_legal_page_is_built_here(): void
    {
        $response = $this->send('GET', '/pagina/privacyverklaring/')->assertOk();
        $drawn = self::drawn($response);
        $this->assertIsArray($drawn['page']);
        $this->assertSame('Privacyverklaring', $drawn['page']['title']);
        $this->assertStringContainsString('cookieverklaring', (string) json_encode($drawn['page']['blocks']));
        $this->send('GET', '/pagina/cookieverklaring/')->assertOk();
    }

    public function test_the_planner_link_is_built_here(): void
    {
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'webshop-planner' => true]);
        $this->send('GET', '/planner/')->assertStatus(302)->assertHeader('Location', '../app/beregening/?tekenen');
        $response = $this->send('GET', '/planner/?account=1')->assertOk();
        $page = self::drawn($response)['page'];
        $this->assertIsArray($page);
        $this->assertSame('planner', $page['kind']);
        $this->assertSame('Naar de planner', $page['heading']);
        $this->assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }
}
