<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Category;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\ShopPricer;
use App\Domains\Webshop\StockAvailability;
use App\Domains\Webshop\Storefront\Models\ShopModelSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * A signed-in business customer sees in the shop the price the cart charges it: the price of its own Prijsafspraken,
 * not the catalogue price after the old Zakelijke kortingen (Melding: TAK-0332, audit F-02).
 */
final class ShopCustomerPricesTest extends TestCase
{
    use AnswersWithoutOldShop, RefreshDatabase, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        // A catalogue another test left in the file store would hide the articles of this one.
        Cache::store('file')->flush();
        $this->withoutOldShop();
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 200), 'ssr.test:13714/*' => Http::response(['head' => ['<title>x</title>'], 'body' => '<body>drawn</body>'])]);
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true]);
    }

    protected function tearDown(): void
    {
        // The catalogue and the customer prices the shop pages cache in the file store must not leak into the next test.
        Cache::store('file')->flush();
        parent::tearDown();
    }

    /**
     * GET as nginx passes it, with the shop session cookie.
     *
     * @return TestResponse<Response>
     */
    private function visit(string $uri, string $cookie): TestResponse
    {
        return TestResponse::fromBaseResponse($this->app->handle(new Request([], [], [], [], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'QUERY_STRING' => '', 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'HTTP_USER_AGENT' => 'Mozilla/5.0', 'HTTP_COOKIE' => $cookie])));
    }

    /**
     * The model the SSR server was asked to draw for a component.
     *
     * @return array<string, mixed>
     */
    private static function drawn(string $component): array
    {
        $model = null;
        Http::assertSent(function (ClientRequest $request) use (&$model, $component): bool {
            if (! str_starts_with($request->url(), 'http://ssr.test:13714/render') || $request['component'] !== $component) {
                return false;
            }
            $model = data_get($request->data(), 'props.model');

            return true;
        });
        self::assertIsArray($model);

        /** @var array<string, mixed> $model */
        return $model;
    }

    /** The slug of the shop product with this code. */
    private static function slugOf(string $code): string
    {
        $products = app(ShopModelSource::class)->catalogue()['products'] ?? null;
        foreach (is_array($products) ? $products : [] as $product) {
            if (is_array($product) && ($product['code'] ?? null) === $code && is_string($product['slug'] ?? null)) {
                return $product['slug'];
            }
        }
        self::fail("No shop product {$code}");
    }

    public function test_the_product_page_shows_the_price_of_the_cart_not_the_old_category_discount(): void
    {
        $beregening = $this->category('Beregening');
        $article = $this->shopArticle('WC-5919', 1000, ['category_id' => $beregening->id]);
        $this->packaging($article, 'DOOS10', 10);
        // The old Zakelijke kortingen: 30% on the category, which the cart does not apply to a customer with Prijsafspraken.
        $this->categoryDiscount($beregening, 3000);
        $group = $this->priceGroup('Installateur T', [$beregening->id => -1500]);
        $token = $this->postJson('/api/shop/account/register', [
            'form_ms' => 5000, 'name' => 'Jan Tuin', 'email' => 'jan@example.nl', 'password' => 'Tuin-Plan-2026!', 'password_confirmation' => 'Tuin-Plan-2026!',
        ], $this->shopHeaders())->assertCreated()->json('session');
        $this->assertIsString($token);
        $customer = Customer::query()->where('email', 'jan@example.nl')->firstOrFail();
        $customer->forceFill(['customer_group' => 'zakelijk', 'company_name' => 'Tuin BV', 'price_group_id' => $group])->save();
        $cookie = 'aquatech_shopsessie='.$token;

        $cart = $this->postJson('/api/shop/prices', ['customer_id' => $customer->id, 'lines' => [['code' => 'WC-5919', 'qty' => 1], ['code' => 'WC-5919@DOOS10', 'qty' => 1]]], [...$this->shopHeaders(), ShopSessions::HEADER => $token])->assertOk();
        // 10,00 - 15% from the price group; the box is 10 x that.
        $this->assertSame([850, 8500], array_column((array) $cart->json('lines'), 'unit_excl_cents'));

        self::answeredHere($this->visit('/product/'.self::slugOf('WC-5919').'/', $cookie), 200);

        $model = self::drawn('Shop/ProductPage');
        $this->assertSame(8.5, data_get($model, 'shown.priceBusiness'));
        $this->assertSame(10.29, data_get($model, 'shown.priceBusinessIncl'));
        $this->assertSame(85, data_get($model, 'packagings.0.price'));
    }

    /**
     * Melding: TAK-0469: the discounts of the removed screen Zakelijke kortingen stay in the database and change no price a
     * customer sees or pays: loose, per box, at a wholesale tier, with an own business price, on the pages and in an order.
     */
    public function test_stored_category_discounts_change_no_price_of_a_business_customer(): void
    {
        $root = $this->category('Beregening');
        $sprinklers = $this->category('Sproeiers', $root);
        $loose = $this->shopArticle('LOS', 1000, ['category_id' => $sprinklers->id], ['price_tiers' => [['min_qty' => 20, 'discount_bp' => 2000]]]);
        $this->packaging($loose, 'DOOS10', 10);
        $this->shopArticle('EIGEN', 2000, ['category_id' => $sprinklers->id, 'business_price_cents' => 1500]);
        // No rule of the price group reaches this one: the customer pays the sale price.
        $this->shopArticle('KAAL', 700, ['category_id' => $this->category('Pompen')->id]);
        $group = $this->priceGroup('Installateur T', [$root->id => -1500]);
        $installer = $this->customer('zakelijk', ['price_group_id' => $group]);
        $wholesale = $this->customer('zakelijk', ['price_group_id' => $group, 'wholesale' => true, 'wholesale_discount_bp' => 1200, 'email' => 'g@example.nl']);
        $bare = $this->customer('zakelijk', ['email' => 'zonder-groep@example.nl']);

        $lines = array_map(static fn (array $line): array => ['code' => $line[0], 'qty' => $line[1]], [['LOS', 20], ['LOS@DOOS10', 1], ['EIGEN', 1], ['KAAL', 1]]);
        $prices = function () use ($installer, $wholesale, $bare, $lines): array {
            $all = [];
            foreach ([$installer, $wholesale, $bare] as $customer) {
                $profile = app(CustomerDirectory::class)->pricingProfile($customer->id);
                $this->assertNotNull($profile);
                $buyer = Buyer::fromProfile($profile);
                $cart = app(ShopPricer::class)->price($lines, $buyer);
                $all[] = [
                    array_column($cart['lines'], 'unit_excl_cents'), $cart['totals'],
                    app(ShopPricer::class)->customerCatalogue($buyer), app(ShopPricer::class)->unitPrices(['LOS' => [1, 20], 'EIGEN' => [1], 'KAAL' => [1]], $buyer),
                ];
            }

            return $all;
        };

        $before = $prices();
        $this->assertSame([850, 8500, 1500, 700], $before[0][0]);
        $this->assertSame([800, 8500, 1500, 700], $before[1][0]);
        $this->assertSame([1000, 10000, 1500, 700], $before[2][0]);

        foreach (Category::query()->get() as $category) {
            $this->categoryDiscount($category, 5000);
        }
        $this->assertSame($before, $prices());
    }

    public function test_a_guest_keeps_the_catalogue_price(): void
    {
        $beregening = $this->category('Beregening');
        $this->shopArticle('WC-5919', 1000, ['category_id' => $beregening->id]);
        $this->priceGroup('Installateur T', [$beregening->id => -1500]);

        self::answeredHere($this->visit('/product/'.self::slugOf('WC-5919').'/', ''), 200);

        $model = self::drawn('Shop/ProductPage');
        $this->assertNull(data_get($model, 'shown.priceBusiness'));
        $this->assertSame(12.1, data_get($model, 'shown.priceIncl'));
    }

    public function test_an_article_with_an_all_digit_code_gets_the_agreed_price_too(): void
    {
        $beregening = $this->category('Beregening');
        $article = $this->shopArticle('10023', 1000, ['category_id' => $beregening->id]);
        $this->packaging($article, 'DOOS10', 10);
        $group = $this->priceGroup('Installateur T', [$beregening->id => -1500]);
        $customer = $this->customer('zakelijk', ['price_group_id' => $group]);

        $prices = app(ShopPricer::class)->customerCatalogue(Buyer::fromProfile(['group' => 'zakelijk', 'wholesale' => false, 'wholesale_discount_bp' => 0, 'id' => $customer->id, 'price_group_id' => $group]));

        $this->assertSame([10023], array_keys($prices));
        $this->assertSame(850, data_get($prices, '10023.business.excl_cents'));
        $this->assertSame(8500, data_get($prices, '10023.packagings.DOOS10.excl_cents'));
    }
}
