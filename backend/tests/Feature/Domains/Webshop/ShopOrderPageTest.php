<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * The checkout and order pages in Vue with Inertia SSR (ADR 0154, Melding: TAK-0179). The test addresses always draw
 * the new page; the real addresses /afrekenen/ and /bestelling/<id>/ while `shopVueCheckout` is on (the default).
 * The forms (POST /afrekenen/, POST /bestelling/<id>/account/) are handed on to the storefront with their body; they
 * are never handed back to nginx, so a failure is a short error page instead of a second submit.
 */
final class ShopOrderPageTest extends TestCase
{
    use RefreshDatabase;

    /** The view model the storefront returns for a page (its content does not matter here). */
    private const MODEL = ['root' => '../', 'page' => ['kind' => 'checkout']];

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
        config(['services.storefront.url' => 'http://storefront.test:8081', 'inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
    }

    /**
     * Fakes a storefront that answers a view model with the given status and an SSR server that draws it.
     */
    private function fakeStorefront(int $status = 200): void
    {
        Http::fake([
            'storefront.test:8081/*' => Http::response(self::MODEL, $status, ['X-Shop-View-Model' => '1', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex', 'Set-Cookie' => 'aquatech_gezien=1; Path=/']),
            'ssr.test:13714/*' => Http::response(['head' => ['<title>Afrekenen</title>'], 'body' => '<body></body>']),
        ]);
    }

    public function test_the_switch_is_on_by_default(): void
    {
        $this->assertTrue(app(Settings::class)->get('shopVueCheckout'));
    }

    public function test_the_test_addresses_draw_the_page_from_the_view_model(): void
    {
        $this->fakeStorefront();

        $this->sendRaw('GET', '/test/afrekenen/?gast=1')->assertOk();
        $this->sendRaw('GET', '/test/bestelling/'.self::ORDER.'/?bedankt=1')->assertOk();

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/afrekenen/?gast=1' && $request->header('X-Shop-Test') === ['1']);
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/bestelling/'.self::ORDER.'/?bedankt=1');
        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['component'] === 'Shop/OrderPage' && $request['props'] === ['model' => self::MODEL, 'rootPrefix' => '../']);
    }

    public function test_the_test_address_falls_back_to_the_real_page_when_drawing_fails(): void
    {
        Http::fake(fn () => throw new ConnectionException('weg'));

        $this->sendRaw('GET', '/test/afrekenen/?gast=1')->assertRedirect('/afrekenen/?gast=1');
    }

    public function test_with_the_switch_on_the_pages_are_drawn_with_the_visitors_cookie_passed_on(): void
    {
        $this->fakeStorefront();

        $response = $this->sendRaw('GET', '/afrekenen/', '', ['Cookie' => 'aquatech_winkelwagen=abc']);
        $response->assertOk()->assertHeaderMissing('X-Accel-Redirect')->assertHeader('X-Robots-Tag', 'noindex');
        $this->assertStringContainsString('aquatech_gezien=1', (string) $response->headers->get('Set-Cookie'));
        $this->sendRaw('GET', '/bestelling/'.self::ORDER.'/')->assertOk();

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/afrekenen/' && $request->header('Cookie') === ['aquatech_winkelwagen=abc'] && $request->header('X-Shop-Test') === []);
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/bestelling/'.self::ORDER.'/');
        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['props'] === ['model' => self::MODEL, 'rootPrefix' => '']);
    }

    public function test_the_switch_off_hands_the_pages_to_the_old_storefront(): void
    {
        app(Settings::class)->set('shopVueCheckout', false);
        Http::fake();

        foreach (['/afrekenen/', '/bestelling/'.self::ORDER.'/'] as $uri) {
            $response = $this->sendRaw('GET', $uri);
            $response->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop')->assertHeader('X-Robots-Tag', 'noindex');
            $this->assertSame('', $response->getContent());
        }
        Http::assertNothingSent();
    }

    public function test_a_failure_of_the_page_hands_it_to_the_old_storefront(): void
    {
        Http::fake([
            'storefront.test:8081/*' => Http::response(self::MODEL, 200, ['X-Shop-View-Model' => '1']),
            'ssr.test:13714/*' => Http::response(['error' => 'kapot'], 500),
        ]);
        $this->sendRaw('GET', '/afrekenen/')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');

        Http::fake(fn () => throw new ConnectionException('weg'));
        $this->sendRaw('GET', '/bestelling/'.self::ORDER.'/')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
    }

    public function test_an_unreachable_storefront_never_logs_a_guests_access_token(): void
    {
        Log::shouldReceive('warning')->once()->withArgs(fn (string $message, array $context): bool => ! str_contains((string) json_encode($context), 'geheim-token-123'));
        Http::fake(fn () => throw new ConnectionException('cURL error 7: Failed to connect for http://storefront.test:8081/__shop-vm/bestelling/'.self::ORDER.'/?k=geheim-token-123 after 3 ms'));

        $this->sendRaw('GET', '/bestelling/'.self::ORDER.'/?k=geheim-token-123')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
    }

    public function test_addresses_without_slash_and_the_other_order_addresses_go_to_the_old_storefront(): void
    {
        Http::fake();

        foreach (['/afrekenen', '/bestelling/'.self::ORDER, '/bestelling/'.self::ORDER.'/onbekend/', '/afrekenen/iets/'] as $uri) {
            $this->sendRaw('GET', $uri)->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
        }
        $this->sendRaw('POST', '/bestelling/'.self::ORDER.'/betalen/', 'x=1')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
        Http::assertNothingSent();
    }

    public function test_the_checkout_form_goes_to_the_storefront_with_its_body_and_headers(): void
    {
        $this->fakeStorefront(400);
        $body = 'name=Jan+de+Vries&email=jan%40example.test&shippingMethod=dpd&captchaToken=abc';

        $response = $this->sendRaw('POST', '/afrekenen/?gast=1', $body, ['Content-Type' => 'application/x-www-form-urlencoded', 'Cookie' => 'aquatech_winkelwagen=abc', 'Sec-Fetch-Site' => 'same-origin', 'Origin' => 'https://localhost', 'Referer' => 'https://localhost/afrekenen/']);

        // A form shown again after an error keeps the storefront's status, is drawn with Vue and is never cached.
        $response->assertStatus(400)->assertHeader('Cache-Control', 'no-store, private')->assertHeaderMissing('ETag')->assertHeaderMissing('X-Accel-Redirect');
        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'POST'
            && $request->url() === 'http://storefront.test:8081/__shop-vm/afrekenen/?gast=1'
            && $request->body() === $body
            && $request->header('Content-Type') === ['application/x-www-form-urlencoded']
            && $request->header('X-Shop-View-Model') === ['1']
            && $request->header('Cookie') === ['aquatech_winkelwagen=abc']
            && $request->header('Sec-Fetch-Site') === ['same-origin']
            && $request->header('Origin') === ['https://localhost']
            && $request->header('Referer') === ['https://localhost/afrekenen/']);
        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['component'] === 'Shop/OrderPage');
    }

    public function test_the_storefronts_answer_to_a_form_passes_through_unchanged(): void
    {
        Http::fake(['storefront.test:8081/*' => Http::response('', 303, ['Location' => '../bestelling/'.self::ORDER.'/?bedankt=1', 'Set-Cookie' => ['aquatech_winkelwagen=; Path=/; Max-Age=0', 'aquatech_gastbestelling=x; Path=/']])]);

        $response = $this->sendRaw('POST', '/afrekenen/', 'a=1', ['Content-Type' => 'application/x-www-form-urlencoded']);

        $response->assertStatus(303)->assertHeader('Location', '../bestelling/'.self::ORDER.'/?bedankt=1');
        $cookies = $response->headers->all('set-cookie');
        $this->assertCount(2, $cookies);
        $this->assertStringContainsString('aquatech_gastbestelling=x', implode("\n", $cookies));
        Http::assertSentCount(1);
    }

    public function test_with_the_switch_off_a_form_still_goes_to_the_storefront_for_its_old_page(): void
    {
        app(Settings::class)->set('shopVueCheckout', false);
        Http::fake(['storefront.test:8081/*' => Http::response('<!doctype html><p>oud</p>', 400, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store'])]);

        $response = $this->sendRaw('POST', '/afrekenen/', 'a=1', ['Content-Type' => 'application/x-www-form-urlencoded']);

        $response->assertStatus(400)->assertHeaderMissing('X-Accel-Redirect');
        $this->assertSame('<!doctype html><p>oud</p>', $response->getContent());
        Http::assertSent(fn (ClientRequest $request): bool => $request->header('X-Shop-View-Model') === ['html'] && $request->body() === 'a=1');
    }

    public function test_the_account_form_after_an_order_goes_to_the_storefront(): void
    {
        Http::fake(['storefront.test:8081/*' => Http::response('', 303, ['Location' => './?account=1'])]);

        $this->sendRaw('POST', '/bestelling/'.self::ORDER.'/account/', 'password=Tuin-Plan-2026%21', ['Content-Type' => 'application/x-www-form-urlencoded'])
            ->assertStatus(303)->assertHeader('Location', './?account=1');
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/bestelling/'.self::ORDER.'/account/' && $request->body() === 'password=Tuin-Plan-2026%21');
    }

    public function test_the_return_forms_and_the_packing_slip_upload_go_to_the_storefront_unchanged(): void
    {
        Http::fake([
            'storefront.test:8081/__shop-vm/bestelling/*/pakbon/' => Http::response(['ok' => true, 'pages' => 1], 200, ['Cache-Control' => 'no-store']),
            'storefront.test:8081/*' => Http::response('', 303, ['Location' => './']),
        ]);
        $pdf = "%PDF-1.7\n\x00\xff binary \r\n%%EOF";

        $this->sendRaw('POST', '/bestelling/'.self::ORDER.'/retour', 'qty%3ABUS=1&reason=defect', ['Content-Type' => 'application/x-www-form-urlencoded'])
            ->assertStatus(303)->assertHeader('Location', './');
        $this->sendRaw('POST', '/bestelling/'.self::ORDER.'/retour/'.self::ORDER.'/intrekken', '', ['Content-Type' => 'application/x-www-form-urlencoded'])
            ->assertStatus(303)->assertHeader('Location', './');
        $upload = $this->sendRaw('POST', '/bestelling/'.self::ORDER.'/pakbon', $pdf, ['Content-Type' => 'application/pdf', 'Cookie' => 'aquatech_sessie=abc']);

        // The storefront's JSON answer to the upload comes back as it is (the page script reads it), never drawn as a page.
        $upload->assertStatus(200)->assertExactJson(['ok' => true, 'pages' => 1])->assertHeader('Cache-Control', 'no-store, private');
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/bestelling/'.self::ORDER.'/retour/' && $request->body() === 'qty%3ABUS=1&reason=defect');
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/bestelling/'.self::ORDER.'/retour/'.self::ORDER.'/intrekken/');
        // The PDF goes on byte for byte (the storefront rebuilds it before storing).
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/bestelling/'.self::ORDER.'/pakbon/'
            && $request->body() === $pdf && $request->header('Content-Type') === ['application/pdf'] && $request->header('Cookie') === ['aquatech_sessie=abc']);
        Http::assertNotSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/'));
    }

    public function test_the_payment_redirect_and_the_invoice_pdf_come_from_the_storefront_as_they_are(): void
    {
        Http::fake([
            'storefront.test:8081/__shop-vm/bestelling/*/betalen/*' => Http::response('', 302, ['Location' => 'https://www.mollie.com/checkout/test', 'Cache-Control' => 'no-store']),
            'storefront.test:8081/__shop-vm/bestelling/*/factuur.pdf/' => Http::response("%PDF-1.7\n\x00\xff", 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="F2026-0001.pdf"']),
        ]);

        $this->sendRaw('GET', '/bestelling/'.self::ORDER.'/betalen/?k=x', '', ['Cookie' => 'aquatech_gastbestelling=abc'])
            ->assertStatus(302)->assertHeader('Location', 'https://www.mollie.com/checkout/test')->assertHeaderMissing('X-Accel-Redirect');
        $pdf = $this->sendRaw('GET', '/bestelling/'.self::ORDER.'/factuur.pdf');

        $pdf->assertStatus(200)->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition', 'attachment; filename="F2026-0001.pdf"');
        $this->assertSame("%PDF-1.7\n\x00\xff", $pdf->getContent());
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/bestelling/'.self::ORDER.'/betalen/?k=x' && $request->header('Cookie') === ['aquatech_gastbestelling=abc']);
        Http::assertNotSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/'));
    }

    public function test_an_unreachable_storefront_on_the_payment_redirect_is_an_error_page_and_never_a_second_visit(): void
    {
        Http::fake(fn () => throw new ConnectionException('weg'));

        $visit = $this->sendRaw('GET', '/bestelling/'.self::ORDER.'/betalen/')->assertStatus(502)->assertHeaderMissing('X-Accel-Redirect');
        $this->assertStringNotContainsString('twee keer', (string) $visit->getContent());
    }

    public function test_a_failed_form_is_an_error_page_and_never_a_hand_over(): void
    {
        Http::fake(fn () => throw new ConnectionException('weg'));
        $response = $this->sendRaw('POST', '/afrekenen/', 'a=1', ['Content-Type' => 'application/x-www-form-urlencoded']);
        $response->assertStatus(502)->assertHeaderMissing('X-Accel-Redirect')->assertHeader('X-Robots-Tag', 'noindex');
        $this->assertStringContainsString('Mijn bestellingen', (string) $response->getContent());
        Http::assertSentCount(0);
    }

    public function test_a_form_whose_re_render_cannot_be_drawn_is_an_error_page_and_not_sent_again(): void
    {
        Http::fake([
            'storefront.test:8081/*' => Http::response(self::MODEL, 400, ['X-Shop-View-Model' => '1']),
            'ssr.test:13714/*' => Http::response(['error' => 'kapot'], 500),
        ]);
        $this->sendRaw('POST', '/afrekenen/', 'a=1', ['Content-Type' => 'application/x-www-form-urlencoded'])->assertStatus(502)->assertHeaderMissing('X-Accel-Redirect');
        $this->assertCount(1, Http::recorded(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://storefront.test:8081/')));
    }

    public function test_other_methods_on_the_form_addresses_go_to_the_old_storefront(): void
    {
        Http::fake();

        $this->sendRaw('PUT', '/afrekenen/', 'a=1')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
        $this->sendRaw('GET', '/bestelling/'.self::ORDER.'/account/')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
        Http::assertNothingSent();
    }

    public function test_the_planner_sign_up_page_is_an_account_page_with_the_account_switch(): void
    {
        $this->fakeStorefront();

        $this->sendRaw('GET', '/planner/?account=1')->assertOk()->assertHeaderMissing('X-Accel-Redirect');
        $this->sendRaw('GET', '/test/planner/?account=1')->assertOk();

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/planner/?account=1' && $request->header('X-Shop-Test') === []);
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/planner/?account=1' && $request->header('X-Shop-Test') === ['1']);
        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['component'] === 'Shop/AccountPage' && $request['props'] === ['model' => self::MODEL, 'rootPrefix' => '']);
        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['component'] === 'Shop/AccountPage' && $request['props'] === ['model' => self::MODEL, 'rootPrefix' => '../']);
    }

    public function test_the_planner_follows_the_account_switch_and_its_form_goes_to_the_storefront(): void
    {
        app(Settings::class)->set('shopVueAccount', false);
        Http::fake(['storefront.test:8081/*' => Http::response('', 303, ['Location' => '../app/beregening/'])]);

        $this->sendRaw('GET', '/planner/?account=1')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
        $this->sendRaw('GET', '/planner')->assertStatus(503)->assertHeader('X-Accel-Redirect', '@old_shop');
        $this->sendRaw('POST', '/planner/', 'displayName=Jan&email=jan%40example.test', ['Content-Type' => 'application/x-www-form-urlencoded'])
            ->assertStatus(303)->assertHeader('Location', '../app/beregening/');
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/planner/' && $request->header('X-Shop-View-Model') === ['html'] && $request->body() === 'displayName=Jan&email=jan%40example.test');
        Http::assertSentCount(1);
    }
}
