<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Klanten\Customer;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\NoOrderStock;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\StockAvailability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\ShopCustomerSession;
use Tests\TestCase;

/**
 * The wholesale window model built in this app instead of by the old storefront (Melding: TAK-0183): only a signed-in
 * wholesale customer gets it (with the prices after the customer's discount, the terms and the last orders without the
 * cancelled ones); a visitor who is not signed in goes to the login page and anyone else gets the 404 page.
 */
final class ShopWholesaleNativePageTest extends TestCase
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
        $this->shopArticle('DR-16', 1000, [], ['pack_size' => 25, 'min_qty' => 50, 'price_tiers' => [['min_qty' => 100, 'discount_bp' => 2000]]]);
        Http::fake([
            'api.pwnedpasswords.com/*' => Http::response('', 200),
            'ssr.test:13714/*' => Http::response(['head' => ['<title>Groothandel</title>'], 'body' => '<body></body>']),
        ]);
    }

    protected function tearDown(): void
    {
        // The catalogue and groups the shop pages cache in the file store must not leak into the next test.
        Cache::store('file')->flush();
        parent::tearDown();
    }

    /** Registers a shop account with a customer; wholesale or not, with a discount in basis points. Returns the session cookie. */
    private function account(string $email, bool $wholesale = true, int $discountBp = 1000): string
    {
        $session = $this->postJson('/api/shop/account/register', [
            'form_ms' => 5000, 'name' => 'Jan Tuin', 'email' => $email, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ], $this->shopHeaders())->assertCreated()->json('session');
        $this->assertIsString($session);
        Customer::query()->where('email', $email)->firstOrFail()->forceFill(['customer_group' => 'zakelijk', 'company_name' => 'Tuin BV', 'wholesale' => $wholesale, 'wholesale_discount_bp' => $discountBp])->save();

        return 'aquatech_shopsessie='.$session;
    }

    /**
     * GET as nginx passes it.
     *
     * @return TestResponse<Response>
     */
    private function visit(string $uri, string $cookie = ''): TestResponse
    {
        return TestResponse::fromBaseResponse($this->app->handle(new Request([], [], [], [], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'QUERY_STRING' => '', 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'HTTP_USER_AGENT' => 'Mozilla/5.0', 'HTTP_COOKIE' => $cookie])));
    }

    /**
     * The model the SSR server was asked to draw for the wholesale page, with its root prefix.
     *
     * @return array{model: array<string, mixed>, rootPrefix: mixed}
     */
    private static function drawn(): array
    {
        $drawn = null;
        Http::assertSent(function (ClientRequest $request) use (&$drawn): bool {
            if (! str_starts_with($request->url(), 'http://ssr.test:13714/render') || $request['component'] !== 'Shop/WholesalePage') {
                return false;
            }
            $drawn = ['model' => data_get($request->data(), 'props.model'), 'rootPrefix' => data_get($request->data(), 'props.rootPrefix')];

            return true;
        });
        self::assertIsArray($drawn);
        self::assertIsArray($drawn['model']);

        /** @var array{model: array<string, mixed>, rootPrefix: mixed} $drawn */
        return $drawn;
    }

    /** Places an order of the customer through the shop API and returns its id. */
    private function order(string $email): string
    {
        $customer = Customer::query()->where('email', $email)->firstOrFail();
        DB::table('customers')->update(['on_account_allowed' => true]);
        $id = $this->postJson('/api/shop/orders', [
            'customer_id' => $customer->id, 'name' => 'Jan Tuin', 'email' => $email,
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'form_ms' => 5000, 'shipping_method' => 'dpd', 'shipping_excl_cents' => 595, 'payment_method' => 'rekening',
            'lines' => [['code' => 'SP-100', 'qty' => 2]],
        ], ShopCustomerSession::headers($this->shopHeaders(), $customer->id))->assertCreated()->json('order.id');
        $this->assertIsString($id);

        return $id;
    }

    public function test_a_wholesale_customer_gets_the_window_built_here(): void
    {
        $login = $this->account('jan@example.nl');
        $kept = $this->order('jan@example.nl');
        $cancelled = $this->order('jan@example.nl');
        WebOrder::query()->whereKey($cancelled)->update(['status' => 'geannuleerd']);

        $this->visit('/groothandel/', $login)->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        $drawn = self::drawn();
        $this->assertSame('', $drawn['rootPrefix']);
        $page = $drawn['model']['page'];
        $this->assertIsArray($page);
        // The fixed discount of the customer card does not count with Prijsafspraken (Melding: TAK-0332): no note about it.
        $this->assertSame(0, $page['discount']);
        $this->assertSame([$kept], array_column(is_array($page['recent']) ? $page['recent'] : [], 'id'));
        $date = data_get($page, 'recent.0.date');
        $this->assertIsString($date);
        $this->assertMatchesRegularExpression('/^\d{2}-\d{2}-\d{4}$/', $date);
        $rows = collect(is_array($page['rows']) ? $page['rows'] : [])->keyBy('code');
        // The prices the cart charges this customer (Prijsafspraken, Melding: TAK-0332): 10.00 at the minimum of 50, the
        // 20% tier from 100; the fixed 10% of the customer card is not applied by the cart, so not shown either.
        $this->assertSame(10, data_get($rows, 'DR-16.price'));
        $this->assertSame([['minQty' => 100, 'price' => 8]], data_get($rows, 'DR-16.tiers'));
        $this->assertSame('per 25, min. 50', data_get($rows, 'DR-16.terms'));
        $this->assertSame(4.5, data_get($rows, 'SP-100.price'));
        $customer = Customer::query()->where('email', 'jan@example.nl')->firstOrFail();
        $cart = $this->postJson('/api/shop/prices', ['customer_id' => $customer->id, 'lines' => [['code' => 'DR-16', 'qty' => 50], ['code' => 'SP-100', 'qty' => 1]]], ShopCustomerSession::headers($this->shopHeaders(), $customer->id))->assertOk();
        $this->assertSame([1000, 450], array_column((array) $cart->json('lines'), 'unit_excl_cents'));
        $this->assertSame('groothandel.js', data_get($drawn['model'], 'scripts.extra'));
    }

    public function test_the_test_address_draws_one_folder_deeper(): void
    {
        $this->visit('/test/groothandel/', $this->account('jan@example.nl'))->assertOk();

        $this->assertSame('../', self::drawn()['rootPrefix']);
    }

    public function test_only_a_signed_in_wholesale_customer_with_ordering_on(): void
    {
        $this->visit('/groothandel/')->assertStatus(302)->assertHeader('Location', '../inloggen/');
        $this->visit('/groothandel/', $this->account('piet@example.nl', false))->assertNotFound();
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => false]);
        $this->visit('/groothandel/', $this->account('kees@example.nl'))->assertNotFound();
    }

    public function test_the_last_five_orders_that_were_not_cancelled_with_their_dutch_day(): void
    {
        $login = $this->account('jan@example.nl');
        $orders = [];
        foreach (range(1, 7) as $day) {
            $orders[$day] = $this->order('jan@example.nl');
            // 23:30 UTC is half past midnight in the Netherlands: the next day.
            WebOrder::query()->whereKey($orders[$day])->update(['created_at' => "2026-01-0{$day} 23:30:00+00"]);
        }
        WebOrder::query()->whereKey([$orders[7], $orders[5]])->update(['status' => 'geannuleerd']);

        $this->visit('/groothandel/', $login)->assertOk();

        $recent = data_get(self::drawn()['model'], 'page.recent');
        $this->assertIsArray($recent);
        $this->assertSame([$orders[6], $orders[4], $orders[3], $orders[2], $orders[1]], array_column($recent, 'id'));
        $this->assertSame('07-01-2026', data_get($recent, '0.date'));
    }
}
