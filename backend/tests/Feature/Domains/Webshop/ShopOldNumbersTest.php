<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\ShopPricer;
use App\Domains\Webshop\StockAvailability;
use App\Domains\Webshop\Storefront\Models\ShopListPackagings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * Which articles a cart line finds and which the shop may sell (Melding: TAK-0533): old numbers after a code change, codes
 * stored in small letters, and articles shown as "Niet leverbaar".
 */
final class ShopOldNumbersTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new class implements StockAvailability
        {
            public function available(array $articleIds): array
            {
                return array_fill_keys($articleIds, 100);
            }
        });
    }

    public function test_a_cart_with_an_old_number_finds_the_article_under_its_new_code(): void
    {
        $article = $this->shopArticle('SPR-1', 1000);
        $this->packaging($article, 'DOOS', 10);
        $alias = $article->aliases()->make(['alias' => 'spr-oud', 'kind' => 'oud']);
        $alias->save();

        $cart = app(ShopPricer::class)->price([['code' => 'SPR-OUD', 'qty' => 2], ['code' => 'spr-oud@doos', 'qty' => 1], ['code' => 'ONBEKEND', 'qty' => 1]], Buyer::guest());

        $this->assertSame(['ONBEKEND'], $cart['missing']);
        $this->assertSame(['SPR-OUD', 'SPR-OUD@DOOS'], array_column($cart['lines'], 'code'));
        $this->assertSame(['SPR-1', 'SPR-1'], array_column($cart['lines'], 'base_code'));
        $this->assertSame(1000, $cart['lines'][0]['unit_excl_cents']);
    }

    public function test_a_code_stored_in_small_letters_is_found(): void
    {
        $article = $this->shopArticle('Kbi.20a', 1000);
        $this->packaging($article, 'DOOS', 10);

        $cart = app(ShopPricer::class)->price([['code' => 'KBI.20A', 'qty' => 1], ['code' => 'Kbi.20a@DOOS', 'qty' => 1]], Buyer::guest());
        $this->assertSame([], $cart['missing']);
        $this->assertSame(['Kbi.20a', 'Kbi.20a'], array_column($cart['lines'], 'base_code'));

        $prices = app(ShopPricer::class)->unitPrices(['Kbi.20a' => [1], 'Kbi.20a@DOOS' => [1]], Buyer::guest());
        $this->assertSame(1000, $prices['Kbi.20a'][1]['excl_cents']);
        $this->assertSame(10000, $prices['Kbi.20a@DOOS'][1]['excl_cents']);
    }

    public function test_an_article_shown_as_not_deliverable_cannot_be_ordered_in_the_shop(): void
    {
        $group = $this->shopArticle('GRP', 1000, ['is_group' => true, 'stock_display' => 'niet_leverbaar']);
        foreach ([$this->shopArticle('WEG1', 1000, ['stock_display' => 'niet_leverbaar']), $this->shopArticle('WEG2', 1000, ['group_id' => $group->id, 'stock_managed' => false])] as $article) {
            $this->packaging($article, 'DOOS', 10);
            $wanted = [['code' => $article->code, 'qty' => 2], ['code' => $article->code.'@DOOS', 'qty' => 1]];
            $cart = app(ShopPricer::class)->price($wanted, Buyer::guest(), inShop: true);
            $this->assertFalse($cart['ok']);
            $this->assertSame([false, false], array_column($cart['lines'], 'enough'));
            $this->assertSame([0, 0], array_column($cart['lines'], 'available'));

            // Staff see what is free in Nieuwe bestelling.
            $staff = app(ShopPricer::class)->price($wanted, Buyer::guest());
            $this->assertTrue($staff['ok']);
        }
        $this->postJson('/api/shop/prices', ['lines' => [['code' => 'WEG1', 'qty' => 1]]], $this->shopHeaders())->assertJsonPath('ok', false);
    }

    public function test_a_packaging_of_an_article_shown_as_not_deliverable_is_not_in_stock(): void
    {
        $article = static fn (string $display): array => ['code' => 'A', 'stock' => ['managed' => true, 'available' => 100, 'display' => $display], 'price' => ['excl_cents' => 100, 'incl_cents' => 121],
            'packagings' => [['code' => 'DOOS', 'name' => 'Doos', 'factor' => 10, 'audience' => 'iedereen', 'price' => ['excl_cents' => 1000, 'incl_cents' => 1210]]]];
        $shop = ['ordering' => true, 'business' => false, 'wholesale' => false, 'staff' => false, 'analytics' => false, 'captcha' => ''];
        foreach (['niet_leverbaar' => false, 'auto' => true] as $display => $inStock) {
            /** @phpstan-ignore argument.type (only the flags this class reads) */
            $choices = ShopListPackagings::of(['A'], ['A' => $article($display)], $shop, '');
            $this->assertSame($inStock, $choices['A'][0]['inStock'] ?? null);
        }
    }
}
