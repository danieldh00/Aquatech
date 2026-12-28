<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use App\Domains\Webshop\Storefront\Models\ProductPageModel;
use App\Domains\Webshop\Storefront\Models\SearchPageModel;
use App\Domains\Webshop\Storefront\Models\ShopCatalogue;
use App\Domains\Webshop\Storefront\Models\ShopModelSource;
use App\Domains\Webshop\Storefront\Models\ShopPageState;
use App\Domains\Webshop\Storefront\Models\ShopPublicContent;
use App\Domains\Webshop\Storefront\Models\ShopQuery;
use App\Domains\Webshop\Storefront\Models\WholesalePageModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * A shop with many articles (Melding: TAK-0533): the search looks at every match, the wholesale window is paged, and a
 * page reads only the part of the catalogue it uses.
 */
final class ShopLargeCatalogueTest extends TestCase
{
    use AnswersWithoutOldShop, RefreshDatabase, WebshopOn;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::store('file')->flush();
    }

    protected function tearDown(): void
    {
        Cache::store('file')->flush();
        parent::tearDown();
    }

    /**
     * A feed with couplings K-001 ... of which the last ten have size 63, the rest 50.
     *
     * @return array<string, mixed>
     */
    private static function feed(int $count): array
    {
        $articles = [];
        for ($number = 1; $number <= $count; $number++) {
            $articles[] = [
                'id' => 'a'.$number, 'code' => sprintf('K-%03d', $number), 'name' => sprintf('Koppeling %03d', $number), 'unit' => 'st', 'category_id' => 'c1', 'spec_category_id' => 'c1',
                'vat_rate' => 21, 'description' => 'Tekst '.$number, 'stock' => ['managed' => true, 'available' => 5], 'price' => ['excl_cents' => 100, 'incl_cents' => 121], 'business' => ['excl_cents' => 100, 'incl_cents' => 121],
                'packagings' => [], 'spec_values' => ['maat' => [$number > $count - 10 ? '63' : '50']],
            ];
        }

        return ['articles' => $articles, 'groups' => [], 'categories' => [['id' => 'c1', 'name' => 'Koppelingen', 'parent_id' => null]],
            'specs' => ['attributes' => [['key' => 'maat', 'name' => 'Maat', 'type' => 'getal', 'unit' => 'mm', 'choices' => []]], 'filters' => ['c1' => [['key' => 'maat', 'mode' => 'steps', 'step' => 1, 'position' => 0]]]]];
    }

    /** @return list<array<string, mixed>> */
    private static function tree(): array
    {
        return app(ShopPublicContent::class)->published()['tree'];
    }

    /**
     * The search page of a catalogue of 450 couplings.
     *
     * @return array<string, mixed>
     */
    private static function searched(string $query): array
    {
        ShopModelSource::store(self::tree(), self::feed(450));
        $source = app(ShopModelSource::class);
        $input = ['content' => $source->content(), 'shop' => app(ShopPageState::class)->flags(Request::create('/')), 'groups' => $source->groups(), 'catalogue' => $source->catalogue(), 'plannerOn' => false, 'version' => '1', 'today' => '2026-12-28'];

        return SearchPageModel::of(ShopQuery::parse($query), $input, [...$source->listFeed(), 'vatChoice' => ''])['model'];
    }

    public function test_the_search_counts_and_filters_every_match_and_has_pages(): void
    {
        $model = self::searched('q=koppeling');
        $this->assertSame(['countText' => '450 producten', 'truncated' => 60], $model['summary']);
        $this->assertStringContainsString('63', (string) json_encode(data_get($model, 'specFilters.groups')));
        $this->assertCount(8, (array) data_get($model, 'pages.links'));
        $this->assertSame('./?q=koppeling&pagina=2', data_get($model, 'pages.nextHref'));

        $last = self::searched('q=koppeling&pagina=99');
        $this->assertCount(30, (array) $last['cards']);
        $this->assertTrue(data_get($last, 'pages.links.7.current'));
        $this->assertSame('', data_get($last, 'pages.nextHref'));
        $this->assertSame(0, data_get($last, 'summary.truncated'));

        $filtered = self::searched('q=koppeling&f-maat=63');
        $this->assertSame('10 producten', data_get($filtered, 'summary.countText'));
        $this->assertNull($filtered['pages']);
    }

    public function test_a_large_wholesale_window_is_searched_and_paged_here(): void
    {
        $catalogue = ShopCatalogue::build(self::feed(450), self::tree());
        $first = WholesalePageModel::choose($catalogue, []);
        $this->assertCount(200, $first['products']);
        $this->assertSame('450 artikelen', $first['list']['countText'] ?? null);
        $this->assertSame('./?pagina=2', $first['list']['pages']['nextHref'] ?? null);

        $category = data_get($catalogue, 'categories.0.slug');
        $this->assertIsString($category);
        $found = WholesalePageModel::choose($catalogue, ['zoek' => ' KOPPELING  k-44 ', 'categorie' => $category, 'pagina' => '3']);
        $this->assertSame('K-440', $found['products'][0]['code']);
        $this->assertCount(10, $found['products']);
        $this->assertNull($found['list']['pages'] ?? null);
        $this->assertSame([], WholesalePageModel::choose($catalogue, ['categorie' => 'weg'])['products']);

        // A small catalogue stays on one page, searched by the browser.
        $this->assertNull(WholesalePageModel::choose(ShopCatalogue::build(self::feed(200), self::tree()), ['zoek' => 'niets'])['list']);
    }

    public function test_a_page_without_products_reads_only_the_menu(): void
    {
        $this->withoutOldShop();
        ShopModelSource::store(self::tree(), self::feed(3));
        $catalogue = ShopModelSource::cacheKey(self::tree()).':catalogue';
        Cache::store('file')->forget($catalogue);

        foreach (['/contact/', '/winkelwagen/', '/over-ons/', '/pagina/privacyverklaring/', '/inloggen/'] as $path) {
            $request = new Request([], [], [], [], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $path, 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost']);
            self::answeredHere(TestResponse::fromBaseResponse($this->app->handle($request)), 200);
            $this->assertNull(Cache::store('file')->get($catalogue), $path.' does not read the catalogue');
        }
        $this->assertFalse(NativeShopPages::showsProducts('pagina/gewoon/', [['slug' => 'gewoon', 'blocks' => [['type' => 'text']]]]));
        foreach ([['blocks' => [['type' => 'products']]], ['codes' => ['K-001']], ['categories' => ['koppelingen']]] as $page) {
            $this->assertTrue(NativeShopPages::showsProducts('kennisbank/tips/gewoon/', [['slug' => 'gewoon', ...$page]]));
        }
    }

    public function test_the_product_page_reads_the_details_of_its_own_articles(): void
    {
        ShopModelSource::store(self::tree(), self::feed(40));
        $source = app(ShopModelSource::class);
        $slug = data_get($source->catalogue(), 'products.6.slug');
        $this->assertIsString($slug);
        $codes = ProductPageModel::codes($slug, $source->catalogue());
        $this->assertSame(['K-007'], $codes);

        $feed = $source->productFeed($codes);
        $this->assertSame(['K-007'], array_keys($feed['articles']));
        $this->assertSame('Tekst 7', $feed['product']['details']['K-007']['description']);
        $this->assertSame(['K-007'], array_keys($feed['product']['lead']));
        $this->assertArrayHasKey('carriers', $feed['product']['shipping']);
        $this->assertSame([], ProductPageModel::codes('weg', $source->catalogue()));
    }
}
