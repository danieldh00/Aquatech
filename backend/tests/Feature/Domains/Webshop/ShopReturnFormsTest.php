<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Settings\Settings;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Returns\WebReturn;
use App\Domains\Webshop\Storefront\Forms\ReturnFormController;
use App\Domains\Webshop\Storefront\Forms\ShopFormInput;
use App\Domains\Webshop\Storefront\Forms\ShopFormPages;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Orderpick\OrderpickTestHelpers;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\TestCase;

/**
 * The return forms of the shop, handled by Laravel instead of the old storefront (Melding: TAK-0181): asking a return
 * and withdrawing it, with the storefront's texts, statuses, redirects and the order page again on a refusal.
 */
final class ShopReturnFormsTest extends TestCase
{
    use OrderpickTestHelpers, RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    private const string CODE = 'UD.KBI.20.12';

    /** The order page view model the storefront returns: a block Retourneren with one line. */
    private const MODEL = [
        'root' => '../../', 'head' => ['title' => 'Bestelling W1 – Aquatechshop.nl', 'description' => 'x', 'noindex' => true, 'seo' => null], 'scripts' => [],
        'page' => ['kind' => 'order', 'returns' => ['error' => '', 'earlier' => [], 'closedNote' => '', 'form' => [
            'lines' => [['code' => self::CODE, 'name' => 'Koppeling', 'qty' => 3, 'value' => '']],
            'reasons' => [['key' => 'niet_nodig', 'label' => 'Niet meer nodig', 'selected' => false], ['key' => 'verkeerd', 'label' => 'Verkeerd besteld', 'selected' => false]],
            'note' => '', 'until' => 'x',
        ]]],
    ];

    private string $orderId = '';

    private string $token = '';

    protected function setUp(): void
    {
        parent::setUp();
        // These tests prove the path over the old storefront's view model (shopPhpModels off); the native pages have their own tests.
        app(Settings::class)->set('shopPhpModels', false);
        config(['services.storefront.url' => 'http://storefront.test:8081', 'inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        Mail::fake();
        Http::fake([
            'storefront.test:8081/*' => Http::response(self::MODEL, 200, ['X-Shop-View-Model' => '1', 'Cache-Control' => 'no-store']),
            'ssr.test:13714/*' => fn (ClientRequest $request) => Http::response([
                'head' => ['<title>x</title>'],
                'body' => '<body>'.json_encode(data_get($request->data(), 'props.model.page')).'</body>',
            ]),
        ]);
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true]);
    }

    /** A guest order of 3 pieces, shipped completely; the guest token goes into $this->token. */
    private function shippedGuestOrder(): void
    {
        $article = $this->shopArticle(self::CODE, 1000);
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->receive($article, '10');
        $this->orderId = $this->placeOrder([['code' => self::CODE, 'qty' => 3]]);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$this->orderId.'/pick', ['lines' => [['line_id' => $this->lineId($this->orderId, self::CODE), 'qty' => 3]], 'shipment_count' => 0])->assertCreated();
        $this->token = 'gst_'.Str::random(40);
        DB::table('web_orders')->where('id', $this->orderId)->update(['customer_id' => null, 'guest_token_hash' => WebOrder::hashToken($this->token)]);
    }

    /**
     * A form as nginx passes it: raw URI, the body as sent, cookies as one header.
     *
     * @param  list<string>|null  $cookies  Null: the guest cookie of the order.
     * @param  array<string, string>  $server
     * @return TestResponse<Response>
     */
    private function send(string $uri, string $body, ?array $cookies = null, array $server = []): TestResponse
    {
        $cookies ??= ['aquatech_gastbestelling='.$this->orderId.'.'.$this->token];
        $server = [
            'REQUEST_METHOD' => 'POST', 'REQUEST_URI' => $uri, 'QUERY_STRING' => '',
            'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => '203.0.113.9',
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_SEC_FETCH_SITE' => 'same-origin',
            ...($cookies !== [] ? ['HTTP_COOKIE' => implode('; ', $cookies)] : []),
            ...$server,
        ];

        return TestResponse::fromBaseResponse($this->app->handle(new Request([], [], [], [], [], $server, $body)));
    }

    /**
     * The block Retourneren of a drawn order page.
     *
     * @param  TestResponse<Response>  $response
     * @return array<mixed>
     */
    private static function returnsOf(TestResponse $response): array
    {
        $returns = data_get(json_decode(Str::between((string) $response->getContent(), '<body>', '</body>'), true), 'returns');
        self::assertIsArray($returns);

        return $returns;
    }

    private function url(string $rest = 'retour'): string
    {
        return '/bestelling/'.$this->orderId.'/'.$rest;
    }

    public function test_a_guest_asks_a_return_for_a_code_with_dots_and_withdraws_it(): void
    {
        $this->shippedGuestOrder();
        $this->send($this->url(), 'reason=verkeerd&note=Te%20groot%01&qty%3AUD.KBI.20.12=2')
            ->assertStatus(303)->assertHeader('Location', './')->assertHeader('Cache-Control', 'no-store, private');
        $return = WebReturn::query()->where('web_order_id', $this->orderId)->firstOrFail();
        $this->assertSame(['aangevraagd', 'verkeerd', 'Te groot'], [$return->status, $return->reason, $return->note]);
        $this->assertEquals(2, DB::table('web_return_lines')->where('web_return_id', $return->id)->value('requested_qty'));
        // Nothing went to the storefront.
        Http::assertNotSent(fn (ClientRequest $request): bool => str_contains($request->url(), 'storefront.test'));

        $this->send($this->url('retour/'.$return->id.'/intrekken'), '')->assertStatus(303)->assertHeader('Location', '../../');
        $this->assertSame(WebReturn::WITHDRAWN, $return->fresh()?->status);
        // Again: no longer asked, the storefront's text as plain text.
        $this->send($this->url('retour/'.$return->id.'/intrekken'), '')->assertStatus(409)->assertSeeText('Deze retour kan niet meer worden ingetrokken.');
    }

    public function test_a_refusal_shows_the_order_page_again_with_the_values(): void
    {
        $this->shippedGuestOrder();
        $cases = [
            ['reason=&qty%3AUD.KBI.20.12=1', 400, 'Kies een reden voor de retour.'],
            ['reason=verkeerd&qty%3AUD.KBI.20.12=0', 400, 'Kies minstens één artikel om terug te sturen.'],
            ['reason=verkeerd&qty%3AUD.KBI.20.12=4', 409, 'Van '],
            ['reason=verkeerd&qty%3AANDERS=1', 409, 'Artikel ANDERS kan niet (meer) terug.'],
        ];
        foreach ($cases as [$body, $status, $message]) {
            $response = $this->send($this->url(), $body)->assertStatus($status)->assertHeader('Cache-Control', 'no-store, private');
            $this->assertStringContainsString($message, Arr::string(self::returnsOf($response), 'error'));
        }
        $page = $this->send($this->url(), 'reason=verkeerd&note=Kapot&qty%3AUD.KBI.20.12=4')->assertStatus(409);
        $returns = self::returnsOf($page);
        $this->assertSame('4', data_get($returns, 'form.lines.0.value'));
        $this->assertSame([false, true], data_get($returns, 'form.reasons.*.selected'));
        $this->assertSame('Kapot', data_get($returns, 'form.note'));
        // The order page is read with GET and without the form.
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/bestelling/'.$this->orderId.'/' && $request->method() === 'GET' && $request->body() === '');
        Http::assertNotSent(fn (ClientRequest $request): bool => str_contains($request->url(), 'storefront.test') && $request->method() !== 'GET');
        $this->assertSame(0, WebReturn::query()->count());
    }

    public function test_with_page_models_built_here_a_refusal_never_asks_the_storefront(): void
    {
        app(Settings::class)->set('shopPhpModels', true);
        $this->shippedGuestOrder();

        $page = $this->send($this->url(), 'reason=verkeerd&note=Kapot&qty%3AUD.KBI.20.12=4')->assertStatus(409)->assertHeader('Cache-Control', 'no-store, private');

        $returns = self::returnsOf($page);
        $this->assertStringContainsString('Van ', Arr::string($returns, 'error'));
        $this->assertSame('4', data_get($returns, 'form.lines.0.value'));
        $this->assertSame('Kapot', data_get($returns, 'form.note'));
        Http::assertNotSent(fn (ClientRequest $request): bool => str_contains($request->url(), 'storefront.test'));
    }

    public function test_not_shipped_or_past_the_period_is_refused_with_the_storefront_texts(): void
    {
        $this->shippedGuestOrder();
        $this->travel(15)->days();
        $page = $this->send($this->url(), 'reason=verkeerd&qty%3AUD.KBI.20.12=1')->assertStatus(409);
        $this->assertStringContainsString('Een retour moet binnen 14 dagen na verzending worden aangevraagd.', (string) $page->getContent());

        // Without a block on the page (nothing shipped, nothing returned) the message comes with the closed note.
        $returns = ReturnFormController::returnsWith(null, [], 'Een retour kan pas als de bestelling is verzonden.');
        $this->assertSame(['error' => 'Een retour kan pas als de bestelling is verzonden.', 'earlier' => [], 'form' => null, 'closedNote' => 'De termijn van 14 dagen om een retour aan te vragen is verstreken.'], $returns);
    }

    public function test_access_site_ordering_and_the_limit_as_the_storefront(): void
    {
        $this->shippedGuestOrder();
        // Without access: to the login page (no shop session), another site: 403, ordering off: 404.
        $this->send($this->url(), 'reason=verkeerd', [])->assertStatus(303)->assertHeader('Location', '../../inloggen/');
        $this->send($this->url('retour/'.Str::uuid()->toString().'/intrekken'), '', [])->assertStatus(303)->assertHeader('Location', '../../../../inloggen/');
        $this->send($this->url(), 'reason=verkeerd', null, ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertStatus(403)->assertSeeText('Verzoek van een andere site geweigerd.');
        // A return of another order: not found.
        $this->send($this->url('retour/'.Str::uuid()->toString().'/intrekken'), '')->assertNotFound();
        for ($i = 0; $i < ReturnFormController::MAX_PER_HOUR; $i++) {
            $this->send($this->url(), 'reason=verkeerd', null, ['REMOTE_ADDR' => '203.0.113.50']);
        }
        $this->send($this->url(), 'reason=verkeerd', null, ['REMOTE_ADDR' => '203.0.113.50'])->assertStatus(429)->assertSeeText('Te veel aanvragen vanaf dit adres.');
        // Withdrawing has the storefront's router-wide limit of 240 per visitor per minute.
        for ($i = 0; $i < ShopFormPages::VISITOR_MAX_PER_MINUTE; $i++) {
            RateLimiter::hit('shop-form:return-withdraw:'.ShopFormInput::clientKey('203.0.113.51'), 60);
        }
        $this->send($this->url('retour/'.Str::uuid()->toString().'/intrekken'), '', null, ['REMOTE_ADDR' => '203.0.113.51'])->assertStatus(429)->assertJson(['error' => 'rate_limited'])->assertHeader('Retry-After');
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => false]);
        $this->send($this->url(), 'reason=verkeerd')->assertNotFound();
    }
}
