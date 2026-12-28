<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Article;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\CatalogueFeed;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\SeoSettings;
use App\Domains\Webshop\ShopArticleTerms;
use App\Domains\Webshop\StockAvailability;
use App\Domains\Webshop\Storefront\Catalogue\ShopSeoFiles;
use App\Domains\Webshop\Storefront\Models\ShopCatalogue;
use App\Domains\Webshop\Storefront\Models\ShopPublicContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * The brand and the title and description for search engines of an article reach the product page and the product feed
 * (Melding: TAK-0462); empty fields give the texts the shop makes itself.
 */
final class ArticleSeoInShopTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        app(SeoSettings::class)->save(true);
        app(Settings::class)->set('shopPublicUrl', 'https://www.aquatechshop.nl');
        Cache::store('file')->flush();
    }

    /**
     * The head of a product page as the SSR server gets it, with its JSON-LD product.
     *
     * @return array{title: mixed, description: mixed, product: mixed}
     */
    private function headOf(string $path): array
    {
        $drawn = null;
        Http::fake(function (ClientRequest $request) use (&$drawn) {
            $drawn = $request->data();

            return Http::response(['head' => ['<title>Product</title>'], 'body' => '<body></body>']);
        });
        $query = (string) parse_url($path, PHP_URL_QUERY);
        parse_str($query, $parsed);
        $response = $this->app->handle(new Request($parsed, [], [], [], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $path, 'QUERY_STRING' => $query, 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'HTTP_USER_AGENT' => 'Mozilla/5.0']));
        $this->assertSame(200, $response->getStatusCode(), $path);
        $jsonLd = data_get($drawn, 'props.model.head.seo.jsonLd');
        $this->assertIsString($jsonLd);

        return [
            'title' => data_get($drawn, 'props.model.head.title'), 'description' => data_get($drawn, 'props.model.head.description'),
            'product' => data_get(json_decode($jsonLd, true), 0),
        ];
    }

    /** The address of the product page of an article code. */
    private function pathOf(string $code): string
    {
        $catalogue = ShopCatalogue::build(app(CatalogueFeed::class)->build(), app(ShopPublicContent::class)->published()['tree']);
        foreach (['products', 'subItemProducts'] as $list) {
            foreach ($catalogue[$list] as $product) {
                if (data_get($product, 'code') === $code) {
                    $slug = data_get($product, 'slug');
                    $this->assertIsString($slug);

                    return '/product/'.$slug.'/';
                }
            }
        }
        $this->fail('No page for '.$code);
    }

    public function test_the_entered_texts_and_brand_are_on_the_product_page(): void
    {
        $this->shopArticle('SPR-1', 1000, ['name' => 'Sproeier rond', 'description' => 'Gewone tekst.'], ['brand' => 'Hunter', 'seo_title' => 'Eigen titel', 'seo_description' => 'Eigen omschrijving.']);

        $head = $this->headOf($this->pathOf('SPR-1'));

        $this->assertSame('Eigen titel', $head['title']);
        $this->assertSame('Eigen omschrijving.', $head['description']);
        $this->assertSame(['@type' => 'Brand', 'name' => 'Hunter'], data_get($head['product'], 'brand'));
        $this->assertSame('Gewone tekst.', data_get($head['product'], 'description'));
    }

    public function test_empty_fields_and_an_old_keyword_list_give_the_texts_of_the_shop(): void
    {
        $this->shopArticle('SPR-1', 1000, ['name' => 'Sproeier rond', 'description' => 'Gewone tekst.'], ['seo_description' => 'sproeier, tuin, gazon']);

        $head = $this->headOf($this->pathOf('SPR-1'));

        $this->assertSame("Sproeier rond \u{2013} Aquatechshop.nl", $head['title']);
        $this->assertSame('Gewone tekst.', $head['description']);
        $this->assertIsArray($head['product']);
        $this->assertArrayNotHasKey('brand', $head['product']);
    }

    public function test_a_packaging_page_keeps_its_own_title_and_description(): void
    {
        $article = $this->shopArticle('SPR-1', 1000, ['name' => 'Sproeier rond'], ['brand' => 'Hunter', 'seo_title' => 'Eigen titel', 'seo_description' => 'Eigen omschrijving.']);
        $this->packaging($article, 'DOOS', 10);

        $head = $this->headOf($this->pathOf('SPR-1').'doos/');

        $this->assertNotSame('Eigen titel', $head['title']);
        $this->assertNotSame('Eigen omschrijving.', $head['description']);
        $this->assertSame('Hunter', data_get($head['product'], 'brand.name'));
    }

    public function test_a_main_product_has_its_own_texts_and_a_sub_article_falls_back_to_its_brand_and_description(): void
    {
        $group = new Article;
        $group->forceFill(['code' => 'GRP', 'name' => 'Slang', 'unit' => 'm', 'vat_rate' => 21, 'is_group' => true, 'options' => [['name' => 'Maat', 'values' => ['16', '20']]]])->save();
        (new ShopArticleTerms)->forceFill(['article_id' => $group->id, 'brand' => 'Rivulis', 'seo_title' => 'Slang per meter', 'seo_description' => 'Slang voor de tuin.'])->save();
        $this->shopArticle('GRP-16', 100, ['name' => 'Slang 16', 'group_id' => $group->id, 'sub_values' => ['Maat' => '16']], ['brand' => 'Netafim', 'seo_title' => 'Slang van 16 mm', 'seo_description' => 'De dunne slang.']);
        $this->shopArticle('GRP-20', 200, ['name' => 'Slang 20', 'group_id' => $group->id, 'sub_values' => ['Maat' => '20']]);

        $main = $this->headOf($this->pathOf('GRP').'?v=GRP-16');
        $this->assertSame(['Slang per meter', 'Slang voor de tuin.', 'Rivulis'], [$main['title'], $main['description'], data_get($main['product'], 'brand.name')]);

        $own = $this->headOf($this->pathOf('GRP-16'));
        $this->assertSame(['Slang van 16 mm', 'De dunne slang.', 'Netafim'], [$own['title'], $own['description'], data_get($own['product'], 'brand.name')]);

        $other = $this->headOf($this->pathOf('GRP-20'));
        $this->assertSame(["Slang 20 \u{2013} Aquatechshop.nl", 'Slang voor de tuin.', 'Rivulis'], [$other['title'], $other['description'], data_get($other['product'], 'brand.name')]);

        $this->assertSame(['GRP-16' => 'Netafim', 'GRP-20' => 'Rivulis'], ShopSeoFiles::brands(app(CatalogueFeed::class)->build()));
    }

    public function test_the_brand_is_in_the_product_feed_and_absent_when_empty(): void
    {
        $product = static fn (string $code): array => ['code' => $code, 'name' => $code, 'slug' => $code, 'image' => 'https://img.test/a.png', 'priceIncl' => 1, 'inStock' => true];

        $xml = ShopSeoFiles::merchantFeedXml('https://www.aquatechshop.nl/', [$product('A'), $product('B')], [], [], ['A' => 'Hunter & Co']);

        $this->assertSame(1, substr_count($xml, '<g:brand>'));
        $this->assertStringContainsString('<g:brand>Hunter &amp; Co</g:brand>', $xml);
    }

    /** Melding: TAK-0546. */
    public function test_a_real_barcode_is_in_the_product_feed_and_a_wrong_one_is_not(): void
    {
        $this->shopArticle('GOED', 100, ['ean' => '8712345678906']);
        $this->shopArticle('KORT', 100, ['ean' => '96385074']);
        $this->shopArticle('FOUT', 100, ['ean' => '8712345678901']);
        $this->shopArticle('LEEG', 100);
        $gtins = ShopSeoFiles::gtins(app(CatalogueFeed::class)->build());
        ksort($gtins);
        $this->assertSame(['GOED' => '8712345678906', 'KORT' => '96385074'], $gtins);

        $product = static fn (string $code): array => ['code' => $code, 'name' => $code, 'slug' => $code, 'image' => 'https://img.test/a.png', 'priceIncl' => 1, 'inStock' => true];
        $items = explode('<item>', ShopSeoFiles::merchantFeedXml('https://www.aquatechshop.nl/', [$product('GOED'), $product('FOUT')], [], [], [], $gtins));
        $this->assertStringContainsString('<g:gtin>8712345678906</g:gtin>', $items[1]);
        $this->assertStringNotContainsString('identifier_exists', $items[1]);
        $this->assertStringNotContainsString('g:gtin', $items[2]);
        $this->assertStringContainsString('<g:identifier_exists>no</g:identifier_exists>', $items[2]);
    }
}
