<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Klanten\Customer;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Domains\Webshop\Orders\OrderInvoices;
use App\Domains\Webshop\Orders\PaymentGateway;
use App\Domains\Webshop\Orders\PaymentProviderError;
use App\Domains\Webshop\Orders\ProviderPayment;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderSlip;
use App\Models\User;
use App\Support\Pdf\PdfDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Orderpick\OrderpickTestHelpers;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\TestCase;

/**
 * The visits and forms of an order page that Laravel handles instead of the old storefront (Melding: TAK-0181): the
 * payment redirect, the invoice PDF, the packing slip upload and a guest's account after ordering. Every answer is the
 * one the storefront gave with the webshop API (status, Location, text or JSON message).
 */
final class ShopOrderVisitFormsTest extends TestCase
{
    use OrderpickTestHelpers, RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    private const string CODE = 'SPR-1';

    private const string PASSWORD = 'Tuin-Plan-2026!';

    /** The order page view model the storefront returns: a paid guest order with the account offer. */
    private const array MODEL = [
        'root' => '../../', 'head' => ['title' => 'Bestelling W1 – Aquatechshop.nl', 'description' => 'x', 'noindex' => true, 'seo' => null], 'scripts' => [],
        'shop' => ['captcha' => 'oude-sleutel'],
        'page' => ['kind' => 'order', 'guest' => true, 'accountCreated' => false, 'invoice' => 'F1', 'returns' => null, 'edit' => null,
            'thanksText' => ' We hebben je betaling ontvangen en sturen een bevestiging met de link naar deze bestelling naar jan@example.nl.',
            'accountOffer' => ['email' => 'jan@example.nl', 'error' => '']],
    ];

    private string $orderId = '';

    private string $token = '';

    /** What the fake payment provider does: 'open' gives a payment page, 'down' fails. */
    private string $provider = 'open';

    private int $payments = 0;

    /** The view model requests that reached the storefront. */
    private int $modelReads = 0;

    protected function setUp(): void
    {
        parent::setUp();
        // These tests prove the path over the old storefront's view model (shopPhpModels off); the native pages have their own tests.
        app(Settings::class)->set('shopPhpModels', false);
        config(['services.storefront.url' => 'http://storefront.test:8081', 'inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        Mail::fake();
        Http::fake([
            'storefront.test:8081/*' => function (ClientRequest $request) {
                $this->modelReads++;
                self::assertSame('GET', $request->method());

                return Http::response(self::MODEL, 200, ['X-Shop-View-Model' => '1', 'Cache-Control' => 'no-store']);
            },
            'ssr.test:13714/*' => fn (ClientRequest $request) => Http::response([
                'head' => ['<title>x</title>'],
                'body' => '<body>'.json_encode(['shop' => data_get($request->data(), 'props.model.shop'), 'page' => data_get($request->data(), 'props.model.page')]).'</body>',
            ]),
            // The leaked-password check of the password rules: nothing found.
            '*' => Http::response('', 200),
        ]);
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'webshop-gast' => true]);
        app(Settings::class)->set('shopPublicUrl', 'https://shop.test/');
        $test = $this;
        $this->app->instance(PaymentGateway::class, new class($test) implements PaymentGateway
        {
            public function __construct(private readonly ShopOrderVisitFormsTest $test) {}

            public function available(): bool
            {
                return true;
            }

            public function create(WebOrder $order, string $redirectUrl, string $webhookUrl): ProviderPayment
            {
                return $this->test->providerPayment($order);
            }

            public function fetch(string $providerId): ?ProviderPayment
            {
                return null;
            }
        });
        $article = $this->shopArticle(self::CODE, 1000);
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->receive($article, '10');
    }

    /** The payment the fake provider makes. */
    public function providerPayment(WebOrder $order): ProviderPayment
    {
        if ($this->provider === 'down') {
            throw new PaymentProviderError('Mollie is down');
        }
        $this->payments++;

        return new ProviderPayment('tr_'.$this->payments, 'open', $order->total_incl_cents, 'https://www.mollie.com/checkout/'.$this->payments, $order->id);
    }

    /** A guest order paid online; the guest token goes into $this->token. */
    private function guestOrder(bool $paid = false): void
    {
        $this->orderId = $this->placeOrder([['code' => self::CODE, 'qty' => 1]], ['customer_id' => null, 'payment_method' => 'online']);
        $this->token = 'gst_'.Str::random(40);
        DB::table('web_orders')->where('id', $this->orderId)->update(['customer_id' => null, 'guest_token_hash' => WebOrder::hashToken($this->token), 'name' => 'Jan Tuin', 'email' => 'jan@example.nl',
            ...($paid ? ['pay_status' => WebOrder::PAY_PAID, 'paid_at' => now()] : [])]);
    }

    /**
     * A signed-in customer with a dropshipping order.
     *
     * @return string The shop session.
     */
    private function dropshipOrder(): string
    {
        $user = User::factory()->withRole('klant')->create(['name' => 'Jan Tuin', 'email' => 'jan@example.nl']);
        $customer = $this->customer('zakelijk', ['user_id' => $user->id, 'email' => 'jan@example.nl']);
        $this->orderId = $this->placeOrder([['code' => self::CODE, 'qty' => 1]], ['customer_id' => $customer->id, 'dropshipping' => true, 'dropship_proof_email' => 'ontvanger@example.nl']);

        return app(ShopSessions::class)->start($user);
    }

    /**
     * A request as nginx passes it: raw URI, the body as sent, cookies as one header.
     *
     * @param  list<string>|null  $cookies  Null: the guest cookie of the order.
     * @param  array<string, string>  $server
     * @return TestResponse<Response>
     */
    private function send(string $method, string $uri, string $body = '', ?array $cookies = null, array $server = []): TestResponse
    {
        $cookies ??= ['aquatech_shopgast='.$this->orderId.'.'.$this->token];
        $server = [
            'REQUEST_METHOD' => $method, 'REQUEST_URI' => $uri, 'QUERY_STRING' => '',
            'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => '203.0.113.9',
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_SEC_FETCH_SITE' => 'same-origin',
            'CONTENT_LENGTH' => (string) strlen($body),
            ...($cookies !== [] ? ['HTTP_COOKIE' => implode('; ', $cookies)] : []),
            ...$server,
        ];

        // PHP parses a form body into the request parameters before Laravel sees it; a raw Request does not.
        $fields = [];
        if ($server['CONTENT_TYPE'] === 'application/x-www-form-urlencoded') {
            parse_str($body, $fields);
        }

        return TestResponse::fromBaseResponse($this->app->handle(new Request([], $fields, [], [], [], $server, $body)));
    }

    private function url(string $rest): string
    {
        return '/bestelling/'.$this->orderId.'/'.$rest;
    }

    /**
     * The page part of a drawn order page.
     *
     * @param  TestResponse<Response>  $response
     * @return array<mixed>
     */
    private static function drawn(TestResponse $response): array
    {
        $model = json_decode(Str::between((string) $response->getContent(), '<body>', '</body>'), true);
        self::assertIsArray($model);

        return $model;
    }

    /** A PDF made by the app's own writer, with this many pages. */
    private static function pdf(int $pages = 1): string
    {
        $document = new PdfDocument('Pakbon');
        for ($page = 0; $page < $pages; $page++) {
            $document->addPage();
            $document->text('Pakbon pagina '.($page + 1), 40, 60, 12);
        }

        return $document->output();
    }

    public function test_the_payment_redirect_goes_to_mollie_and_back_like_the_storefront(): void
    {
        $this->guestOrder();
        // Without trailing slash the storefront first adds it.
        $this->send('GET', $this->url('betalen'))->assertStatus(302)->assertHeader('Location', 'betalen/');

        $this->send('GET', $this->url('betalen/'))->assertStatus(302)->assertHeader('Location', 'https://www.mollie.com/checkout/1')->assertHeader('Cache-Control', 'no-store, private');
        // The open payment is reused.
        $this->send('GET', $this->url('betalen/'))->assertHeader('Location', 'https://www.mollie.com/checkout/1');
        $this->assertSame(1, $this->payments);

        DB::table('web_order_payments')->delete();
        $this->provider = 'down';
        $this->send('GET', $this->url('betalen/'))->assertStatus(303)->assertHeader('Location', '../?betaalfout=1');

        DB::table('web_orders')->where('id', $this->orderId)->update(['pay_status' => WebOrder::PAY_PAID, 'paid_at' => now()]);
        $this->send('GET', $this->url('betalen/'))->assertStatus(303)->assertHeader('Location', '../?betaald=1');

        // An order on account cannot be paid online: back to the order.
        DB::table('web_orders')->where('id', $this->orderId)->update(['pay_status' => null, 'paid_at' => null, 'payment_method' => WebOrder::ON_ACCOUNT]);
        $this->send('GET', $this->url('betalen/'))->assertStatus(303)->assertHeader('Location', '../');
    }

    public function test_the_payment_redirect_without_access_ordering_or_over_the_limit(): void
    {
        $this->guestOrder();
        $page = $this->send('GET', $this->url('betalen/'), cookies: []);
        $page->assertOk();
        $this->assertSame('no-order-access', data_get(self::drawn($page), 'page.kind'));
        $this->assertSame(0, $this->payments);

        for ($attempt = 0; $attempt < 40; $attempt++) {
            $this->send('GET', $this->url('betalen/'))->assertStatus(302);
        }
        $this->send('GET', $this->url('betalen/'))->assertStatus(429)->assertSee('Te veel pogingen vanaf dit adres. Probeer het later opnieuw.');

        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => false]);
        $this->send('GET', $this->url('betalen/'))->assertNotFound();
    }

    public function test_the_invoice_pdf_only_with_access_and_a_final_invoice(): void
    {
        $this->guestOrder();
        $invoiceFor = null;
        $this->app->instance(OrderInvoices::class, new class($invoiceFor) implements OrderInvoices
        {
            /** @param  string|null  $orderId  The order that has a final invoice (set by the test). */
            public function __construct(private ?string &$orderId) {}

            public function finalFor(string $orderId): ?array
            {
                return null;
            }

            public function pdfFor(string $orderId): ?array
            {
                return $orderId === $this->orderId ? ['body' => '%PDF-factuur', 'name' => 'Factuur F2026-0001 (kopie).pdf'] : null;
            }

            public function hasOpenSupplement(string $orderId): bool
            {
                return false;
            }
        });
        $this->send('GET', $this->url('factuur.pdf'))->assertNotFound()->assertSee('Geen factuur gevonden.');

        $invoiceFor = $this->orderId;
        $pdf = $this->send('GET', $this->url('factuur.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="Factuur_F2026-0001__kopie_.pdf"');
        $this->assertSame('%PDF-factuur', $pdf->getContent());
        // Without access the answer is the same as without invoice (never the login: it may be a guest's order).
        $this->send('GET', $this->url('factuur.pdf'), cookies: [])->assertNotFound()->assertSee('Geen factuur gevonden.');
    }

    public function test_the_packing_slip_is_rebuilt_and_stored_for_the_owner_only(): void
    {
        $session = $this->dropshipOrder();
        $cookie = ['aquatech_shopsessie='.$session];
        $pdf = ['CONTENT_TYPE' => 'application/pdf'];

        $this->send('POST', $this->url('pakbon'), self::pdf(), [], $pdf)->assertStatus(401)->assertJsonPath('message', 'Log opnieuw in om de pakbon te uploaden.');
        $this->send('POST', $this->url('pakbon'), self::pdf(), $cookie, [...$pdf, 'HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertForbidden();
        $this->send('POST', $this->url('pakbon'), 'geen pdf', $cookie, ['CONTENT_TYPE' => 'text/plain'])->assertStatus(415)->assertJsonPath('message', 'Stuur een PDF-bestand (application/pdf).');
        $this->send('POST', $this->url('pakbon'), 'geen pdf', $cookie, $pdf)->assertStatus(400)->assertJsonPath('message', 'Het bestand is leeg.');
        $this->send('POST', $this->url('pakbon'), str_repeat('x', 100), $cookie, $pdf)->assertStatus(400)->assertJsonPath('message', 'Dit is geen PDF-bestand.');
        $this->send('POST', $this->url('pakbon'), self::pdf(11), $cookie, $pdf)->assertStatus(400)->assertJsonPath('message', "De pakbon heeft te veel pagina's (hoogstens 10).");
        $this->send('POST', $this->url('pakbon'), str_repeat('x', 2 * 1024 * 1024 + 1), $cookie, $pdf)->assertStatus(413)->assertJsonPath('message', 'De pakbon is te groot (hoogstens 2 MB).');

        $this->send('POST', $this->url('pakbon'), self::pdf(2), $cookie, $pdf)->assertOk()->assertExactJson(['ok' => true, 'pages' => 2]);
        $slip = WebOrderSlip::query()->where('web_order_id', $this->orderId)->firstOrFail();
        $this->assertSame(2, $slip->pages);

        // Another customer, or a guest cookie, does not reach the order.
        $other = User::factory()->withRole('klant')->create();
        $this->customer('zakelijk', ['user_id' => $other->id]);
        $this->send('POST', $this->url('pakbon'), self::pdf(), ['aquatech_shopsessie='.app(ShopSessions::class)->start($other)], $pdf)->assertNotFound()->assertJsonPath('message', 'Bestelling niet gevonden.');

        // A printed slip or a handled order is locked.
        $slip->forceFill(['printed_at' => now()])->save();
        $this->send('POST', $this->url('pakbon'), self::pdf(), $cookie, $pdf)->assertStatus(409)->assertJsonPath('message', 'Deze bestelling is al in behandeling of de pakbon is al afgedrukt; de pakbon kan niet meer worden gewijzigd.');
    }

    public function test_a_slip_with_links_and_scripts_loses_them_in_the_rebuild(): void
    {
        $session = $this->dropshipOrder();
        $active = "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R /OpenAction 5 0 R >> endobj\n"
            ."2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n"
            ."3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Annots [4 0 R] /AA << /O 5 0 R >> /Contents 6 0 R >> endobj\n"
            ."4 0 obj << /Type /Annot /Subtype /Link /Rect [0 0 100 100] /A << /S /URI /URI (https://evil.example) >> >> endobj\n"
            ."5 0 obj << /S /JavaScript /JS (app.alert(1)) >> endobj\n"
            ."6 0 obj << /Length 21 >>\nstream\nBT /F1 12 Tf (x) Tj ET\nendstream\nendobj\n"
            ."trailer << /Root 1 0 R >>\n%%EOF\n";
        $this->send('POST', $this->url('pakbon'), $active, ['aquatech_shopsessie='.$session], ['CONTENT_TYPE' => 'application/pdf'])->assertOk()->assertJsonPath('pages', 1);
        $stored = WebOrderSlip::query()->where('web_order_id', $this->orderId)->value('data');
        $this->assertIsString($stored);
        $clean = Crypt::decryptString($stored);
        $this->assertStringContainsString('BT /F1 12 Tf (x) Tj ET', $clean);
        foreach (['/Annots', '/AA', '/OpenAction', '/JavaScript', '/URI', 'evil.example'] as $gone) {
            $this->assertStringNotContainsString($gone, $clean);
        }
    }

    public function test_a_guest_makes_an_account_after_a_paid_order(): void
    {
        $this->guestOrder(paid: true);
        $mismatch = $this->send('POST', $this->url('account'), 'password='.self::PASSWORD.'&password2=anders');
        $mismatch->assertStatus(400);
        $this->assertSame('De wachtwoorden zijn niet gelijk.', data_get(self::drawn($mismatch), 'page.accountOffer.error'));
        // The page carries the captcha key of the new stack (empty here), not the storefront's.
        $this->assertSame('', data_get(self::drawn($mismatch), 'shop.captcha'));
        $weak = $this->send('POST', $this->url('account'), 'password=kort&password2=kort');
        $weak->assertStatus(422);
        $this->assertSame('Wachtwoord moet minstens 12 tekens lang zijn.', data_get(self::drawn($weak), 'page.accountOffer.error'));
        // A filled honeypot looks like success and makes nothing.
        $this->send('POST', $this->url('account'), 'password='.self::PASSWORD.'&password2='.self::PASSWORD.'&website=x')->assertStatus(303)->assertHeader('Location', '../../');

        $made = $this->send('POST', $this->url('account'), 'password='.urlencode(self::PASSWORD).'&password2='.urlencode(self::PASSWORD));
        $made->assertStatus(303)->assertHeader('Location', './?account=1');
        $this->assertStringStartsWith('aquatech_shopsessie=sps_', (string) $made->headers->get('Set-Cookie'));
        $order = WebOrder::query()->findOrFail($this->orderId);
        $this->assertNotNull($order->customer_id);
        $this->assertNull($order->guest_token_hash);
        $this->assertSame('jan@example.nl', Customer::query()->findOrFail($order->customer_id)->email);
    }

    public function test_with_mail_confirmation_the_order_page_shows_the_notice_once(): void
    {
        $this->guestOrder(paid: true);
        $settings = app(Settings::class);
        $settings->set('mailGraphTenantId', 'tuin.example');
        $settings->set('mailGraphClientId', '0193a1c2-7d4e-7f00-8a00-00000000c009');
        $settings->set('mailSender', 'winkel@example.nl');
        $settings->set('mailGraphSecret', 'geheim-van-graph');

        $page = $this->send('POST', $this->url('account'), 'password='.urlencode(self::PASSWORD).'&password2='.urlencode(self::PASSWORD));
        $page->assertOk();
        $this->assertNull($page->headers->get('Set-Cookie'));
        $drawn = self::drawn($page);
        $this->assertTrue(data_get($drawn, 'page.accountCreated'));
        $this->assertFalse(data_get($drawn, 'page.guest'));
        $this->assertNull(data_get($drawn, 'page.accountOffer'));
        $this->assertSame('', data_get($drawn, 'page.invoice'));
        $thanks = data_get($drawn, 'page.thanksText');
        $this->assertIsString($thanks);
        $this->assertStringNotContainsString('met de link', $thanks);
        $this->assertNotNull(WebOrder::query()->findOrFail($this->orderId)->customer_id);
    }

    public function test_the_account_form_only_for_a_paid_guest_order_of_this_browser(): void
    {
        $this->guestOrder();
        // Not paid yet: back to the order page.
        $this->send('POST', $this->url('account'), 'password='.self::PASSWORD.'&password2='.self::PASSWORD)->assertStatus(303)->assertHeader('Location', './');
        DB::table('web_orders')->where('id', $this->orderId)->update(['pay_status' => WebOrder::PAY_PAID, 'paid_at' => now()]);
        $page = $this->send('POST', $this->url('account'), 'password=x&password2=x', cookies: []);
        $page->assertOk();
        $this->assertSame('no-order-access', data_get(self::drawn($page), 'page.kind'));
        $this->send('POST', $this->url('account'), 'password=x&password2=x', server: ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertForbidden();
    }
}
