<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Klanten\Customer;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\NoOrderStock;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\StockAvailability;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\ShopCustomerSession;
use Tests\TestCase;

/**
 * The account page models built in this app instead of by the old storefront (Melding: TAK-0183): log in, register,
 * the links from the mail, Mijn account, Mijn bestellingen, the project lists and the quotes, with the redirects, 404
 * pages and headers of the old handlers. The old storefront is never asked.
 */
final class ShopAccountNativePageTest extends TestCase
{
    use RefreshDatabase, WebshopTestHelpers;

    private const PASSWORD = 'Tuin-Plan-2026!';

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->app->instance(OrderStock::class, new NoOrderStock);
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true]);
        $this->shopArticle('SP-100', 450);
        Http::fake([
            'api.pwnedpasswords.com/*' => Http::response('', 200),
            'ssr.test:13714/*' => Http::response(['head' => ['<title>Account</title>'], 'body' => '<body></body>']),
        ]);
    }

    protected function tearDown(): void
    {
        // The catalogue and groups the shop pages cache in the file store must not leak into the next test.
        Cache::store('file')->flush();
        parent::tearDown();
    }

    /** Registers a shop account with a customer in the group. Returns the session cookie. */
    private function account(string $email, string $group = 'zakelijk'): string
    {
        $session = $this->postJson('/api/shop/account/register', [
            'form_ms' => 5000, 'name' => 'Jan Tuin', 'email' => $email, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ], $this->shopHeaders())->assertCreated()->json('session');
        $this->assertIsString($session);
        Customer::query()->where('email', $email)->firstOrFail()->forceFill(['customer_group' => $group, 'company_name' => 'Tuin BV'])->save();

        return 'aquatech_shopsessie='.$session;
    }

    /**
     * GET as nginx passes it, with the query of the address.
     *
     * @return TestResponse<Response>
     */
    private function visit(string $uri, string $cookie = ''): TestResponse
    {
        $query = (string) parse_url($uri, PHP_URL_QUERY);
        parse_str($query, $fields);

        return TestResponse::fromBaseResponse($this->app->handle(new Request($fields, [], [], [], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'QUERY_STRING' => $query, 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'HTTP_USER_AGENT' => 'Mozilla/5.0', 'HTTP_COOKIE' => $cookie])));
    }

    /**
     * The page part of the last model the SSR server was asked to draw, and its root prefix.
     *
     * @return array{page: array<string, mixed>, root: mixed, rootPrefix: mixed}
     */
    private static function drawn(): array
    {
        $drawn = null;
        Http::assertSent(function (ClientRequest $request) use (&$drawn): bool {
            if (str_starts_with($request->url(), 'http://ssr.test:13714/render') && $request['component'] === 'Shop/AccountPage') {
                $drawn = ['page' => data_get($request->data(), 'props.model.page'), 'root' => data_get($request->data(), 'props.model.root'), 'rootPrefix' => data_get($request->data(), 'props.rootPrefix')];
            }

            return $drawn !== null;
        });
        self::assertIsArray($drawn);
        self::assertIsArray($drawn['page']);

        /** @var array{page: array<string, mixed>, root: mixed, rootPrefix: mixed} $drawn */
        return $drawn;
    }

    public function test_the_login_and_register_pages_and_the_links_from_the_mail(): void
    {
        $this->visit('/inloggen/?volgende=afrekenen')->assertOk();
        $this->assertSame(['heading' => 'Inloggen', 'kind' => 'login', 'error' => '', 'login' => '', 'next' => 'afrekenen'], self::drawn()['page']);

        Http::swap(new Factory);
        Http::fake(['ssr.test:13714/*' => Http::response(['head' => [], 'body' => '<body></body>'])]);
        $login = $this->account('jan@example.nl');
        $token = $this->resetToken('jan@example.nl');
        $this->visit('/test/wachtwoord-herstellen/?token='.$token.'&email=jan%40example.nl')->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('Cache-Control', 'no-store, private');
        $drawn = self::drawn();
        $this->assertSame('../', $drawn['rootPrefix']);
        $this->assertSame([['name' => 'token', 'value' => $token], ['name' => 'email', 'value' => 'jan@example.nl']], data_get($drawn['page'], 'link'));

        // Signed in: straight on, as the storefront redirected.
        $this->visit('/inloggen/', $login)->assertStatus(302)->assertHeader('Location', '../account/');
        $this->visit('/registreren/?volgende=afrekenen', $login)->assertStatus(302)->assertHeader('Location', '../afrekenen/');
        // The app is for colleagues: a customer draws without signing in there (Melding: TAK-0526).
        $this->visit('/planner/', $login)->assertStatus(302)->assertHeader('Location', '../app/beregening/?tekenen');
    }

    public function test_a_reset_link_that_no_longer_works_says_so_at_once_and_the_same_for_every_address(): void
    {
        // Melding: TAK-0429.
        $this->account('jan@example.nl');
        $used = $this->resetToken('jan@example.nl');
        DB::table('password_reset_tokens')->where('email', 'jan@example.nl')->delete();
        $staff = User::factory()->admin()->create(['email' => 'team@example.nl']);
        $this->account('wacht@example.nl');
        $this->resetToken('wacht@example.nl');
        $this->account('oud@example.nl');
        $old = $this->resetToken('oud@example.nl');
        DB::table('password_reset_tokens')->where('email', 'oud@example.nl')->update(['created_at' => now()->subDay()]);
        $this->account('uit@example.nl');
        $disabled = $this->resetToken('uit@example.nl');
        User::query()->where('email', 'uit@example.nl')->update(['disabled_at' => now()]);
        $cases = [
            'used' => ['jan@example.nl', $used], 'unknown address' => ['niemand@example.nl', $used], 'staff' => [$staff->email, $this->resetToken($staff->email)],
            'wrong token' => ['wacht@example.nl', $used], 'expired' => ['oud@example.nl', $old], 'disabled' => ['uit@example.nl', $disabled],
        ];
        $refused = ['heading' => 'Nieuw wachtwoord kiezen', 'kind' => 'reset', 'error' => 'Deze link is ongeldig, al gebruikt of verlopen. Vraag een nieuwe aan.', 'done' => false, 'expired' => true, 'link' => null];

        foreach ($cases as $case => [$email, $token]) {
            $this->visit('/wachtwoord-herstellen/?'.http_build_query(['token' => $token, 'email' => $email]))->assertOk();
            $this->assertSame($refused, self::drawn()['page'], $case);
            Http::swap(new Factory);
            Http::fake(['ssr.test:13714/*' => Http::response(['head' => [], 'body' => '<body></body>'])]);
        }
    }

    private function resetToken(string $email): string
    {
        $broker = Password::broker('users');
        $this->assertInstanceOf(PasswordBroker::class, $broker);

        return $broker->createToken(User::query()->where('email', $email)->firstOrFail());
    }

    public function test_mijn_account_of_a_business_customer(): void
    {
        $this->visit('/account/')->assertStatus(302)->assertHeader('Location', '../inloggen/');

        $login = $this->account('jan@example.nl');
        User::query()->where('email', 'jan@example.nl')->update(['email_verified_at' => null]);
        $this->visit('/account/?bevestiging=ja', $login)->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        $page = self::drawn()['page'];
        $this->assertSame('account', $page['kind']);
        $this->assertSame('Jan Tuin', $page['displayName']);
        $this->assertSame(['kind' => 'business', 'details' => 'Tuin BV'], $page['business']);
        $this->assertSame(['kind' => 'resend', 'sent' => 'ja'], $page['verification']);
        $this->assertTrue($page['projectLists']);
        $this->assertTrue($page['shopQuotes']);
        $this->assertFalse($page['appLinks']);
    }

    public function test_mijn_bestellingen_lists_the_customers_orders(): void
    {
        $this->visit('/bestellingen/')->assertStatus(302)->assertHeader('Location', '../inloggen/');
        $login = $this->account('jan@example.nl');
        $customer = Customer::query()->where('email', 'jan@example.nl')->firstOrFail();
        DB::table('customers')->update(['on_account_allowed' => true]);
        $number = $this->postJson('/api/shop/orders', [
            'customer_id' => $customer->id, 'name' => 'Jan Tuin', 'email' => 'jan@example.nl',
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'form_ms' => 5000, 'shipping_method' => 'dpd', 'shipping_excl_cents' => 595, 'payment_method' => 'rekening',
            'lines' => [['code' => 'SP-100', 'qty' => 2]],
        ], ShopCustomerSession::headers($this->shopHeaders(), $customer->id))->assertCreated()->json('order.number');

        $this->visit('/bestellingen/?pagina=abc', $login)->assertOk();

        $page = self::drawn()['page'];
        $this->assertSame([$number], array_column(is_array($page['rows']) ? $page['rows'] : [], 'number'));
        $this->assertSame('Nieuw', data_get($page, 'rows.0.status'));
        $this->assertSame(1, $page['page']);
        $this->assertTrue($page['hasAny']);

        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => false]);
        $this->visit('/bestellingen/', $login)->assertNotFound();
    }

    public function test_project_lists_and_quotes_of_a_business_customer(): void
    {
        $login = $this->account('jan@example.nl');
        $session = substr($login, strlen('aquatech_shopsessie='));
        $id = $this->postJson('/api/shop/account/project-lists', ['name' => 'Villa', 'lines' => [['code' => 'SP-100', 'qty' => 2]]], $this->shopHeaders() + ['X-Shop-Session' => $session])->assertCreated()->json('list.id');
        $this->assertIsString($id);

        $this->visit('/account/projectlijsten/?melding=opgeslagen', $login)->assertOk();
        $page = self::drawn()['page'];
        $this->assertSame('list', $page['status']);
        $this->assertSame(['className' => 'form-info', 'text' => 'Je projectlijst is opgeslagen.'], $page['notice']);
        $this->assertSame([$id], array_column(is_array($page['lists']) ? $page['lists'] : [], 'id'));

        $this->visit('/account/projectlijsten/'.$id.'/', $login)->assertOk();
        $this->assertSame('Villa', self::drawn()['page']['name']);
        $this->visit('/account/projectlijsten/'.Str::uuid()->toString().'/', $login)->assertNotFound();
        $this->visit('/account/offertes/'.Str::uuid()->toString().'/', $login)->assertNotFound();
        $this->visit('/account/offertes/', $login)->assertOk();
        $this->assertSame('empty', self::drawn()['page']['status']);

        // A private customer: the API refuses, the page says it is for business customers.
        $this->visit('/account/projectlijsten/', $this->account('kees@example.nl', 'particulier'))->assertOk();
        $this->assertSame('business_only', self::drawn()['page']['status']);
        $this->visit('/account/offertes/')->assertStatus(303)->assertHeader('Location', '../../inloggen/');
    }

    public function test_a_page_behind_a_link_from_a_mail_is_never_measured(): void
    {
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'webshop-analytics' => true, 'webshop-clarity' => true, 'webshop-tagmanager' => true]);
        $this->actingAs(User::factory()->admin()->create())->putJson('/api/webshop/measurement', ['analytics_id' => 'G-ABC123DEF4', 'clarity_id' => 'k1l2m3n4o5', 'tag_manager_id' => 'GTM-ABC1234'])->assertOk();

        $this->assertStringContainsString('googletagmanager', (string) $this->visit('/inloggen/')->assertOk()->headers->get('Content-Security-Policy'));
        $pages = [
            '/wachtwoord-herstellen/?token=abc&email=jan%40example.nl', '/test/wachtwoord-herstellen/?token=abc&email=jan%40example.nl',
            '/e-mail-bevestigen/?id=1&exp=2&sig=3', '/account/profiel/e-mail/?id=1&email=jan%40example.nl&exp=2&sig=3',
            '/account/seizoensherinneringen/?id=1&sig=3',
        ];
        foreach ($pages as $page) {
            $policy = (string) $this->visit($page)->assertOk()->headers->get('Content-Security-Policy');
            $this->assertStringContainsString("script-src 'self'", $policy, $page);
            $this->assertStringNotContainsString('googletagmanager', $policy, $page);
            $this->assertStringNotContainsString('clarity', $policy, $page);
        }
        $shops = [];
        Http::assertSent(static function (ClientRequest $request) use (&$shops): bool {
            if (str_starts_with($request->url(), 'http://ssr.test:13714/render')) {
                $shops[] = [data_get($request->data(), 'props.model.layout.shop.analytics'), data_get($request->data(), 'props.model.layout.shop.tagManager') ?? ''];
            }

            return true;
        });
        $this->assertSame([['G-ABC123DEF4', 'GTM-ABC1234'], ...array_fill(0, 5, ['', ''])], $shops);
    }
}
