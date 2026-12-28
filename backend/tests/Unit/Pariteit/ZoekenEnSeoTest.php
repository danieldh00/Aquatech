<?php

namespace Tests\Unit\Pariteit;

use App\Domains\Webshop\Storefront\Catalogue\ShopSearch;
use App\Domains\Webshop\Storefront\Catalogue\ShopSeoFiles;
use App\Domains\Webshop\Storefront\Models\ShopCatalogue;
use App\Domains\Webshop\Storefront\Models\ShopPublicContent;
use Tests\TestCase;

/**
 * Parity of the search suggestions and the search-engine files with the old storefront (Melding: TAK-0184): for
 * generated catalogue feeds, menus, content and queries, the products found (in their order) and sitemap.xml, llms.txt
 * and productfeed.xml must be what the old storefront made, byte for byte. The golden file comes from the old code
 * itself (scripts/omzetting/pariteit/zoekenenseo.mjs).
 *
 * @phpstan-type Search array{query: string, onlyInStock: bool, limit: int, codes: list<string>, widened: bool}
 * @phpstan-type SeoCase array{feed: array<string, mixed>, menu: int, api: array<string, mixed>, baseUrl: string, ordering: bool, searches: list<Search>, sitemap: string, llms: string, feedXml: string}
 * @phpstan-type Golden array{today: string, menus: list<array<string, mixed>|null>, cases: list<SeoCase>}
 */
final class ZoekenEnSeoTest extends TestCase
{
    /** @var Golden */
    private array $golden;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var Golden $decoded */
        $decoded = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/zoekenenseo.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->golden = $decoded;
    }

    /**
     * The catalogue and content of a case, built by this app.
     *
     * @param  SeoCase  $case
     * @return array{0: array<string, mixed>, 1: array{site: array<mixed>, pages: list<array<string, mixed>>, tree: list<array<string, mixed>>}}
     */
    private function built(array $case): array
    {
        $content = ShopPublicContent::from([...$case['api'], 'menu' => $this->golden['menus'][$case['menu']]]);

        return [ShopCatalogue::build($case['feed'], $content['tree']), $content];
    }

    /**
     * The products of a catalogue.
     *
     * @param  array<string, mixed>  $catalogue
     * @return list<array<string, mixed>>
     */
    private static function products(array $catalogue, string $key): array
    {
        $value = $catalogue[$key] ?? null;

        /** @var list<array<string, mixed>> */
        return is_array($value) ? $value : [];
    }

    public function test_search_finds_the_same_products_in_the_same_order(): void
    {
        $checked = 0;
        foreach ($this->golden['cases'] as $number => $case) {
            [$catalogue] = $this->built($case);
            $index = ShopSearch::index(self::products($catalogue, 'products'));
            foreach ($case['searches'] as $search) {
                $found = ShopSearch::search(self::products($catalogue, 'products'), $search['query'], $search['onlyInStock'], $search['limit']);
                $this->assertSame(
                    ['codes' => $search['codes'], 'widened' => $search['widened']],
                    ['codes' => array_map(static fn (array $product): mixed => $product['code'] ?? null, $found['products']), 'widened' => $found['widened']],
                    "case {$number}, query '{$search['query']}'",
                );
                // With the search texts kept with the catalogue the answer is the same (Melding: TAK-0546).
                $this->assertSame($found, ShopSearch::search(self::products($catalogue, 'products'), $search['query'], $search['onlyInStock'], $search['limit'], $index));
                $checked++;
            }
        }
        $this->assertGreaterThan(100, $checked);
    }

    public function test_kept_search_texts_are_used_and_those_of_other_products_are_not(): void
    {
        $products = [['slug' => 'pomp', 'code' => 'P1', 'name' => 'Pomp'], ['slug' => 'slang', 'code' => 'S1', 'name' => 'Slang']];
        $index = array_map(static fn (array $entry): array => [...$entry, 'candidates' => array_map(
            static fn (array $candidate): array => [...$candidate, 'haystack' => str_replace('slang', 'waterslang', $candidate['haystack'])],
            $entry['candidates'],
        )], ShopSearch::index($products));
        $this->assertSame([$products[1]], ShopSearch::search($products, 'waterslang', index: $index)['products']);

        $this->assertSame([$products[0]], ShopSearch::search([$products[0]], 'pomp', index: $index)['products']);
        $this->assertSame([$products[1]], ShopSearch::search(array_reverse($products), 'slang', index: $index)['products']);
    }

    public function test_sitemap_llms_and_product_feed_are_byte_equal(): void
    {
        foreach ($this->golden['cases'] as $number => $case) {
            [$catalogue, $content] = $this->built($case);
            $pages = ShopSeoFiles::infoPages($content['pages']);
            $packagings = $case['ordering'] ? ShopSeoFiles::publicPackagings($case['feed']) : [];
            $entries = [...ShopSeoFiles::sitemapEntries($catalogue, $pages, $packagings), ...ShopSeoFiles::knowledgeEntries($content['pages'], $this->golden['today'])];
            $groups = self::products($catalogue, 'groups');

            $this->assertSame($case['sitemap'], ShopSeoFiles::sitemapXml($entries, $case['baseUrl']), "sitemap of case {$number}");
            $this->assertSame($case['llms'], ShopSeoFiles::llmsTxt($case['baseUrl'], $content['site'], $groups, $pages), "llms.txt of case {$number}");
            $this->assertSame($case['feedXml'], ShopSeoFiles::merchantFeedXml($case['baseUrl'], self::products($catalogue, 'products'), $groups, ShopSeoFiles::descriptions($case['feed'])), "product feed of case {$number}");
        }
    }

    public function test_search_helpers_match_the_old_rules(): void
    {
        $this->assertSame('cafe extra s 1 2', ShopSearch::normalize('  Café Ëxtra’s 1/2" '));
        $this->assertSame(['kopp', 'kop'], ShopSearch::stemsOf('koppen'));
        $this->assertSame(['kran', 'kraan'], ShopSearch::stemsOf('kranen'));
        $this->assertSame([], ShopSearch::stemsOf('pomp'));
        $this->assertTrue(ShopSearch::withinDistance('druppelsalng', 'druppelslang', 2));
        $this->assertFalse(ShopSearch::withinDistance('pomp', 'pump', 0));
        $this->assertSame(['products' => [], 'widened' => false], ShopSearch::search([['name' => 'x', 'code' => 'X']], ' !? '));
    }
}
