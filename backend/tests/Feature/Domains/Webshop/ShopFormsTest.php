<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Klanten\Customer;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\Terms\QuoteTermsFiles;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\NoOrderStock;
use App\Domains\Webshop\Orders\OrderSlips;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\StockAvailability;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * The account forms of the shop that moved from the old storefront to Laravel (Melding: TAK-0176): a project list into
 * the cart or deleted, a quote as PDF and accepted, an order again into the cart and changed by the customer. Only the
 * own list, quote or order; forms only from the own site; the same redirects and cart cookie as the old storefront.
 */
final class ShopFormsTest extends TestCase
{
    use RefreshDatabase, WebshopTestHelpers;

    private const string PASSWORD = 'Tuin-Plan-2026!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->app->instance(OrderStock::class, new NoOrderStock);
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        Mail::fake();
        Http::fake([
            'api.pwnedpasswords.com/*' => Http::response('', 200),
            'ssr.test:13714/*' => fn (ClientRequest $request) => Http::response([
                'head' => ['<title>x</title>'],
                'body' => '<body>'.json_encode(data_get($request->data(), 'props.model.page')).'</body>',
            ]),
        ]);
        $settings = app(Settings::class);
        $settings->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'webshop-offerte' => true]);
        $settings->set('quoteProfile', ['companyName' => 'AquaTech Service', 'email' => 'info@aquatech.example']);
        $this->shopArticle('SPR-1', 30000);
        $this->shopArticle('PIJP-32', 1000);
    }

    /** Registers a shop account in the given customer group; returns the session token. */
    private function account(string $email, string $group = 'zakelijk'): string
    {
        $session = $this->postJson('/api/shop/account/register', [
            'form_ms' => 5000, 'name' => 'Jan Tuin', 'email' => $email, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ], $this->shopHeaders())->assertCreated()->json('session');
        $this->assertIsString($session);
        Customer::query()->where('email', $email)->firstOrFail()->forceFill(['customer_group' => $group, 'company_name' => $group === 'zakelijk' ? 'Tuin BV' : null])->save();

        return $session;
    }

    /**
     * Headers of the shop API with a session.
     *
     * @return array<string, string>
     */
    private function api(string $session): array
    {
        return $this->shopHeaders() + ['X-Shop-Session' => $session];
    }

    /**
     * A form post or page request as nginx passes it: raw URI with trailing slash, cookies as one header.
     *
     * @param  array<string, string>  $form
     * @param  list<string>  $cookies
     * @param  array<string, string>  $server
     * @return TestResponse<Response>
     */
    private function send(string $uri, string $method = 'POST', array $form = [], array $cookies = [], array $server = []): TestResponse
    {
        $server = [
            'REQUEST_METHOD' => $method, 'REQUEST_URI' => $uri, 'QUERY_STRING' => '',
            'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => '203.0.113.9',
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_SEC_FETCH_SITE' => 'same-origin',
            ...($cookies !== [] ? ['HTTP_COOKIE' => implode('; ', $cookies)] : []),
            ...$server,
        ];

        return TestResponse::fromBaseResponse($this->app->handle(new Request([], $form, [], [], [], $server, http_build_query($form))));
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
        // The same attributes as the old storefront (Symfony writes them in its own case and adds expires).
        self::assertMatchesRegularExpression('/^aquatech_winkelwagen=[A-Za-z0-9_-]*;/', $header);
        foreach (['path=/', 'max-age=2592000', 'httponly', 'samesite=lax'] as $attribute) {
            self::assertStringContainsString('; '.$attribute, strtolower($header));
        }
        $value = explode(';', substr($header, strlen('aquatech_winkelwagen=')))[0];
        $list = json_decode((string) base64_decode(strtr($value, '-_', '+/')), true);
        self::assertIsArray($list);

        /** @var list<array{0: string, 1: int}> $list */
        return $list;
    }

    /**
     * The cart cookie for a request.
     *
     * @param  list<array{0: string, 1: int}>  $lines
     */
    private static function cartCookie(array $lines): string
    {
        return 'aquatech_winkelwagen='.rtrim(strtr(base64_encode((string) json_encode($lines)), '+/', '-_'), '=');
    }

    /** A project list of the session's customer; returns its id. */
    private function projectList(string $session): string
    {
        $id = $this->postJson('/api/shop/account/project-lists', ['name' => 'Villa', 'lines' => [['code' => 'SPR-1', 'qty' => 2], ['code' => 'BESTAAT-NIET', 'qty' => 1]]], $this->api($session))
            ->assertCreated()->json('list.id');
        $this->assertIsString($id);

        return $id;
    }

    /** A sent quote of the session's customer; returns its id. */
    private function sentQuote(string $session): string
    {
        $id = $this->postJson('/api/shop/account/quote-requests', ['lines' => [['code' => 'SPR-1', 'qty' => 2]]], $this->api($session))->assertCreated()->json('quote.id');
        $this->assertIsString($id);
        DB::table('quotes')->where('id', $id)->update(['status' => 'verzonden', 'valid_until' => now()->addDays(10)->toDateString()]);

        return $id;
    }

    /** An open order on account of the session's customer; returns its id. */
    private function order(string $session): string
    {
        DB::table('customers')->update(['on_account_allowed' => true]);
        $id = $this->postJson('/api/shop/orders', [
            'customer_id' => null, 'name' => 'Jan Tuin', 'email' => 'jan@example.nl',
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'form_ms' => 5000, 'shipping_method' => 'dpd', 'shipping_excl_cents' => 595, 'payment_method' => 'rekening',
            'lines' => [['code' => 'SPR-1', 'qty' => 1], ['code' => 'PIJP-32', 'qty' => 3]],
        ], $this->api($session))->assertCreated()->json('order.id');
        $this->assertIsString($id);

        return $id;
    }

    public function test_a_project_list_goes_into_the_cart_added_or_replacing_and_unknown_codes_are_named(): void
    {
        $session = $this->account('jan@example.nl');
        $id = $this->projectList($session);
        $login = 'aquatech_shopsessie='.$session;

        $added = $this->send('/account/projectlijsten/'.$id.'/winkelwagen/', 'POST', [], [$login, self::cartCookie([['PIJP-32', 4], ['SPR-1', 1]])]);
        $added->assertStatus(303)->assertHeader('Location', '../../../../winkelwagen/?opnieuw=1&niet=BESTAAT-NIET');
        $this->assertSame([['PIJP-32', 4], ['SPR-1', 3]], self::cartOf($added));

        $replaced = $this->send('/account/projectlijsten/'.$id.'/winkelwagen/', 'POST', ['mode' => 'replace'], [$login, self::cartCookie([['PIJP-32', 4]])]);
        $replaced->assertStatus(303);
        $this->assertSame([['SPR-1', 2]], self::cartOf($replaced));
        // The /test/ preview answers the same.
        $this->send('/test/account/projectlijsten/'.$id.'/winkelwagen/', 'POST', [], [$login])->assertStatus(303);
    }

    public function test_a_project_list_is_deleted_only_by_its_business_owner(): void
    {
        $session = $this->account('jan@example.nl');
        $id = $this->projectList($session);
        $other = $this->account('piet@example.nl');
        $private = $this->account('kees@example.nl', 'particulier');

        $this->send('/account/projectlijsten/'.$id.'/verwijderen/', 'POST', [], ['aquatech_shopsessie='.$other])->assertStatus(303)->assertHeader('Location', '../../?melding=fout');
        $this->send('/account/projectlijsten/'.$id.'/verwijderen/', 'POST', [], ['aquatech_shopsessie='.$private])->assertStatus(303)->assertHeader('Location', '../../?melding=fout');
        $this->send('/account/projectlijsten/'.$id.'/winkelwagen/', 'POST', [], ['aquatech_shopsessie='.$other])->assertStatus(303)->assertHeader('Location', '../../?melding=fout')->assertHeaderMissing('Set-Cookie');
        $this->assertSame(1, DB::table('shop_project_lists')->count());

        $this->send('/account/projectlijsten/'.$id.'/verwijderen/', 'POST', [], ['aquatech_shopsessie='.$session])->assertStatus(303)->assertHeader('Location', '../../?melding=verwijderd');
        $this->assertSame(0, DB::table('shop_project_lists')->count());
    }

    public function test_forms_need_a_login_the_own_site_and_ordering_on(): void
    {
        $session = $this->account('jan@example.nl');
        $id = $this->projectList($session);

        $this->send('/account/projectlijsten/'.$id.'/winkelwagen/')->assertStatus(303)->assertHeader('Location', '../../../../inloggen/');
        $this->send('/account/projectlijsten/'.$id.'/verwijderen/', 'POST', [], ['aquatech_shopsessie=sps_onbekend'])->assertStatus(303)->assertHeader('Location', '../../../../inloggen/');
        $this->send('/account/projectlijsten/'.$id.'/verwijderen/', 'POST', [], ['aquatech_shopsessie='.$session], ['HTTP_SEC_FETCH_SITE' => 'cross-site'])
            ->assertForbidden()->assertSeeText('Verzoek van een andere site geweigerd.');
        $this->assertSame(1, DB::table('shop_project_lists')->count());

        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => false]);
        $this->send('/account/projectlijsten/'.$id.'/verwijderen/', 'POST', [], ['aquatech_shopsessie='.$session])->assertNotFound()->assertSee('"kind":"not-found"', false);
        $this->send('/bestelling/'.Str::uuid()->toString().'/opnieuw/', 'POST', [], ['aquatech_shopsessie='.$session])->assertNotFound();
    }

    public function test_the_owner_downloads_the_quote_pdf_and_nobody_else_does(): void
    {
        $session = $this->account('jan@example.nl');
        $id = $this->sentQuote($session);

        $pdf = $this->send('/account/offertes/'.$id.'/offerte.pdf', 'GET', [], ['aquatech_shopsessie='.$session])->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Robots-Tag', 'noindex')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('%PDF-', (string) $pdf->getContent());
        $this->assertMatchesRegularExpression('/^attachment; filename="[A-Za-z0-9._-]+\.pdf"$/', (string) $pdf->headers->get('Content-Disposition'));

        $this->send('/account/offertes/'.$id.'/offerte.pdf', 'GET')->assertStatus(303)->assertHeader('Location', '../../../inloggen/');
        $this->send('/account/offertes/'.$id.'/offerte.pdf', 'GET', [], ['aquatech_shopsessie='.$this->account('piet@example.nl')])->assertNotFound();
        $this->send('/account/offertes/'.$id.'/offerte.pdf', 'GET', [], ['aquatech_shopsessie='.$this->account('kees@example.nl', 'particulier')])
            ->assertStatus(303)->assertHeader('Location', '../?melding=fout');
        // A concept quote is not shown to the customer.
        DB::table('quotes')->where('id', $id)->update(['status' => 'concept']);
        $this->send('/account/offertes/'.$id.'/offerte.pdf', 'GET', [], ['aquatech_shopsessie='.$session])->assertNotFound();
    }

    public function test_the_owner_downloads_the_terms_of_the_quote_and_nobody_else_does(): void
    {
        $session = $this->account('jan@example.nl');
        $id = $this->sentQuote($session);
        $url = '/account/offertes/'.$id.'/voorwaarden.pdf';
        $login = ['aquatech_shopsessie='.$session];

        $this->send($url, 'GET', [], $login)->assertNotFound();
        foreach (Quote::KINDS as $kind => $label) {
            app(QuoteTermsFiles::class)->store($kind, 'voorwaarden.pdf', '%PDF-1.4 '.$label, User::factory()->admin()->create()->id);
        }
        $pdf = $this->send($url, 'GET', [], $login)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('%PDF-1.4', (string) $pdf->getContent());

        $this->send($url, 'GET')->assertStatus(303)->assertHeader('Location', '../../../inloggen/');
        $this->send($url, 'GET', [], ['aquatech_shopsessie='.$this->account('piet@example.nl')])->assertNotFound();
    }

    public function test_a_quote_is_accepted_once_with_terms_and_a_readable_address(): void
    {
        $session = $this->account('jan@example.nl');
        $id = $this->sentQuote($session);
        $version = $this->getJson('/api/shop/account/quotes/'.$id, $this->api($session))->json('quote.version');
        $this->assertIsString($version);
        $url = '/account/offertes/'.$id.'/akkoord/';
        $login = ['aquatech_shopsessie='.$session];
        $form = ['version' => $version, 'terms' => 'ja', 'delivery_address' => "Tuinweg 5\n8071 AA Nunspeet", 'project_note' => 'Fase 2'];

        $this->send($url, 'POST', [...$form, 'terms' => ''], $login)->assertStatus(303)->assertHeader('Location', '../?melding=invalid');
        $this->send($url, 'POST', [...$form, 'delivery_address' => 'Tuinweg 5'], $login)->assertHeader('Location', '../?melding=invalid');
        $this->send($url, 'POST', [...$form, 'version' => 'oud'], $login)->assertHeader('Location', '../?melding=changed');
        $this->send($url, 'POST', $form, ['aquatech_shopsessie='.$this->account('piet@example.nl')])->assertNotFound();
        $this->send($url, 'POST', $form, ['aquatech_shopsessie='.$this->account('kees@example.nl', 'particulier')])->assertHeader('Location', '../?melding=failed');
        $this->send($url, 'POST', $form, $login, ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertForbidden();
        $this->assertSame('verzonden', DB::table('quotes')->where('id', $id)->value('status'));

        $this->send($url, 'POST', $form, $login)->assertStatus(303)->assertHeader('Location', '../?melding=akkoord');
        $this->assertSame('akkoord', DB::table('quotes')->where('id', $id)->value('status'));
        $this->send($url, 'POST', $form, $login)->assertHeader('Location', '../?melding=answered');
    }

    public function test_an_order_goes_into_the_cart_again_for_its_customer_and_a_guest_with_the_token(): void
    {
        $session = $this->account('jan@example.nl', 'particulier');
        $id = $this->order($session);

        $again = $this->send('/bestelling/'.$id.'/opnieuw/', 'POST', [], ['aquatech_shopsessie='.$session, self::cartCookie([['SPR-1', 1]])]);
        $again->assertStatus(303)->assertHeader('Location', '../../../winkelwagen/?opnieuw=2');
        $this->assertSame([['SPR-1', 2], ['PIJP-32', 3]], self::cartOf($again));

        // Another customer and a visitor without a token see the neutral page and get no cart.
        $other = $this->send('/bestelling/'.$id.'/opnieuw/', 'POST', [], ['aquatech_shopsessie='.$this->account('piet@example.nl', 'particulier')]);
        $other->assertOk()->assertSee('"kind":"no-order-access"', false)->assertHeaderMissing('Set-Cookie');
        $this->send('/bestelling/'.$id.'/opnieuw/')->assertOk()->assertSee('"kind":"no-order-access"', false);

        // A guest order with its token in the cookie.
        $token = 'gst_'.Str::random(40);
        DB::table('web_orders')->where('id', $id)->update(['customer_id' => null, 'guest_token_hash' => WebOrder::hashToken($token)]);
        $this->send('/bestelling/'.$id.'/opnieuw/', 'POST', [], ['aquatech_shopgast='.Str::uuid()->toString().'.'.$token])->assertOk()->assertSee('"kind":"no-order-access"', false);
        $guest = $this->send('/bestelling/'.$id.'/opnieuw/', 'POST', [], ['aquatech_gastbestelling='.$id.'.'.$token]);
        $guest->assertStatus(303)->assertHeader('Location', '../../../winkelwagen/?opnieuw=2');
        $this->assertSame([['SPR-1', 1], ['PIJP-32', 3]], self::cartOf($guest));
        // The link of an old mail stops, for the forms and the API alike.
        $headers = ['X-Guest-Token' => $token];
        DB::table('web_orders')->where('id', $id)->update(['created_at' => now()->subYears(2)->addDay()]);
        $this->getJson('/api/shop/orders/'.$id.'/returns', $headers)->assertOk();
        DB::table('web_orders')->where('id', $id)->update(['created_at' => now()->subYears(2)->subDay()]);
        $this->send('/bestelling/'.$id.'/opnieuw/', 'POST', [], ['aquatech_gastbestelling='.$id.'.'.$token])->assertOk()->assertSee('"kind":"no-order-access"', false);
        $this->getJson('/api/shop/orders/'.$id.'/returns', $headers)->assertNotFound();
        DB::table('web_orders')->where('id', $id)->update(['created_at' => now()]);
        // Over https only the __Host- cookie counts.
        $this->send('/bestelling/'.$id.'/opnieuw/', 'POST', [], ['aquatech_gastbestelling='.$id.'.'.$token], ['HTTP_X_FORWARDED_PROTO' => 'https'])->assertOk();
        $secure = $this->send('/bestelling/'.$id.'/opnieuw/', 'POST', [], ['__Host-aquatech_gastbestelling='.$id.'.'.$token], ['HTTP_X_FORWARDED_PROTO' => 'https']);
        $secure->assertStatus(303);
        $this->assertStringContainsString('; secure', strtolower((string) $secure->headers->get('Set-Cookie')));
    }

    public function test_a_customer_changes_the_own_order_and_a_guest_or_another_customer_cannot(): void
    {
        $session = $this->account('jan@example.nl', 'particulier');
        $id = $this->order($session);
        $line = DB::table('web_order_lines')->where('web_order_id', $id)->where('code', 'PIJP-32')->value('id');
        $this->assertIsString($line);
        $url = '/bestelling/'.$id.'/wijzigen/';
        $login = ['aquatech_shopsessie='.$session];

        $this->send($url, 'POST', ['qty:'.$line => 'veel'], $login)->assertStatus(303)->assertHeader('Location', '../?wijziging=invalid_quantity#wijzigen');
        $this->send($url, 'POST', ['addCode' => 'SPR-1', 'addQty' => '0'], $login)->assertHeader('Location', '../?wijziging=invalid_quantity#wijzigen');
        $this->send($url, 'POST', ['qty:'.$line => '3'], $login)->assertHeader('Location', '../#wijzigen');
        $this->send($url, 'POST', ['qty:'.$line => '5'], ['aquatech_shopsessie='.$this->account('piet@example.nl', 'particulier')])->assertOk()->assertSee('"kind":"no-order-access"', false);
        $this->assertSame(3, DB::table('web_order_lines')->where('id', $line)->value('qty'));

        $this->send($url, 'POST', ['qty:'.$line => '5', 'addCode' => 'spr-1', 'addQty' => '2'], $login)->assertHeader('Location', '../?wijziging=ok#wijzigen');
        $this->assertSame(5, DB::table('web_order_lines')->where('id', $line)->value('qty'));
        $this->assertSame('klant', DB::table('web_order_changes')->where('web_order_id', $id)->value('actor_kind'));
        $this->send($url, 'POST', ['qty:'.$line => '0'], $login)->assertHeader('Location', '../?wijziging=ok#wijzigen');
        $this->assertNull(DB::table('web_order_lines')->where('id', $line)->value('id'));

        DB::table('web_orders')->where('id', $id)->update(['customer_edit_allowed' => false]);
        $this->send($url, 'POST', ['addCode' => 'PIJP-32', 'addQty' => '1'], $login)->assertHeader('Location', '../?wijziging=customer_edit_locked#wijzigen');

        // A guest with the token may reorder but never change.
        $token = 'gst_'.Str::random(40);
        DB::table('web_orders')->where('id', $id)->update(['customer_id' => null, 'customer_edit_allowed' => true, 'guest_token_hash' => WebOrder::hashToken($token)]);
        $this->send($url, 'POST', ['addCode' => 'PIJP-32', 'addQty' => '1'], ['aquatech_gastbestelling='.$id.'.'.$token])->assertOk()->assertSee('"kind":"no-order-access"', false);
    }

    public function test_changes_are_limited_per_minute(): void
    {
        $session = $this->account('jan@example.nl', 'particulier');
        $id = $this->order($session);
        $login = ['aquatech_shopsessie='.$session];
        for ($i = 0; $i < 20; $i++) {
            $this->send('/bestelling/'.$id.'/wijzigen/', 'POST', ['addCode' => 'NIET-BEKEND', 'addQty' => '1'], $login)->assertStatus(303);
        }
        $this->send('/bestelling/'.$id.'/wijzigen/', 'POST', ['addCode' => 'PIJP-32', 'addQty' => '1'], $login)->assertHeader('Location', '../?wijziging=rate_limited#wijzigen');
    }

    public function test_the_owner_sees_the_uploaded_packing_slip_and_nobody_else_does(): void
    {
        $session = $this->account('jan@example.nl');
        $id = $this->order($session);
        $url = '/bestelling/'.$id.'/pakbon.pdf';
        $this->send($url, 'GET', [], ['aquatech_shopsessie='.$session])->assertNotFound()->assertSeeText('Geen pakbon gevonden.');

        DB::table('web_orders')->where('id', $id)->update(['dropshipping' => true, 'dropship_proof_email' => 'ontvanger@example.nl']);
        $pdf = "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
        app(OrderSlips::class)->store(WebOrder::query()->findOrFail($id), $pdf, 1);

        $shown = $this->send($url, 'GET', [], ['aquatech_shopsessie='.$session])->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame($pdf, $shown->getContent());
        $this->assertMatchesRegularExpression('/^inline; filename="Pakbon [A-Za-z0-9._ -]+\.pdf"$/', (string) $shown->headers->get('Content-Disposition'));

        $this->send($url, 'GET')->assertStatus(302)->assertHeader('Location', '../../inloggen/');
        $this->send($url, 'GET', [], ['aquatech_shopsessie='.$this->account('piet@example.nl')])->assertNotFound();
        // An order cookie of a guest does not open it either (only the account of the order).
        $this->send($url, 'GET', [], ['aquatech_shopsessie='.$this->account('kees@example.nl'), 'aquatech_gastbestelling='.$id.'.gst_'.Str::random(40)])->assertNotFound();
    }

    public function test_a_business_customer_asks_a_quote_for_the_cart_with_or_without_project_fields(): void
    {
        $session = $this->account('jan@example.nl');
        $login = 'aquatech_shopsessie='.$session;
        $cart = self::cartCookie([['SPR-1', 2]]);

        // Without login, a private customer or a cart that does not qualify: as the storefront answered.
        $this->send('/winkelwagen/offerte/', 'POST', [], [$cart])->assertStatus(303)->assertHeader('Location', '../../inloggen/');
        $private = $this->account('kees@example.nl', 'particulier');
        $this->send('/winkelwagen/offerte/', 'POST', [], ['aquatech_shopsessie='.$private, $cart])->assertStatus(303)->assertHeader('Location', '../');
        $this->send('/winkelwagen/offerte/', 'POST', [], [$login, self::cartCookie([['PIJP-32', 1]])])->assertStatus(303)->assertHeader('Location', '../');
        $this->send('/winkelwagen/offerte/', 'POST', [], [$login, $cart], ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertForbidden()->assertSeeText('Verzoek van een andere site geweigerd.');
        $this->assertSame(0, DB::table('quotes')->count());

        // The plain button: a draft quote.
        $this->send('/winkelwagen/offerte/', 'POST', [], [$login, $cart])->assertStatus(303)->assertHeader('Location', '../?offerte=ja');
        $this->assertSame(1, DB::table('quotes')->count());

        // The form with a project list that is not the customer's: the form again with its fixed error.
        Http::swap(new Factory);
        Http::fake([
            'ssr.test:13714/*' => fn (ClientRequest $request) => Http::response(['head' => ['<title>x</title>'], 'body' => '<body>'.json_encode(data_get($request->data(), 'props.model.page')).'</body>']),
        ]);
        $form = ['name' => 'Villa', 'project_list_id' => Str::uuid()->toString()];
        $this->send('/winkelwagen/offerte/', 'POST', $form, [$login, self::cartCookie([['SPR-1', 3]])])
            ->assertStatus(422)->assertSee('Die projectlijst bestaat niet (meer)', false)->assertSee('"name":"Villa"', false);
        // The form's model is built here (Melding: TAK-0183): the old storefront is never asked.
        $this->assertSame(1, DB::table('quotes')->count());
    }

    public function test_quote_requests_are_limited_per_account_per_hour(): void
    {
        $login = 'aquatech_shopsessie='.$this->account('jan@example.nl');
        for ($i = 0; $i < 5; $i++) {
            $this->send('/winkelwagen/offerte/', 'POST', [], [$login])->assertStatus(303);
        }
        $this->send('/winkelwagen/offerte/', 'POST', [], [$login])->assertStatus(429)->assertJsonPath('error', 'rate_limited');
    }

    public function test_the_cart_is_saved_as_a_project_list_of_a_business_customer(): void
    {
        $session = $this->account('jan@example.nl');
        $login = 'aquatech_shopsessie='.$session;
        $cart = self::cartCookie([['SPR-1', 2], ['PIJP-32', 5]]);

        $this->send('/winkelwagen/projectlijst/', 'POST', ['name' => 'Villa'], [$cart])->assertStatus(303)->assertHeader('Location', '../../inloggen/');
        $this->send('/winkelwagen/projectlijst/', 'POST', ['name' => 'Villa'], ['aquatech_shopsessie='.$this->account('kees@example.nl', 'particulier'), $cart])->assertStatus(303)->assertHeader('Location', '../');
        $this->send('/winkelwagen/projectlijst/', 'POST', ['name' => 'Villa'], [$login])->assertStatus(303)->assertHeader('Location', '../?projectlijst=leeg');
        $this->send('/winkelwagen/projectlijst/', 'POST', ['name' => '  '], [$login, $cart])->assertStatus(303)->assertHeader('Location', '../?projectlijst=ongeldig');
        $this->assertSame(0, DB::table('shop_project_lists')->count());

        $this->send('/winkelwagen/projectlijst/', 'POST', ['name' => ' Villa '], [$login, $cart])->assertStatus(303)->assertHeader('Location', '../?projectlijst=opgeslagen');
        $this->assertSame('Villa', DB::table('shop_project_lists')->value('name'));
        $this->send('/test/winkelwagen/projectlijst/', 'POST', ['name' => 'Tuin'], [$login, $cart])->assertStatus(303)->assertHeader('Location', '../?projectlijst=opgeslagen');
    }

    public function test_ordering_again_leaves_out_what_is_shown_as_not_deliverable(): void
    {
        $session = $this->account('jan@example.nl', 'particulier');
        $id = $this->order($session);
        DB::table('articles')->where('code', 'PIJP-32')->update(['stock_display' => 'niet_leverbaar']);

        $again = $this->send('/bestelling/'.$id.'/opnieuw/', 'POST', [], ['aquatech_shopsessie='.$session]);
        $again->assertStatus(303)->assertHeader('Location', '../../../winkelwagen/?opnieuw=1&niet=PIJP-32');
        $this->assertSame([['SPR-1', 1]], self::cartOf($again));
    }
}
