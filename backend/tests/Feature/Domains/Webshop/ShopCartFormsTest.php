<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Settings\Settings;
use App\Domains\Webshop\Insights\FunnelDay;
use App\Domains\Webshop\StockAlerts\StockAlert;
use App\Domains\Webshop\StockAvailability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * The cart forms and the stock alert that moved from the old storefront to Laravel (Melding: TAK-0184): a cart action
 * (POST /winkelwagen/), Vaak samen besteld (POST /winkelwagen/samen/) and POST /voorraadmelding/. Each case is the
 * outcome of the old handler (storefront.js, applyCartAction/cartActionRejected/addCartLines in storefront-cart.js).
 */
final class ShopCartFormsTest extends TestCase
{
    use RefreshDatabase, WebshopTestHelpers;

    /** @var array<string, int> Free stock per article id the shop sees. */
    private array $free = [];

    protected function setUp(): void
    {
        parent::setUp();
        $free = &$this->free;
        $this->app->instance(StockAvailability::class, new class($free) implements StockAvailability
        {
            /** @param array<string, int> $free */
            public function __construct(private array &$free) {}

            public function available(array $articleIds): array
            {
                return array_intersect_key($this->free, array_flip($articleIds));
            }
        });
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        Http::fake([
            'ssr.test:13714/*' => fn (ClientRequest $request) => Http::response(['head' => ['<title>'.Arr::string($request->data(), 'props.model.head.title').'</title>'], 'body' => '<body>'.json_encode(data_get($request->data(), 'props.model.page')).'</body>']),
        ]);
        Cache::store('file')->flush();
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'webshop-voorraadmelding' => true]);
    }

    /**
     * A form as nginx passes it.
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
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_USER_AGENT' => 'Mozilla/5.0',
            ...($cookies !== [] ? ['HTTP_COOKIE' => implode('; ', $cookies)] : []),
            ...$server,
        ];
        parse_str($body, $form);

        return TestResponse::fromBaseResponse($this->app->handle(new Request([], $form, [], [], [], $server, $body)));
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

    /**
     * The cart in the Set-Cookie header.
     *
     * @param  TestResponse<Response>  $response
     * @return list<array{0: string, 1: int}>
     */
    private static function cartOf(TestResponse $response): array
    {
        $header = (string) $response->headers->get('Set-Cookie');
        $value = explode(';', substr($header, strlen('aquatech_winkelwagen=')))[0];
        $list = json_decode((string) base64_decode(strtr($value, '-_', '+/')), true);

        /** @var list<array{0: string, 1: int}> */
        return is_array($list) ? $list : [];
    }

    /** The script that keeps the visitor on the page asks JSON (Melding: TAK-0546); without it nothing changes. */
    public function test_the_script_gets_the_new_number_of_articles_and_a_full_cart_still_redirects(): void
    {
        $cookie = self::cartCookie([['UD.KBI', 3]]);
        $json = ['HTTP_ACCEPT' => 'application/json'];
        $added = $this->send('/winkelwagen/', 'action=add&code=PIJP&qty=2', [$cookie], $json)->assertOk()->assertExactJson(['count' => 5]);
        $this->assertStringContainsString('no-store', (string) $added->headers->get('Cache-Control'));
        $this->assertSame([['UD.KBI', 3], ['PIJP', 2]], self::cartOf($added));
        $this->send('/winkelwagen/', 'action=add&code=UD.KBI&qty=9999', [$cookie], $json)->assertStatus(303)->assertHeader('Location', './?vol=1');
        $this->send('/winkelwagen/', 'action=add&code=PIJP&qty=2', [$cookie], ['HTTP_ACCEPT' => 'text/html,*/*;q=0.8'])->assertStatus(303)->assertHeader('Location', './');
    }

    public function test_cart_actions_change_the_cookie_as_the_storefront_did(): void
    {
        $added = $this->send('/winkelwagen/', 'action=add&code=ud.kbi&qty=3')->assertStatus(303)->assertHeader('Location', './');
        $this->assertSame([['UD.KBI', 3]], self::cartOf($added));
        // One second less when the clock ticks between making and sending the cookie.
        $this->assertMatchesRegularExpression('/^aquatech_winkelwagen=\w+;.*Max-Age=(2592000|2591999); path=\/; httponly; samesite=lax$/i', (string) $added->headers->get('Set-Cookie'));
        $cookie = self::cartCookie([['UD.KBI', 3]]);
        // No or bad quantity adds one; an existing line gets it added.
        $this->assertSame([['UD.KBI', 4], ['PIJP', 1]], self::cartOf($this->send('/winkelwagen/', 'action=add&code=PIJP&qty=x', [self::cartCookie([['UD.KBI', 4]])])));
        $this->assertSame([['UD.KBI', 7]], self::cartOf($this->send('/winkelwagen/', 'action=set&code=UD.KBI&qty=7.9', [$cookie])));
        $this->assertSame([], self::cartOf($this->send('/winkelwagen/', 'action=set&code=UD.KBI&qty=0', [$cookie])));
        $this->assertSame([], self::cartOf($this->send('/winkelwagen/', 'action=remove&code=UD.KBI', [$cookie])));
        $cleared = $this->send('/winkelwagen', 'action=clear', [$cookie])->assertStatus(303);
        $this->assertStringContainsString('Max-Age=0', (string) $cleared->headers->get('Set-Cookie'));
        // Too many pieces: refused, back with ?vol=1 and the cart unchanged.
        $full = $this->send('/winkelwagen/', 'action=add&code=UD.KBI&qty=9999', [$cookie])->assertHeader('Location', './?vol=1');
        $this->assertSame([['UD.KBI', 3]], self::cartOf($full));
        // A set of an article that is not in the cart counts as refused, as cartActionRejected says.
        $this->send('/winkelwagen/', 'action=set&code=ANDERS&qty=2', [$cookie])->assertHeader('Location', './?vol=1');
    }

    public function test_an_added_article_counts_in_the_funnel_except_for_robots(): void
    {
        $this->send('/winkelwagen/', 'action=add&code=A');
        $this->send('/winkelwagen/', 'action=add&code=A', [], ['HTTP_USER_AGENT' => 'curl/8.0']);
        $this->send('/winkelwagen/', 'action=set&code=A&qty=2');
        $this->assertSame(1, (int) FunnelDay::query()->where('step', 'cart_add')->sum('hits'));
    }

    public function test_cart_forms_refuse_another_site_and_need_ordering(): void
    {
        $this->send('/winkelwagen/', 'action=add&code=A', [], ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertStatus(403)->assertSeeText('Verzoek van een andere site geweigerd.');
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => false]);
        $this->send('/winkelwagen/', 'action=add&code=A')->assertNotFound();
        $this->send('/winkelwagen/samen/', 'code=A')->assertNotFound();
        $this->send('/winkelwagen/', 'action=add&code='.str_repeat('A', 5000))->assertStatus(413);
    }

    public function test_together_adds_only_deliverable_articles_one_piece_each(): void
    {
        $inStock = $this->shopArticle('SAMEN-1', 500);
        $soldOut = $this->shopArticle('SAMEN-2', 500);
        $this->free = [$inStock->id => 4, $soldOut->id => 0];
        $response = $this->send('/winkelwagen/samen/', 'code=samen-1&code=SAMEN-2&code=ONBEKEND', [self::cartCookie([['SAMEN-1', 2]])])->assertStatus(303)->assertHeader('Location', '../?zonder=ONBEKEND%2CSAMEN-2');
        $this->assertSame([['SAMEN-1', 3]], self::cartOf($response));
        $nothing = $this->send('/winkelwagen/samen/', 'code=SAMEN-2')->assertHeader('Location', '../?zonder=SAMEN-2');
        $this->assertNull($nothing->headers->get('Set-Cookie'));
        $this->send('/winkelwagen/samen/', 'x=1')->assertHeader('Location', '../');
        $this->send('/winkelwagen/samen/', 'code=SAMEN-1', [self::cartCookie([['SAMEN-1', 9999]])])->assertHeader('Location', '../?vol=1');
    }

    public function test_a_stock_alert_goes_back_to_the_product_page_with_the_outcome(): void
    {
        $article = $this->shopArticle('UIT-1', 500, ['stock_managed' => true]);
        $this->free[$article->id] = 0;
        $slug = 'artikel-uit-1-uit-1';
        $this->send('/voorraadmelding/', 'code=UIT-1&email=jan%40tuin.example')->assertStatus(303)->assertHeader('Location', '../product/'.$slug.'/?melding=ja#voorraadmelding');
        $this->assertTrue(StockAlert::query()->where('email', 'jan@tuin.example')->exists());
        $this->send('/voorraadmelding/', 'code=UIT-1&email=geen')->assertHeader('Location', '../product/'.$slug.'/?melding=fout#voorraadmelding');
        $this->send('/voorraadmelding/', 'code=UIT-1&email=x&website=spam')->assertHeader('Location', '../product/'.$slug.'/?melding=ja#voorraadmelding');
        $this->send('/voorraadmelding/', 'code=ONBEKEND&email=jan%40tuin.example')->assertHeader('Location', '../');
        $this->send('/voorraadmelding/', 'code=UIT-1', [], ['HTTP_SEC_FETCH_SITE' => 'same-site'])->assertStatus(403);
        // Eight an hour per visitor (the storefront's alertLimiter); four were counted above.
        for ($i = 0; $i < 4; $i++) {
            $this->send('/voorraadmelding/', 'code=ONBEKEND');
        }
        $this->send('/voorraadmelding/', 'code=ONBEKEND')->assertStatus(429);
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'webshop-voorraadmelding' => false]);
        $this->send('/voorraadmelding/', 'code=UIT-1&email=jan%40tuin.example', [], ['REMOTE_ADDR' => '203.0.113.99'])->assertHeader('Location', '../');
    }

    public function test_together_also_adds_an_article_without_stock_keeping(): void
    {
        $main = $this->shopArticle('HOOFD', 500);
        $this->shopArticle('PARTNER', 500, ['stock_managed' => false]);
        $this->shopArticle('WEG', 500, ['stock_display' => 'niet_leverbaar']);
        $this->free[$main->id] = 5;
        $response = $this->send('/winkelwagen/samen/', 'code=HOOFD&code=PARTNER&code=WEG')->assertHeader('Location', '../?zonder=WEG');
        $this->assertSame([['HOOFD', 1], ['PARTNER', 1]], self::cartOf($response));
    }
}
