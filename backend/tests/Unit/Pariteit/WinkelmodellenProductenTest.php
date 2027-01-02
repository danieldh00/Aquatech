<?php

namespace Tests\Unit\Pariteit;

use App\Domains\Webshop\Storefront\Models\ProductPageModel;
use App\Domains\Webshop\Storefront\Models\ShopCatalogue;
use App\Domains\Webshop\Storefront\Models\ShopProductFeed;
use App\Domains\Webshop\Storefront\Models\ShopPublicContent;
use App\Domains\Webshop\Storefront\Models\ShopQuery;
use Tests\TestCase;

/**
 * Parity of the product pages of the shop with the old storefront (Melding: TAK-0183): the model of a product page and
 * a packaging page (productRoute + productPageModel, API mode) for generated feeds with descriptions, specifications,
 * PDFs, delivery terms, related articles, delivery methods and packagings, published menus, content (with articles
 * about products) and visitor flags. The golden file comes from the old code itself
 * (scripts/omzetting/pariteit/winkelmodellen.mjs).
 *
 * @phpstan-type Golden array{today: string, version: string, feeds: list<array<string, mixed>>, cases: list<array{api: array<string, mixed>, menu: int, feed: int, shop: array<string, mixed>, vatCookie: string, plannerOn: bool, relatedOn: bool, alertsFeature: bool, slug: string, pack: string|null, query: string, model: array<string, mixed>|null}>}
 */
final class WinkelmodellenProductenTest extends TestCase
{
    /** @var Golden */
    private array $golden;

    /** The same file with objects kept as objects (expected values: an empty object stays {}). */
    private \stdClass $expected;

    /** @var list<array<string, mixed>|null> The published menus of the main golden file. */
    private array $menus;

    protected function setUp(): void
    {
        parent::setUp();
        $file = LeadTimes::inWorkingDays((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/winkelmodellen-producten.json'));
        /** @var Golden $decoded */
        $decoded = json_decode($file, true, 512, JSON_THROW_ON_ERROR);
        $this->golden = $decoded;
        $expected = json_decode($file, false, 512, JSON_THROW_ON_ERROR);
        $this->assertInstanceOf(\stdClass::class, $expected);
        $this->expected = $expected;
        /** @var array{menus: list<array<string, mixed>|null>} $main */
        $main = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/winkelmodellen.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->menus = $main['menus'];
    }

    /**
     * Canonical JSON of a value: keys of objects sorted, lists in their order.
     */
    private static function canonical(mixed $value): string
    {
        $sort = static function (mixed $item) use (&$sort): mixed {
            if (is_object($item)) {
                $item = (array) $item;
                if ($item === []) {
                    return new \stdClass;
                }
            }
            if (! is_array($item)) {
                return $item;
            }
            $item = array_map($sort, $item);
            if (! array_is_list($item)) {
                ksort($item, SORT_STRING);
            }

            return $item;
        };

        return (string) json_encode($sort($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    private static function withoutDays(mixed $text): string
    {
        return (string) preg_replace('/\d+(-\d+)? werkdag(en)?/', 'N werkdagen', is_string($text) ? $text : '');
    }

    /**
     * The old shop also showed an article at the articles in its "Past bij" list. That is gone on purpose (Melding: TAK-0690),
     * so its reverse lists go in as own lists here: everything else of the block is still compared with the old shop.
     *
     * @param  array<string, mixed>  $feed
     * @return array<string, mixed>
     */
    private static function oneWay(array $feed): array
    {
        foreach (['articles', 'groups'] as $part) {
            $rows = is_array($feed[$part] ?? null) ? $feed[$part] : [];
            $feed[$part] = array_map(static fn (mixed $row): mixed => is_array($row) ? [...$row, 'related' => [...(array) ($row['related'] ?? []), ...(array) ($row['fitted_by'] ?? [])]] : $row, $rows);
        }

        return $feed;
    }

    public function test_the_product_page_models_match_the_old_shop(): void
    {
        $this->assertCount(260, $this->golden['cases']);
        $parts = array_map(static fn (array $feed): array => ShopProductFeed::of(self::oneWay($feed)), $this->golden['feeds']);
        foreach ($this->golden['cases'] as $index => $case) {
            $feed = $this->golden['feeds'][$case['feed']];
            $content = ShopPublicContent::from([...$case['api'], 'menu' => $this->menus[$case['menu']]]);
            $catalogue = ShopCatalogue::build($feed, $content['tree']);
            /** @var list<array<string, mixed>> $groups */
            $groups = $catalogue['groups'];
            $articles = [];
            /** @var list<array<string, mixed>> $feedArticles */
            $feedArticles = $feed['articles'];
            foreach ($feedArticles as $article) {
                $articles[is_string($article['code'] ?? null) ? $article['code'] : ''] = $article;
            }
            $input = [
                'content' => $content, 'shop' => $case['shop'], 'groups' => $groups, 'catalogue' => $catalogue,
                'plannerOn' => $case['plannerOn'], 'version' => $this->golden['version'], 'today' => $this->golden['today'],
            ];
            /** @phpstan-ignore argument.type (the golden flags have the shape of ShopPageState::flags) */
            $model = ProductPageModel::of($case['slug'], $case['pack'], ShopQuery::parse($case['query']), $input, ['articles' => $articles, 'product' => $parts[$case['feed']], 'vatChoice' => $case['vatCookie'], 'utcToday' => $this->golden['today']], ['related' => $case['relatedOn'], 'alerts' => $case['alertsFeature']]);
            $label = "case {$index} {$case['slug']}/".($case['pack'] ?? '')."?{$case['query']}";
            if ($case['model'] === null) {
                $this->assertNull($model, $label);

                continue;
            }
            $this->assertNotNull($model, $label);
            $cases = $this->expected->cases;
            $this->assertIsArray($cases);
            $this->assertInstanceOf(\stdClass::class, $cases[$index]);
            $expected = $cases[$index]->model;
            foreach ((array) $expected as $key => $value) {
                if ($key === 'leadText') {
                    // The old shop counted some methods in calendar days, so the number can differ (Melding: TAK-0633; the numbers: LeadTimeShopTest).
                    $this->assertSame(self::withoutDays($value), self::withoutDays($model[$key] ?? null), "{$label} {$key}");

                    continue;
                }
                $actual = self::canonical($model[$key] ?? null);
                $wanted = self::canonical($value);
                if ($key === 'head' && ! str_contains($wanted, '\\"image\\":')) {
                    // A variant without its own picture now has that of its main product for search engines too (Melding: TAK-0634, ArticleImagesShopTest).
                    $actual = (string) preg_replace('/\\\\"image\\\\":\[[^\]]*\],/', '', $actual);
                }
                $this->assertSame($wanted, $actual, "{$label} {$key}");
            }
            $this->assertSame(array_keys($case['model']), array_keys($model), "{$label} keys");
        }
    }
}
