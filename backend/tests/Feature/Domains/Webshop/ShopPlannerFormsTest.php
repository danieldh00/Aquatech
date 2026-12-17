<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Klanten\Customer;
use App\Domains\Settings\Settings;
use App\Domains\Settings\Spam\CaptchaSettings;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\StockAvailability;
use App\Domains\Webshop\Storefront\Forms\ShopFormInput;
use App\Domains\Webshop\Storefront\Forms\ShopFormPages;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * The planner forms of the shop that moved from the old storefront to Laravel (Melding: TAK-0181): the sign-up form of
 * /planner/ and "Alles in winkelwagen" from the planner (/winkelwagen/planner/). Each case is the outcome of the old
 * handler in hub/backend/src/webshop/storefront.js: the same statuses, redirects, messages and cookies.
 */
final class ShopPlannerFormsTest extends TestCase
{
    use RefreshDatabase, WebshopTestHelpers;

    private const string PASSWORD = 'Tuin-Plan-2026!';

    /** The layout view model the storefront returns (its content does not matter here). */
    private const MODEL = ['root' => '../', 'shop' => ['captcha' => '6LoudeSleutelVanDeOudeAppAAAAAAAAAAAAAAA'], 'head' => ['title' => 'x – Aquatechshop.nl', 'description' => 'x', 'noindex' => true, 'seo' => null], 'scripts' => [], 'page' => ['kind' => 'verify']];

    /** A valid reCAPTCHA site key for the new stack's captcha setting. */
    private const SITE_KEY = '6LnieuweSleutelVanDeNieuweStackAAAAAAAAA';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        config(['services.storefront.url' => 'http://storefront.test:8081', 'inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        Mail::fake();
        Http::fake([
            'api.pwnedpasswords.com/*' => Http::response('', 200),
            'www.google.com/recaptcha/*' => fn (ClientRequest $request) => Http::response(['success' => $request->data()['response'] === 'goed', 'action' => 'planner_signup', 'score' => 0.9]),
            'storefront.test:8081/*' => Http::response(self::MODEL, 200, ['X-Shop-View-Model' => '1', 'Cache-Control' => 'no-store', 'Content-Security-Policy' => "default-src 'self'; script-src 'self'"]),
            'ssr.test:13714/*' => fn (ClientRequest $request) => Http::response([
                'head' => ['<title>'.Arr::string($request->data(), 'props.model.head.title').'</title>'],
                'body' => '<body>'.json_encode(['captcha' => data_get($request->data(), 'props.model.shop.captcha'), 'page' => data_get($request->data(), 'props.model.page')]).'</body>',
            ]),
        ]);
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'webshop-planner' => true]);
        $this->shopArticle('UD.KBI.20.12', 250);
        $this->shopArticle('PIJP-32', 1000, ['unit' => 'm']);
        $this->shopArticle('RUIM', 500, [], ['pack_size' => 10, 'min_qty' => 20]);
    }

    /**
     * A form as nginx passes it: raw URI, the body as sent, cookies as one header.
     *
     * @param  list<string>  $cookies
     * @param  array<string, string>  $server
     * @return TestResponse<Response>
     */
    private function send(string $uri, string $body, array $cookies = [], array $server = []): TestResponse
    {
        $server = [
            'REQUEST_METHOD' => 'POST', 'REQUEST_URI' => $uri, 'QUERY_STRING' => '',
            'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => '203.0.113.9',
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_SEC_FETCH_SITE' => 'same-origin',
            ...($cookies !== [] ? ['HTTP_COOKIE' => implode('; ', $cookies)] : []),
            ...$server,
        ];
        parse_str($body, $form);

        return TestResponse::fromBaseResponse($this->app->handle(new Request([], $form, [], [], [], $server, $body)));
    }

    /**
     * The sign-up form, filled in 5 seconds ago.
     *
     * @param  array<string, string>  $fields
     */
    private static function signup(array $fields = []): string
    {
        return http_build_query([
            'displayName' => 'Jan Tuin', 'email' => 'jan@tuin.example', 'password' => self::PASSWORD, 'website' => '',
            'opened' => (string) ((int) floor(microtime(true) * 1000) - 5000), ...$fields,
        ]);
    }

    /**
     * The cart in a Set-Cookie header, as [code, qty] pairs.
     *
     * @param  TestResponse<Response>  $response
     * @return list<array{0: string, 1: int}>
     */
    private static function cartOf(TestResponse $response): array
    {
        $header = (string) $response->headers->get('Set-Cookie');
        self::assertMatchesRegularExpression('/^aquatech_winkelwagen=[A-Za-z0-9_-]*;/', $header);
        $value = explode(';', substr($header, strlen('aquatech_winkelwagen=')))[0];
        $list = json_decode((string) base64_decode(strtr($value, '-_', '+/')), true);

        /** @var list<array{0: string, 1: int}> */
        return is_array($list) ? $list : [];
    }

    /**
     * The cart cookie for a request.
     *
     * @param  list<array{0: string, 1: int}>  $lines  Code and quantity per line.
     */
    private static function cartCookie(array $lines): string
    {
        return 'aquatech_winkelwagen='.rtrim(strtr(base64_encode((string) json_encode($lines)), '+/', '-_'), '=');
    }

    public function test_a_sign_up_without_confirmation_signs_in_and_goes_to_the_planner(): void
    {
        $response = $this->send('/planner/', self::signup())->assertStatus(303)->assertHeader('Location', '../app/beregening/');
        $cookie = (string) $response->headers->get('Set-Cookie');
        $this->assertMatchesRegularExpression('/^aquatech_shopsessie=sps_[A-Za-z0-9]{20,100};/', $cookie);
        $this->assertMatchesRegularExpression('/Max-Age=7776000;.*path=\/; httponly; samesite=lax$/i', $cookie);
        $this->assertSame('klant', User::query()->where('email', 'jan@tuin.example')->firstOrFail()->role?->key);
        $this->assertTrue(Customer::query()->where('email', 'jan@tuin.example')->exists());

        // Over https the cookie gets the __Host- name and Secure, as the storefront sets it.
        $secure = $this->send('/planner/', self::signup(['email' => 'piet@tuin.example']), [], ['HTTP_X_FORWARDED_PROTO' => 'https', 'REMOTE_ADDR' => '203.0.113.10']);
        $this->assertMatchesRegularExpression('/^__Host-aquatech_shopsessie=sps_\w+;.*secure/i', (string) $secure->headers->get('Set-Cookie'));
    }

    public function test_a_sign_up_error_shows_the_form_again_with_its_status_and_values(): void
    {
        $this->send('/planner/', self::signup())->assertStatus(303);
        // The same address again: 409 with the API's message, name and address kept (cut as the storefront cuts them).
        $taken = $this->send('/planner/', self::signup())->assertStatus(409)->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringContainsString('"kind":"planner"', (string) $taken->getContent());
        $this->assertStringContainsString('Er is al een account met dit e-mailadres', (string) $taken->getContent());
        $this->assertStringContainsString('"displayName":"Jan Tuin","email":"jan@tuin.example"', (string) $taken->getContent());
        $this->assertStringContainsString('<title>Planner – Aquatechshop.nl</title>', (string) $taken->getContent());
        // The layout is read with GET: the form (with its password) never goes to the storefront.
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/e-mail-bevestigen/' && $request->method() === 'GET' && $request->body() === '');
        Http::assertNotSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://storefront.test:8081/') && $request->method() !== 'GET');
        // Validation (a short password) gives 422 with the validation message.
        $short = $this->send('/planner/', self::signup(['email' => 'kort@tuin.example', 'password' => 'kort']), [], ['REMOTE_ADDR' => '203.0.113.11'])->assertStatus(422);
        $this->assertStringContainsString('"error":"Wachtwoord moet minstens 12 tekens lang zijn."', (string) $short->getContent());
        // Too fast (SpamGuard fill time): 422 too_fast message.
        $fast = $this->send('/planner/', self::signup(['email' => 'snel@tuin.example', 'opened' => (string) (int) floor(microtime(true) * 1000)]), [], ['REMOTE_ADDR' => '203.0.113.12'])->assertStatus(422);
        $this->assertStringContainsString('te snel verstuurd', (string) $fast->getContent());
    }

    public function test_the_honeypot_the_other_site_and_the_planner_module_are_refused_as_before(): void
    {
        $this->send('/planner/', self::signup(['website' => 'http://spam.example']))->assertStatus(303)->assertHeader('Location', '../');
        $this->assertFalse(User::query()->where('email', 'jan@tuin.example')->exists());
        $this->send('/planner/', self::signup(), [], ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertStatus(403)->assertSeeText('Verzoek van een andere site geweigerd.');
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'webshop-planner' => false]);
        $this->send('/planner/', self::signup())->assertNotFound();
    }

    public function test_with_confirmation_the_check_mail_page_follows_without_a_session(): void
    {
        $settings = app(Settings::class);
        $settings->set('shopPublicUrl', 'https://shop.test/');
        $settings->set('mailGraphTenantId', 'tuin.example');
        $settings->set('mailGraphClientId', '0193a1c2-7d4e-7f00-8a00-00000000c009');
        $settings->set('mailSender', 'winkel@example.nl');
        $settings->set('mailGraphSecret', 'geheim-van-graph');
        $response = $this->send('/planner/', self::signup())->assertOk();
        $this->assertNull($response->headers->get('Set-Cookie'));
        $this->assertStringContainsString('"kind":"check-mail","email":"jan@tuin.example","home":"..\/"', (string) $response->getContent());
        $this->assertStringContainsString('<title>Bevestig je e-mailadres – Aquatechshop.nl</title>', (string) $response->getContent());
    }

    public function test_the_captcha_follows_the_new_stack_on_the_page_and_in_the_check(): void
    {
        // Off in the new stack: the storefront's key is replaced by none, so the form never carries one nobody checks.
        $page = $this->send('/test/planner/', '', [], ['REQUEST_METHOD' => 'GET', 'QUERY_STRING' => 'account=1', 'REQUEST_URI' => '/test/planner/?account=1']);
        $this->assertStringContainsString('"captcha":""', (string) $page->getContent());

        app(CaptchaSettings::class)->save(['enabled' => true, 'provider' => 'recaptcha', 'site_key' => self::SITE_KEY, 'min_score' => 0.5, 'on_unreachable' => 'allow'], 'geheime-sleutel-van-de-captcha-0123');
        $page = $this->send('/test/planner/', '', [], ['REQUEST_METHOD' => 'GET', 'QUERY_STRING' => 'account=1', 'REQUEST_URI' => '/test/planner/?account=1']);
        $this->assertStringContainsString('"captcha":"'.self::SITE_KEY.'"', (string) $page->getContent());
        $this->assertStringContainsString('https://www.google.com/recaptcha/', (string) $page->headers->get('Content-Security-Policy'));

        $missing = $this->send('/planner/', self::signup())->assertStatus(400);
        $this->assertStringContainsString('De beveiligingscontrole is niet uitgevoerd.', (string) $missing->getContent());
        $this->send('/planner/', self::signup(['captchaToken' => 'fout']))->assertStatus(400)->assertSee('mislukt of verlopen');
        $this->send('/planner/', self::signup(['captchaToken' => 'goed']))->assertStatus(303)->assertHeader('Location', '../app/beregening/');

        // Turnstile: the shop pages only know reCAPTCHA, so the shop forms run without captcha (as with captcha off).
        app(CaptchaSettings::class)->save(['enabled' => true, 'provider' => 'turnstile', 'site_key' => '0x4AAAAAAAAAAAAAAAAAAAAA', 'min_score' => 0.5, 'on_unreachable' => 'allow'], 'geheime-sleutel-van-de-captcha-0123');
        $this->send('/planner/', self::signup(['email' => 'turn@tuin.example']), [], ['REMOTE_ADDR' => '203.0.113.20'])->assertStatus(303);
    }

    public function test_the_planned_material_replaces_the_cart_quantities_and_reports_what_did_not_fit(): void
    {
        $body = 'q%3AUD.KBI.20.12=3.2&u%3AUD.KBI.20.12=stuks&q%3APIJP-32=12.5&u%3APIJP-32=Meter&q%3ABESTAAT-NIET=1&q%3Apijp-32=4&q%3ALEEG=0';
        $response = $this->send('/winkelwagen/planner/', $body, [self::cartCookie([['UD.KBI.20.12', 7], ['ANDER', 1]])])
            ->assertStatus(303)->assertHeader('Location', '../?plan=2&niet=BESTAAT-NIET');
        // The dots in the code survive; the plan quantity (rounded up) replaces the 7; the pipe in metres stays metres.
        $this->assertSame([['UD.KBI.20.12', 4], ['ANDER', 1], ['PIJP-32', 13]], self::cartOf($response));
    }

    public function test_another_unit_is_left_out_and_wholesale_rounds_up_to_pack_and_minimum(): void
    {
        $this->send('/winkelwagen/planner/', 'q%3APIJP-32=10&u%3APIJP-32=rol')->assertStatus(303)->assertHeader('Location', '../?plan=0&eenheid=PIJP-32');
        // Without fields there is nothing to do: back to the cart.
        $this->send('/winkelwagen/planner/', 'x=1')->assertStatus(303)->assertHeader('Location', '../');
        // A guest gets no wholesale rounding.
        $this->assertSame([['RUIM', 3]], self::cartOf($this->send('/winkelwagen/planner/', 'q%3ARUIM=3')));
    }

    public function test_the_cart_form_needs_the_own_site_and_ordering_on(): void
    {
        $this->send('/winkelwagen/planner/', 'q%3APIJP-32=1', [], ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertStatus(403);
        $this->send('/winkelwagen/planner/', 'q%3APIJP-32=1', [], ['HTTP_ORIGIN' => 'https://evil.example', 'HTTP_SEC_FETCH_SITE' => ''])->assertStatus(403);
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => false, 'webshop-planner' => true]);
        $this->send('/winkelwagen/planner/', 'q%3APIJP-32=1')->assertNotFound();
        // The storefront's router-wide limit: 240 per visitor per minute.
        for ($i = 0; $i < ShopFormPages::VISITOR_MAX_PER_MINUTE; $i++) {
            RateLimiter::hit('shop-form:planner-cart:'.ShopFormInput::clientKey('203.0.113.52'), 60);
        }
        $this->send('/winkelwagen/planner/', 'q%3APIJP-32=1', [], ['REMOTE_ADDR' => '203.0.113.52'])->assertStatus(429)->assertJson(['error' => 'rate_limited']);
    }
}
