<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Klanten\Customer;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\StockAvailability;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * The account forms of the shop that moved from the old storefront to Laravel (Melding: TAK-0184): log in, register,
 * password forgotten and reset, e-mail confirmation, a new confirmation mail and the business request. Each case is the
 * outcome of the old handler in hub/backend/src/webshop/storefront.js (API mode): the same statuses, redirects, cookies,
 * messages and pages, with the shop account API answering as it did for the storefront.
 */
final class ShopAccountFormsTest extends TestCase
{
    use RefreshDatabase;

    private const string PASSWORD = 'Tuin-Plan-2026!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        Mail::fake();
        Http::fake([
            'api.pwnedpasswords.com/*' => Http::response('', 200),
            'ec.europa.eu/*' => Http::response(['valid' => true, 'name' => 'TUINBEDRIJF DE GROENE BV', 'address' => "Straat 1\n1234 AB Plaats"]),
            'ssr.test:13714/*' => fn (ClientRequest $request) => Http::response([
                'head' => ['<title>'.Arr::string($request->data(), 'props.model.head.title').'</title>'],
                'body' => '<body>'.json_encode(['script' => data_get($request->data(), 'props.model.scripts.page'), 'page' => data_get($request->data(), 'props.model.page')]).'</body>',
            ]),
        ]);
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'webshop-planner' => true]);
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
     * A form body, filled in 5 seconds ago.
     *
     * @param  array<string, string>  $fields
     */
    private static function form(array $fields): string
    {
        return http_build_query(['opened' => (string) ((int) floor(microtime(true) * 1000) - 5000), ...$fields]);
    }

    /** Registers Jan through the form and returns his shop session cookie. */
    private function signedUp(string $email = 'jan@tuin.example'): string
    {
        $response = $this->send('/registreren/', self::form(['displayName' => 'Jan Tuin', 'email' => $email, 'password' => self::PASSWORD, 'password2' => self::PASSWORD, 'website' => '']))->assertStatus(303);

        return explode(';', (string) $response->headers->get('Set-Cookie'))[0];
    }

    /** The mail and web address, so confirming the address is required (AV-02). */
    private static function withMail(): void
    {
        $settings = app(Settings::class);
        $settings->set('shopPublicUrl', 'https://shop.test/');
        $settings->set('mailGraphTenantId', 'tuin.example');
        $settings->set('mailGraphClientId', '0193a1c2-7d4e-7f00-8a00-00000000c009');
        $settings->set('mailSender', 'winkel@example.nl');
        $settings->set('mailGraphSecret', 'geheim-van-graph');
    }

    public function test_register_signs_in_and_goes_on_or_shows_the_form_again(): void
    {
        $cookie = $this->signedUp();
        $this->assertMatchesRegularExpression('/^aquatech_shopsessie=sps_[A-Za-z0-9]{20,100}$/', $cookie);
        $this->assertTrue(Customer::query()->where('email', 'jan@tuin.example')->exists());

        $this->send('/registreren/', self::form(['displayName' => 'Piet', 'email' => 'piet@tuin.example', 'password' => self::PASSWORD, 'password2' => self::PASSWORD, 'volgende' => 'afrekenen']), [], ['REMOTE_ADDR' => '203.0.113.10'])
            ->assertStatus(303)->assertHeader('Location', '../afrekenen/');

        $different = $this->send('/registreren/', self::form(['displayName' => 'Kees', 'email' => 'kees@tuin.example', 'password' => self::PASSWORD, 'password2' => 'anders', 'business' => 'on', 'companyName' => 'Kees BV']))->assertStatus(400);
        $body = (string) $different->getContent();
        $this->assertStringContainsString('"kind":"register","error":"De wachtwoorden zijn niet gelijk."', $body);
        $this->assertStringContainsString('"business":true,"values":{"companyName":"Kees BV"', $body);
        $this->assertStringContainsString('<title>Registreren – Aquatechshop.nl</title>', $body);
        $this->assertSame('no-store, private', $different->headers->get('Cache-Control'));

        $taken = $this->send('/registreren/', self::form(['displayName' => 'Jan Tuin', 'email' => 'jan@tuin.example', 'password' => self::PASSWORD, 'password2' => self::PASSWORD]), [], ['REMOTE_ADDR' => '203.0.113.11'])->assertStatus(409);
        $this->assertStringContainsString('Er is al een account met dit e-mailadres', (string) $taken->getContent());

        // The honeypot: act as if it worked; another site: refused.
        $this->send('/registreren/', self::form(['email' => 'bot@tuin.example', 'website' => 'x']))->assertStatus(303)->assertHeader('Location', '../');
        $this->send('/registreren/', self::form(['email' => 'x@tuin.example']), [], ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertStatus(403)->assertSeeText('Verzoek van een andere site geweigerd.');
        // The password never goes to the storefront: the layout is read with GET.
        Http::assertNotSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://storefront.test:8081/') && $request->method() !== 'GET');
    }

    public function test_with_confirmation_register_shows_check_mail_and_login_is_refused_until_confirmed(): void
    {
        self::withMail();
        $page = $this->send('/registreren/', self::form(['displayName' => 'Jan Tuin', 'email' => 'jan@tuin.example', 'password' => self::PASSWORD, 'password2' => self::PASSWORD]))->assertOk();
        $this->assertNull($page->headers->get('Set-Cookie'));
        $this->assertStringContainsString('"kind":"check-mail","email":"jan@tuin.example"', (string) $page->getContent());

        $refused = $this->send('/inloggen/', self::form(['login' => 'jan@tuin.example', 'password' => self::PASSWORD]))->assertStatus(403);
        $this->assertStringContainsString('"kind":"login","error":"', (string) $refused->getContent());
        $this->assertNull($refused->headers->get('Set-Cookie'));
    }

    public function test_login_sets_the_session_and_goes_to_the_destination(): void
    {
        $this->signedUp();
        $response = $this->send('/inloggen/', self::form(['login' => ' jan@tuin.example ', 'password' => self::PASSWORD]))->assertStatus(303)->assertHeader('Location', '../account/');
        $this->assertMatchesRegularExpression('/^aquatech_shopsessie=sps_\w+;.*httponly; samesite=lax$/i', (string) $response->headers->get('Set-Cookie'));
        $this->send('/inloggen/', self::form(['login' => 'jan@tuin.example', 'password' => self::PASSWORD, 'volgende' => 'planner']))->assertHeader('Location', '../app/beregening/?tekenen');
        $this->send('/inloggen/', self::form(['login' => 'jan@tuin.example', 'password' => self::PASSWORD, 'volgende' => 'afrekenen']))->assertHeader('Location', '../afrekenen/');
        $this->send('/inloggen/', self::form(['login' => 'jan@tuin.example', 'password' => self::PASSWORD, 'volgende' => 'elders']))->assertHeader('Location', '../account/');

        $wrong = $this->send('/inloggen/', self::form(['login' => 'jan@tuin.example', 'password' => 'fout-wachtwoord', 'volgende' => 'afrekenen']))->assertStatus(401);
        $body = (string) $wrong->getContent();
        $this->assertStringContainsString('"kind":"login","error":"Onjuist e-mailadres of wachtwoord.","login":"jan@tuin.example","next":"afrekenen"', $body);
        $this->assertStringContainsString('<title>Inloggen – Aquatechshop.nl</title>', $body);
        $this->send('/inloggen/', self::form(['login' => 'jan@tuin.example']), [], ['HTTP_SEC_FETCH_SITE' => 'same-site'])->assertStatus(403);
        // A body over the storefront's 4 kB limit.
        $this->send('/inloggen/', self::form(['login' => str_repeat('a', 5000)]))->assertStatus(413);
    }

    public function test_beheer_without_confirmed_2fa_gets_no_shop_session(): void
    {
        // Melding: TAK-0310. Same answer as an account with 2FA: sign in through the app (which asks to set 2FA up).
        User::factory()->withRole('beheerder')->create(['email' => 'beheer@tuin.example', 'password' => self::PASSWORD]);
        $refused = $this->send('/inloggen/', self::form(['login' => 'beheer@tuin.example', 'password' => self::PASSWORD]))->assertStatus(403);
        $this->assertStringContainsString('"kind":"login","error":"Dit account gebruikt tweestapsverificatie.', (string) $refused->getContent());
        $this->assertNull($refused->headers->get('Set-Cookie'));
        $this->assertDatabaseHas('audit_log', ['event' => 'webshop.login_refused']);

        // Other staff without 2FA still sign in.
        User::factory()->withRole('installateur')->create(['email' => 'monteur@tuin.example', 'password' => self::PASSWORD]);
        $this->send('/inloggen/', self::form(['login' => 'monteur@tuin.example', 'password' => self::PASSWORD]))->assertStatus(303);
    }

    public function test_forgot_password_says_sent_and_reset_and_verify_answer_their_link_errors(): void
    {
        $this->signedUp();
        // Without a mail server the API refuses (503) and the page shows its message.
        $this->send('/wachtwoord-vergeten/', self::form(['email' => 'jan@tuin.example']))->assertStatus(503)->assertSee('"kind":"forgot"', false);
        self::withMail();
        $sent = $this->send('/wachtwoord-vergeten/', self::form(['email' => 'jan@tuin.example']))->assertOk();
        $this->assertStringContainsString('"kind":"forgot","error":"","email":"","sent":true', (string) $sent->getContent());
        $invalid = $this->send('/wachtwoord-vergeten/', self::form(['email' => 'geen-adres']))->assertStatus(422);
        $this->assertStringContainsString('"email":"geen-adres","sent":false', (string) $invalid->getContent());

        $different = $this->send('/wachtwoord-herstellen/', self::form(['token' => 'abc', 'email' => 'jan@tuin.example', 'password' => self::PASSWORD, 'password2' => 'anders']))->assertStatus(400);
        $this->assertStringContainsString('"script":"","page":{"heading":"Nieuw wachtwoord kiezen","kind":"reset","error":"De wachtwoorden zijn niet gelijk.","done":false,"expired":false,"link":[{"name":"token","value":"abc"},{"name":"email","value":"jan@tuin.example"}]}', (string) $different->getContent());
        $expired = $this->send('/wachtwoord-herstellen/', self::form(['token' => 'abc', 'email' => 'jan@tuin.example', 'password' => self::PASSWORD, 'password2' => self::PASSWORD]))->assertStatus(422);
        $this->assertStringContainsString('"script":"account-link.js","page":{"heading":"Nieuw wachtwoord kiezen","kind":"reset","error":"Deze link is ongeldig, al gebruikt of verlopen. Vraag een nieuwe aan.","done":false,"expired":true,"link":null}', (string) $expired->getContent());

        $user = User::query()->where('email', 'jan@tuin.example')->firstOrFail();
        $this->send('/e-mail-bevestigen/', self::form(['id' => $user->id, 'exp' => '1', 'sig' => 'x']))->assertStatus(422)->assertSee('Deze link is ongeldig of verlopen.');
        $expires = now()->addHour()->getTimestamp();
        $signature = hash_hmac('sha256', 'shop-verify|'.$user->id.'|jan@tuin.example|'.$expires, config()->string('app.key'));
        $done = $this->send('/e-mail-bevestigen/', self::form(['id' => $user->id, 'exp' => (string) $expires, 'sig' => $signature]))->assertOk();
        $this->assertStringContainsString('"script":"account-link.js","page":{"heading":"E-mailadres bevestigen","kind":"verify","error":"","done":true', (string) $done->getContent());
    }

    public function test_the_mail_link_forms_keep_the_storefront_limit_of_twenty_per_quarter_hour(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->send('/e-mail-bevestigen/', self::form(['id' => 'x']), [], ['REMOTE_ADDR' => '203.0.113.50']);
        }
        $this->send('/wachtwoord-vergeten/', self::form(['email' => 'a@b.example']), [], ['REMOTE_ADDR' => '203.0.113.50'])->assertStatus(429)->assertJson(['error' => 'rate_limited']);
    }

    public function test_a_new_confirmation_mail_answers_as_the_storefront_did(): void
    {
        $this->send('/account/bevestigen/', '')->assertStatus(303)->assertHeader('Location', '../../inloggen/');
        $cookie = $this->signedUp();
        $this->send('/account/bevestigen/', '', [$cookie])->assertStatus(303)->assertHeader('Location', '../?bevestiging=nee');
        $this->send('/account/bevestigen/', '', [$cookie], ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertStatus(403);
    }

    public function test_a_business_request_proposes_the_vies_name_then_is_sent(): void
    {
        $this->send('/account/zakelijk/', self::form(['companyName' => 'Groen']))->assertStatus(303)->assertHeader('Location', '../../inloggen/');
        $cookie = $this->signedUp();
        $fields = ['companyName' => 'De Groene', 'kvkNumber' => '12345678', 'vatNumber' => 'NL123456789B01'];

        $proposal = $this->send('/account/zakelijk/', self::form($fields), [$cookie])->assertOk();
        $this->assertStringContainsString('"business":{"kind":"form","error":"","viesName":"TUINBEDRIJF DE GROENE BV","values":{"companyName":"De Groene","kvkNumber":"12345678","vatNumber":"NL123456789B01"}', (string) $proposal->getContent());

        $wrongKvk = $this->send('/account/zakelijk/', self::form([...$fields, 'kvkNumber' => '12', 'viesChoice' => 'keep']), [$cookie], ['REMOTE_ADDR' => '203.0.113.30'])->assertStatus(422);
        $this->assertStringContainsString('"business":{"kind":"form","error":"', (string) $wrongKvk->getContent());

        $this->send('/account/zakelijk/', self::form([...$fields, 'viesChoice' => 'vies']), [$cookie], ['REMOTE_ADDR' => '203.0.113.31'])->assertStatus(303)->assertHeader('Location', '../?aangevraagd=1');
        $this->assertSame('TUINBEDRIJF DE GROENE BV', Customer::query()->where('email', 'jan@tuin.example')->value('company_name'));
    }
}
