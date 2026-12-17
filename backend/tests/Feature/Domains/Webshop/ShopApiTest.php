<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Settings\Settings;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\SettingsPayments;
use App\Domains\Webshop\Orders\ShopAddress;
use App\Domains\Webshop\PaymentOptions;
use App\Domains\Webshop\ShopArticleTerms;
use App\Domains\Webshop\ShopClient;
use App\Domains\Webshop\StockAvailability;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * The API the server-rendered shop calls: catalogue and prices, with the price rules per kind of customer.
 */
final class ShopApiTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        // These tests price without stock; the test on stock sets its own stock (the real one comes from Voorraad).
        $this->app->instance(StockAvailability::class, new NoStockInformation);
    }

    public function test_only_a_valid_shop_token_gets_in(): void
    {
        $this->getJson('/api/shop/catalogue')->assertUnauthorized()->assertJsonPath('code', 'shop_client_unauthenticated');
        $this->getJson('/api/shop/catalogue', ['Authorization' => 'Bearer shp_wrong'])->assertUnauthorized();
        $token = $this->shopToken();
        $this->getJson('/api/shop/catalogue', ['Authorization' => 'Bearer '.$token])->assertOk();
        ShopClient::query()->update(['revoked_at' => now()]);
        $this->getJson('/api/shop/catalogue', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    }

    public function test_catalogue_has_only_published_articles_with_their_prices(): void
    {
        $root = $this->category('Beregening');
        $sprinklers = $this->category('Sproeiers', $root);
        $this->shopArticle('SPR-1', 1000, ['category_id' => $sprinklers->id], ['promo_kind' => 'pct', 'promo_value' => -2000]);
        $this->shopArticle('SPR-2', 2000, ['category_id' => $sprinklers->id, 'business_price_cents' => 1500]);
        $this->shopArticle('HIDDEN', 500, published: false);
        $this->shopArticle('ARCH', 500, ['archived_at' => now()]);
        $this->shopArticle('NOPRICE', 0, ['sale_price_cents' => null]);
        $this->categoryDiscount($root, 1000);

        $response = $this->getJson('/api/shop/catalogue', $this->shopHeaders())->assertOk()->assertJsonCount(2, 'articles');
        $this->assertSame(['SPR-1', 'SPR-2'], array_column((array) $response->json('articles'), 'code'));
        // Private: the promo price, with the regular price struck through.
        $response->assertJsonPath('articles.0.price.excl_cents', 800)
            ->assertJsonPath('articles.0.price.incl_cents', 968)
            ->assertJsonPath('articles.0.price.regular_incl_cents', 1210)
            ->assertJsonPath('articles.0.price.regular_excl_cents', 1000)
            ->assertJsonPath('articles.0.price.promo_percent', 20)
            // Business: 10% category discount from the parent, but never above the private promo price.
            ->assertJsonPath('articles.0.business.category_discount_bp', 1000)
            ->assertJsonPath('articles.0.business.excl_cents', 800)
            // An own business price gets no category discount.
            ->assertJsonPath('articles.1.business.excl_cents', 1500)
            ->assertJsonPath('articles.1.business.category_discount_bp', 0)
            ->assertJsonPath('articles.1.price.regular_incl_cents', null)
            ->assertJsonPath('articles.1.stock.available', null);
        $this->assertCount(2, (array) $response->json('categories'));
    }

    public function test_the_catalogue_says_whether_online_payment_works(): void
    {
        // TAK-0120: the shop on the API offers online payment and ordering as a guest only when the feed says so.
        $online = fn (): mixed => $this->getJson('/api/shop/catalogue', $this->shopHeaders())->assertOk()->json('payments.online');
        $this->assertFalse($online());

        app(Settings::class)->set(SettingsPayments::KEY_SETTING, 'test_key');
        $this->assertFalse($online(), 'without the web address of the shop Mollie cannot return');
        app(Settings::class)->set(ShopAddress::SETTING, 'https://winkel.test/');
        $this->assertTrue($online());

        app(PaymentOptions::class)->save([...app(PaymentOptions::class)->all(), 'online' => false]);
        $this->assertFalse($online(), 'switched off in Beheer');
    }

    public function test_search_keywords_travel_as_search_names_only(): void
    {
        $article = $this->shopArticle('PF-1', 1000);
        ShopArticleTerms::query()->where('article_id', $article->id)->update(['keywords' => ' Pressflow, drukschakelaar,, presflo ']);

        $response = $this->getJson('/api/shop/catalogue', $this->shopHeaders())->assertOk();
        $response->assertJsonPath('articles.0.aliases', ['Pressflow', 'drukschakelaar', 'presflo']);
        $this->assertStringNotContainsString('keywords', (string) $response->getContent());
    }

    public function test_the_catalogue_carries_how_the_stock_is_shown_and_a_sub_article_follows_its_group(): void
    {
        $group = $this->shopArticle('GRP', 1000, ['is_group' => true, 'stock_display' => 'nalevering', 'stock_display_days' => 10]);
        $this->shopArticle('OWN-1', 1000, ['stock_display' => 'niet_leverbaar']);
        $this->shopArticle('PLAIN-1', 1000);
        $this->shopArticle('SUB-1', 1000, ['group_id' => $group->id]);

        $response = $this->getJson('/api/shop/catalogue', $this->shopHeaders())->assertOk();
        /** @var list<array{code: string, stock: array{display: string, display_days: int|null}}> $articles */
        $articles = $response->json('articles');
        $byCode = [];
        foreach ($articles as $article) {
            $byCode[$article['code']] = $article['stock'];
        }
        $this->assertSame('niet_leverbaar', $byCode['OWN-1']['display']);
        $this->assertSame('auto', $byCode['PLAIN-1']['display']);
        $this->assertNull($byCode['PLAIN-1']['display_days']);
        $this->assertSame('nalevering', $byCode['SUB-1']['display']);
        $this->assertSame(10, $byCode['SUB-1']['display_days']);
    }

    public function test_private_customer_pays_the_sale_price_without_category_discount(): void
    {
        $category = $this->category('Sproeiers', $this->category('Beregening'));
        $this->shopArticle('A', 1000, ['category_id' => $category->id]);
        $this->categoryDiscount($category, 1000);

        $this->postJson('/api/shop/prices', ['lines' => [['code' => 'a', 'qty' => 2], ['code' => 'A', 'qty' => 1], ['code' => 'NOPE', 'qty' => 1]]], $this->shopHeaders())
            ->assertOk()
            ->assertJsonPath('customer_group', 'particulier')
            ->assertJsonPath('lines.0.qty', 3)
            ->assertJsonPath('lines.0.unit_incl_cents', 1210)
            ->assertJsonPath('lines.0.discount_bp', 0)
            ->assertJsonPath('lines.0.line_incl_cents', 3630)
            ->assertJsonPath('missing', ['NOPE'])
            ->assertJsonPath('ok', false)
            ->assertJsonPath('totals.incl_cents', 3630)
            ->assertJsonPath('totals.vat_cents', 630);

        // A business customer gets the discount of its price group (Prijsafspraken, ADR 0150).
        $business = $this->customer('zakelijk', ['price_group_id' => $this->priceGroup('Testgroep', [$category->id => -1000])]);
        $this->postJson('/api/shop/prices', ['customer_id' => $business->id, 'lines' => [['code' => 'A', 'qty' => 3]]], $this->customerSession($business))
            ->assertOk()
            ->assertJsonPath('customer_group', 'zakelijk')
            ->assertJsonPath('lines.0.unit_excl_cents', 900)
            ->assertJsonPath('lines.0.discount_source', 'categorie')
            ->assertJsonPath('totals.prices_excl', true)
            ->assertJsonPath('totals.excl_cents', 2700)
            ->assertJsonPath('totals.incl_cents', 3267)
            ->assertJsonPath('ok', true);
    }

    public function test_wholesale_takes_the_highest_discount_and_checks_the_terms(): void
    {
        $category = $this->category('Sproeiers', $this->category('Beregening'));
        $this->shopArticle('W', 1000, ['category_id' => $category->id], ['pack_size' => 5, 'min_qty' => 10, 'price_tiers' => [['min_qty' => 20, 'discount_bp' => 1500]]]);
        $this->categoryDiscount($category, 1000);
        // As converted by migration 0551: the highest of the fixed wholesale discount and the category discount.
        $group = $this->priceGroup('Groothandel 12%', [$category->id => -1200]);
        $wholesale = $this->customer('zakelijk', ['wholesale' => true, 'wholesale_discount_bp' => 1200, 'price_group_id' => $group]);
        $wholesaleHeaders = $this->customerSession($wholesale);
        $prices = fn (int $qty) => $this->postJson('/api/shop/prices', ['customer_id' => $wholesale->id, 'lines' => [['code' => 'W', 'qty' => $qty]]], $wholesaleHeaders);

        $prices(10)->assertOk()->assertJsonPath('wholesale', true)
            ->assertJsonPath('lines.0.discount_bp', 1200)->assertJsonPath('lines.0.discount_source', 'categorie')
            ->assertJsonPath('lines.0.unit_excl_cents', 880)->assertJsonPath('ok', true);
        $prices(20)->assertJsonPath('lines.0.discount_bp', 1500)->assertJsonPath('lines.0.discount_source', 'staffel');
        $prices(7)->assertJsonPath('ok', false)->assertJsonPath('lines.0.wholesale.minimum', 10)
            ->assertJsonPath('lines.0.wholesale.problem', 'Minimaal 10 stuks, en alleen per 5');

        // A private customer in the wholesale list is never a wholesale customer.
        $private = $this->customer('particulier', ['wholesale' => true, 'wholesale_discount_bp' => 1200, 'email' => 'p@example.com']);
        $this->postJson('/api/shop/prices', ['customer_id' => $private->id, 'lines' => [['code' => 'W', 'qty' => 7]]], $this->customerSession($private))
            ->assertJsonPath('wholesale', false)->assertJsonPath('lines.0.unit_incl_cents', 1210)->assertJsonPath('ok', true);
    }

    public function test_packagings_with_and_without_their_own_price(): void
    {
        $article = $this->shopArticle('P', 100);
        $this->packaging($article, 'DOOS', 10);
        $this->packaging($article, 'PAL', 100, ['sale_price_cents' => 9000]);
        $this->packaging($article, 'ZAK', 5, ['audience' => 'groothandel']);

        $this->postJson('/api/shop/prices', ['lines' => [['code' => 'P@DOOS', 'qty' => 2], ['code' => 'P@PAL', 'qty' => 1], ['code' => 'P@ZAK', 'qty' => 1], ['code' => 'P@XX', 'qty' => 1]]], $this->shopHeaders())
            ->assertOk()
            ->assertJsonPath('lines.0.unit_excl_cents', 1000)
            ->assertJsonPath('lines.0.packaging.factor', 10)
            ->assertJsonPath('lines.1.unit_excl_cents', 9000)
            ->assertJsonPath('missing', ['P@ZAK', 'P@XX']);
    }

    public function test_stock_from_the_stock_domain_limits_the_cart(): void
    {
        $article = $this->shopArticle('S', 100);
        $this->packaging($article, 'DOOS', 10);
        $this->app->instance(StockAvailability::class, new class($article->id) implements StockAvailability
        {
            public function __construct(private string $id) {}

            public function available(array $articleIds): array
            {
                return [$this->id => 15];
            }
        });

        $this->postJson('/api/shop/prices', ['lines' => [['code' => 'S', 'qty' => 15]]], $this->shopHeaders())->assertJsonPath('ok', true)->assertJsonPath('lines.0.available', 15);
        $this->postJson('/api/shop/prices', ['lines' => [['code' => 'S', 'qty' => 16]]], $this->shopHeaders())->assertJsonPath('ok', false);
        // One box (10) and 6 pieces: each fits, together they do not.
        $this->postJson('/api/shop/prices', ['lines' => [['code' => 'S@DOOS', 'qty' => 1], ['code' => 'S', 'qty' => 6]]], $this->shopHeaders())
            ->assertJsonPath('lines.0.available', 1)->assertJsonPath('lines.0.enough', false)->assertJsonPath('ok', false);
    }

    public function test_prices_refuse_bad_input_and_unknown_customers(): void
    {
        $headers = $this->shopHeaders();
        $this->postJson('/api/shop/prices', ['lines' => [['code' => 'A', 'qty' => 0]]], $headers)->assertUnprocessable()->assertJsonValidationErrors('lines.0.qty');
        $this->postJson('/api/shop/prices', ['customer_id' => 'x', 'lines' => []], $headers)->assertUnprocessable()->assertJsonValidationErrors('customer_id');
        $this->postJson('/api/shop/prices', [], $headers)->assertUnprocessable()->assertJsonValidationErrors('lines');
        $own = $this->customer('zakelijk');
        $session = $this->customerSession($own);
        $this->postJson('/api/shop/prices', ['customer_id' => '019b0000-0000-7000-8000-000000000000', 'lines' => []], $session)->assertNotFound();

        // A customer of another organisation is unknown here.
        $foreign = $this->customer('zakelijk');
        DB::table('customers')->where('id', $foreign->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->postJson('/api/shop/prices', ['customer_id' => $foreign->id, 'lines' => []], $session)->assertNotFound()->assertJsonPath('code', 'customer_not_found');
    }

    public function test_prices_with_a_session_are_only_for_that_sessions_customer(): void
    {
        $this->shopArticle('A', 10000);
        $business = $this->customer('zakelijk');
        $other = $this->customer('zakelijk');
        $lines = ['customer_id' => $business->id, 'lines' => [['code' => 'A', 'qty' => 1]]];

        // The old storefront's call shape: the shop server names the signed-in customer without sending the session
        // (api-web-orders.js priceCart); it keeps the customer's prices, trusted through the shop client token.
        $this->postJson('/api/shop/prices', $lines, $this->shopHeaders())->assertOk()->assertJsonPath('totals.prices_excl', true);
        // A session that does not open an account is refused.
        $this->postJson('/api/shop/prices', $lines, $this->shopHeaders() + ['X-Shop-Session' => 'nep'])->assertUnauthorized()->assertJsonPath('code', 'shop_session_required');
        // Another customer's session answers as an unknown customer.
        $this->postJson('/api/shop/prices', $lines, $this->customerSession($other))->assertNotFound()->assertJsonPath('code', 'customer_not_found');
        // The customer's own session prices with the business terms.
        $this->postJson('/api/shop/prices', $lines, $this->customerSession($business))->assertOk()->assertJsonPath('totals.prices_excl', true);
        // Without customer_id the cart is priced as a guest, with or without a session.
        $this->postJson('/api/shop/prices', ['lines' => [['code' => 'A', 'qty' => 1]]], $this->shopHeaders())->assertOk()->assertJsonPath('totals.prices_excl', false);
    }
}
