<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Klanten\Customer;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * The contact page in Vue with Inertia SSR (ADR 0154, Melding: TAK-0171). The test address /test/contact/ always draws the new page;
 * the real address /contact/ only while `shopVueContact` is on,
 * otherwise (and on any failure) the old storefront answers the same request via X-Accel-Redirect.
 *
 * Since Melding TAK-0183 this app builds the view model itself; with the emergency switch `shopPhpModels` off, or for a
 * preview, the storefront's model is used as before (the tests of that path turn the switch off).
 */
final class ShopContactPageTest extends TestCase
{
    use AnswersWithoutOldShop, RefreshDatabase;

    /** The view model the storefront returns for a page (its content does not matter here). */
    private const MODEL = ['root' => '../', 'page' => ['kind' => 'contact']];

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
        // The storefront path; the tests of the model built here turn it back on.
        app(Settings::class)->set('shopPhpModels', false);
        // The main categories are file-cached for 30 s: another test file must not leave its menu here.
        Cache::store('file')->flush();
    }

    /**
     * Fakes only the SSR server: the page model comes from this app.
     */
    private function fakeSsr(): void
    {
        Http::fake(['ssr.test:13714/*' => Http::response(['head' => ['<title>Contact</title>'], 'body' => '<body></body>'])]);
    }

    /**
     * The model the SSR server was asked to draw.
     *
     * @return array<string, mixed>
     */
    private static function drawnModel(): array
    {
        $model = null;
        Http::assertSent(function (ClientRequest $request) use (&$model): bool {
            $model = data_get($request->data(), 'props.model');

            return str_starts_with($request->url(), 'http://ssr.test:13714/render');
        });
        self::assertIsArray($model);

        /** @var array<string, mixed> $model */
        return $model;
    }

    public function test_the_page_model_is_built_here_without_asking_the_storefront(): void
    {
        app(Settings::class)->set('shopPhpModels', true);
        app(Settings::class)->set('shopVueContact', true);
        $this->fakeSsr();

        $response = $this->getRaw('/contact/?verstuurd=1');

        $response->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Robots-Tag', 'noindex')
            ->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith("default-src 'none'; script-src 'self'", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('model;dur=', (string) $response->headers->get('Server-Timing'));
        Http::assertNotSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://storefront.test:8081'));
        $model = self::drawnModel();
        $this->assertSame('contact', data_get($model, 'page.kind'));
        $this->assertTrue(data_get($model, 'page.sent'));
        $this->assertTrue(data_get($model, 'page.formOn'));
        $this->assertIsInt(data_get($model, 'page.openedAt'));
        $this->assertSame('Contact – Aquatechshop.nl', data_get($model, 'head.title'));
        $this->assertTrue(data_get($model, 'head.noindex'));
        $this->assertFalse(data_get($model, 'layout.shop.business'));
        $this->assertFalse(data_get($model, 'layout.shop.staff'));
        $this->assertSame([], data_get($model, 'layout.groups'), 'no articles, so no main categories in the menu');
    }

    public function test_the_test_address_builds_the_model_here_with_one_step_up(): void
    {
        app(Settings::class)->set('shopPhpModels', true);
        $this->fakeSsr();

        $this->getRaw('/test/contact/')->assertOk();

        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && data_get($request->data(), 'props.rootPrefix') === '../' && $request['component'] === 'Shop/ContactPage');
        Http::assertNotSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://storefront.test:8081'));
    }

    public function test_a_business_customer_gets_a_personal_page_with_prices_excluding_vat(): void
    {
        app(Settings::class)->set('shopPhpModels', true);
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true]);
        $user = User::factory()->withRole('klant')->create(['email' => 'zakelijk@example.nl']);
        $customer = new Customer;
        $customer->forceFill(['name' => 'Tuin BV', 'email' => 'zakelijk@example.nl', 'user_id' => $user->id, 'customer_group' => Customer::BUSINESS, 'wholesale' => true])->save();
        $session = app(ShopSessions::class)->start($user);
        $this->fakeSsr();

        $request = new Request([], [], [], [], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/contact/', 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'HTTP_COOKIE' => 'aquatech_shopsessie='.$session.'; aquatech_shop_btw=incl']);
        $response = TestResponse::fromBaseResponse($this->app->handle($request));

        $response->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $model = self::drawnModel();
        $this->assertTrue(data_get($model, 'layout.shop.business'));
        $this->assertTrue(data_get($model, 'layout.shop.wholesale'));
        $this->assertTrue(data_get($model, 'layout.shop.ordering'));
        // The visitor's own VAT choice wins over the business default.
        $this->assertFalse(data_get($model, 'layout.shop.exclVat'));
        $this->assertFalse(data_get($model, 'layout.shop.staff'));
    }

    public function test_a_shop_session_of_another_kind_of_account_is_not_a_customer_and_shows_the_beheer_button(): void
    {
        app(Settings::class)->set('shopPhpModels', true);
        $staff = User::factory()->withRole('installateur')->create();
        $session = app(ShopSessions::class)->start($staff);
        $this->fakeSsr();

        $request = new Request([], [], [], [], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/contact/', 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'HTTP_COOKIE' => 'aquatech_shopsessie='.$session]);
        TestResponse::fromBaseResponse($this->app->handle($request))->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        $model = self::drawnModel();
        $this->assertTrue(data_get($model, 'layout.shop.staff'));
        $this->assertFalse(data_get($model, 'layout.shop.business'));
    }

    public function test_a_preview_keeps_the_storefront_model(): void
    {
        app(Settings::class)->set('shopPhpModels', true);
        $this->fakeStorefront();

        $this->getRaw('/contact/?voorbeeld=1')->assertOk();

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/contact/?voorbeeld=1');
    }

    public function test_when_drawing_the_model_built_here_fails_a_short_503_answers_never_the_old_page(): void
    {
        app(Settings::class)->set('shopPhpModels', true);
        Http::fake(['ssr.test:13714/*' => Http::response(['error' => 'kapot'], 500)]);

        self::answeredHere($this->getRaw('/contact/'), 503)->assertHeader('Retry-After', '60')->assertHeader('X-Robots-Tag', 'noindex');
        $this->getRaw('/test/contact/')->assertRedirect('/contact/');
    }

    /**
     * Fakes a storefront that answers a view model and an SSR server that draws it.
     */
    private function fakeStorefront(): void
    {
        Http::fake([
            'storefront.test:8081/*' => Http::response(self::MODEL, 200, ['X-Shop-View-Model' => '1', 'Cache-Control' => 'private, no-cache', 'Set-Cookie' => 'aquatech_gezien=1; Path=/']),
            'ssr.test:13714/*' => Http::response(['head' => ['<title>Pagina</title>'], 'body' => '<body></body>']),
        ]);
    }

    public function test_the_test_address_draws_the_page_from_the_view_model(): void
    {
        $this->fakeStorefront();

        $this->getRaw('/test/contact/?x=1')->assertOk();

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/contact/?x=1');
        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['component'] === 'Shop/ContactPage' && $request['props'] === ['model' => self::MODEL, 'rootPrefix' => '../']);
    }

    public function test_the_test_address_falls_back_to_the_old_page_when_drawing_fails(): void
    {
        Http::fake(fn () => throw new ConnectionException('weg'));

        $this->getRaw('/test/contact/?verstuurd=1')->assertRedirect('/contact/?verstuurd=1');
    }

    public function test_the_switch_is_off_and_hands_the_page_to_the_old_storefront(): void
    {
        app(Settings::class)->set('shopVueContact', false);
        Http::fake();

        $response = $this->getRaw('/contact/');
        $response->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop')->assertHeader('X-Robots-Tag', 'noindex');
        $this->assertSame('', $response->getContent());
        Http::assertNothingSent();
    }

    public function test_with_the_switch_on_the_page_is_drawn_with_the_visitors_cookie_passed_on(): void
    {
        app(Settings::class)->set('shopVueContact', true);
        $this->fakeStorefront();

        $response = $this->getRaw('/contact/');

        $response->assertOk()->assertHeaderMissing('X-Accel-Redirect');
        $this->assertStringContainsString('aquatech_gezien=1', (string) $response->headers->get('Set-Cookie'));
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/contact/');
        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['props'] === ['model' => self::MODEL, 'rootPrefix' => '']);
    }

    public function test_the_storefronts_own_answers_pass_through_unchanged(): void
    {
        app(Settings::class)->set('shopVueContact', true);
        Http::fake(['storefront.test:8081/*' => Http::response('', 302, ['Location' => 'app/'])]);

        $this->getRaw('/contact/')->assertStatus(302)->assertHeader('Location', 'app/');
    }

    public function test_with_the_switch_on_a_failure_hands_the_page_to_the_old_storefront(): void
    {
        app(Settings::class)->set('shopVueContact', true);
        Http::fake([
            'storefront.test:8081/*' => Http::response(self::MODEL, 200, ['X-Shop-View-Model' => '1']),
            'ssr.test:13714/*' => Http::response(['error' => 'kapot'], 500),
        ]);
        $this->getRaw('/contact/')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');

        Http::fake(fn () => throw new ConnectionException('weg'));
        $this->getRaw('/contact/')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
    }

    public function test_an_address_without_trailing_slash_and_deeper_paths_are_answered_here(): void
    {
        app(Settings::class)->set('shopVueContact', true);
        $this->withoutOldShop();

        self::answeredHere($this->getRaw('/contact?verstuurd=1'), 302)->assertHeader('Location', 'contact/?verstuurd=1');
        // The form itself is Laravel's (Melding: TAK-0184): a POST never goes to the old storefront.
        $this->post('/contact/')->assertHeaderMissing('X-Accel-Redirect');
        self::answeredHere($this->getRaw('/contact/extra/'), 404);
    }
}
