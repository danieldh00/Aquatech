<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Klanten\Customer;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\StockAvailability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * The actions of the wholesale window, moved from the old storefront to Laravel (Melding: TAK-0184): POST /groothandel/
 * with the quick order list, a pasted list or an earlier order. Each case is the outcome of the old handler (storefront.js
 * wantedFrom/resolveWanted/unprocessedLines with wholesale.js parseOrderList/roundUpQty/quantityProblem).
 */
final class ShopWholesaleFormTest extends TestCase
{
    use RefreshDatabase, WebshopTestHelpers;

    private const PASSWORD = 'Tuin-Plan-2026!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        Http::fake([
            'api.pwnedpasswords.com/*' => Http::response('', 200),
            'ssr.test:13714/*' => fn (ClientRequest $request) => Http::response(['head' => ['<title>x</title>'], 'body' => '<body>'.json_encode(data_get($request->data(), 'props.model.page')).'</body>']),
        ]);
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true]);
        $this->shopArticle('SP-100', 450);
        $this->shopArticle('DR-16', 85, [], ['pack_size' => 25, 'min_qty' => 50]);
    }

    protected function tearDown(): void
    {
        // The catalogue and groups the shop pages cache in the file store must not leak into the next test.
        Cache::store('file')->flush();
        parent::tearDown();
    }

    /** Registers a shop account; wholesale or not. Returns the session token. */
    private function account(string $email, bool $wholesale = true): string
    {
        $session = $this->postJson('/api/shop/account/register', [
            'form_ms' => 5000, 'name' => 'Jan Tuin', 'email' => $email, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ], $this->shopHeaders())->assertCreated()->json('session');
        $this->assertIsString($session);
        Customer::query()->where('email', $email)->firstOrFail()->forceFill(['customer_group' => 'zakelijk', 'company_name' => 'Tuin BV', 'wholesale' => $wholesale])->save();

        return $session;
    }

    /**
     * The form as nginx passes it.
     *
     * @param  list<string>  $cookies
     * @param  array<string, string>  $server
     * @return TestResponse<Response>
     */
    private function send(string $body, array $cookies = [], array $server = []): TestResponse
    {
        $server = [
            'REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/groothandel/', 'QUERY_STRING' => '',
            'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => '203.0.113.9',
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_SEC_FETCH_SITE' => 'same-origin',
            ...($cookies !== [] ? ['HTTP_COOKIE' => implode('; ', $cookies)] : []),
            ...$server,
        ];
        parse_str($body, $form);

        return TestResponse::fromBaseResponse($this->app->handle(new Request([], $form, [], [], [], $server, $body)));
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
        preg_match('/aquatech_winkelwagen=([^;]*)/', $header, $match);
        $decoded = json_decode((string) base64_decode(strtr($match[1] ?? '', '-_', '+/')), true);

        /** @var list<array{0: string, 1: int}> */
        return is_array($decoded) ? $decoded : [];
    }

    public function test_the_quick_order_list_goes_straight_to_the_cart_when_nothing_needs_saying(): void
    {
        $login = 'aquatech_shopsessie='.$this->account('jan@example.nl');

        $done = $this->send('action=bestellen&q%3ASP-100=3&q%3ADR-16=0', [$login]);
        $done->assertStatus(303)->assertHeader('Location', '../winkelwagen/');
        $this->assertSame([['SP-100', 3]], self::cartOf($done));

        // Rounded up to pack size and minimum: added, with the adjustment named on the window.
        $adjusted = $this->send('action=bestellen&q%3ADR-16=10&q%3ANOPE=2', [$login]);
        $adjusted->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('"added":1', false)->assertSee('"from":10,"to":50,"reason":"Minimaal 50 stuks, en alleen per 25"', false)
            ->assertSee('"text":"NOPE","message":"Onbekende artikelcode, of niet meer te koop."', false);
        $this->assertSame([['DR-16', 50]], self::cartOf($adjusted));

        $this->send('action=bestellen', [$login])->assertOk()->assertSee('"added":0', false)->assertSee('Vul bij minstens', false)->assertHeaderMissing('Set-Cookie');
    }

    public function test_a_pasted_list_keeps_only_the_lines_that_were_not_processed(): void
    {
        $login = 'aquatech_shopsessie='.$this->account('jan@example.nl');
        $list = "Artikelcode;Aantal\nSP-100\t2\nonbekend 4\nsp-100 x 3\n\"\" 5\nDR-16;60";

        $pasted = $this->send('action=plakken&lijst='.rawurlencode($list), [$login]);
        $pasted->assertOk()
            ->assertSee('"added":2', false)
            ->assertSee('"pasted":"onbekend 4\\n\\"\\" 5"', false)
            ->assertSee('"text":"Regel 5 (\\"\\" 5)","message":"Geen artikelcode gevonden."', false)
            ->assertSee('"from":60,"to":75', false);
        $this->assertSame([['SP-100', 5], ['DR-16', 75]], self::cartOf($pasted));
        // The page is built here (Melding: TAK-0183) and its header already counts the new cart.
        Http::assertSent(fn (ClientRequest $request): bool => str_contains($request->url(), 'ssr.test') && data_get($request->data(), 'props.model.layout.shop.cartCount') === 80);

        $this->send('action=plakken&lijst=', [$login])->assertOk()->assertSee('Er staan geen artikelcodes in de lijst.', false);
    }

    public function test_an_earlier_order_is_found_only_for_its_own_customer(): void
    {
        $login = 'aquatech_shopsessie='.$this->account('jan@example.nl');
        $this->send('action=opnieuw&orderId='.Str::uuid()->toString(), [$login])->assertOk()->assertSee('Deze bestelling is niet gevonden.', false);
        $this->send('action=opnieuw&orderId=geen-id', [$login])->assertOk()->assertSee('Deze bestelling is niet gevonden.', false);
    }

    public function test_only_a_signed_in_wholesale_customer_on_the_own_site(): void
    {
        $this->send('action=bestellen&q%3ASP-100=1')->assertStatus(303)->assertHeader('Location', '../inloggen/');
        $this->send('action=bestellen&q%3ASP-100=1', ['aquatech_shopsessie='.$this->account('piet@example.nl', false)])->assertNotFound();
        $login = 'aquatech_shopsessie='.$this->account('jan@example.nl');
        $this->send('action=onbekend', [$login])->assertStatus(303)->assertHeader('Location', './');
        $this->send('action=bestellen&q%3ASP-100=1', [$login], ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertForbidden()->assertSeeText('Verzoek van een andere site geweigerd.');
        $this->send('action=plakken&lijst='.str_repeat('x', 270000), [$login])->assertStatus(413);
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => false]);
        $this->send('action=bestellen&q%3ASP-100=1', [$login])->assertNotFound();
    }

    public function test_a_list_of_more_than_sixty_codes_names_only_the_unknown_ones(): void
    {
        $login = 'aquatech_shopsessie='.$this->account('jan@example.nl');
        $list = [];
        for ($i = 1; $i <= 65; $i++) {
            $code = 'L-'.$i;
            // The first ten do not exist; the other 55 fit in the cart.
            if ($i > 10) {
                $this->shopArticle($code, 100);
            }
            $list[] = $code.';1';
        }
        $pasted = $this->send('action=plakken&lijst='.rawurlencode(implode("\n", $list)), [$login])->assertOk()->assertSee('"added":55', false);
        $this->assertCount(55, self::cartOf($pasted));
        $this->assertSame(10, substr_count((string) $pasted->getContent(), 'Onbekende artikelcode'));
    }

    public function test_an_article_shown_as_not_deliverable_is_named_and_not_added(): void
    {
        $login = 'aquatech_shopsessie='.$this->account('jan@example.nl');
        DB::table('articles')->where('code', 'SP-100')->update(['stock_display' => 'niet_leverbaar']);

        $pasted = $this->send('action=plakken&lijst='.rawurlencode("SP-100;2\nDR-16;75"), [$login])->assertOk()->assertSee('"message":"Nu niet leverbaar."', false);
        $this->assertSame([['DR-16', 75]], self::cartOf($pasted));
    }
}
