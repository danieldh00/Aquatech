<?php

namespace Tests\Unit\Pariteit;

use App\Domains\Webshop\Storefront\Models\SearchPageModel;
use App\Domains\Webshop\Storefront\Models\ShopCatalogue;
use App\Domains\Webshop\Storefront\Models\ShopPublicContent;
use App\Domains\Webshop\Storefront\Models\ShopQuery;
use Tests\TestCase;

/**
 * Parity of the search page model built in PHP with the old storefront (Melding: TAK-0183): searchRoute in storefront.js
 * (API mode) with searchProducts, the stock filter, the specification filters, the packagings and searchPageModel, on
 * the category feeds of winkelmodellen-lijsten.json with search texts from the feed (whole, partial, misspelt words,
 * codes) and odd ones. One value differs on purpose: with "op voorraad" on, a variant that is out of stock no longer counts
 * in the range of a filter (case 87, Melding: TAK-0392). The golden file comes from the old code itself (scripts/omzetting/pariteit/winkelmodellen.mjs).
 *
 * @phpstan-type Golden array{today: string, version: string, cases: list<array{api: array<string, mixed>, menu: int, feed: int, shop: array<string, mixed>, vatCookie: string, plannerOn: bool, query: string, model: array<string, mixed>}>}
 */
final class WinkelmodellenZoekenTest extends TestCase
{
    public function test_the_search_page_models_match_the_old_shop(): void
    {
        $file = (string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/winkelmodellen-zoeken.json');
        /** @var Golden $golden */
        $golden = json_decode($file, true, 512, JSON_THROW_ON_ERROR);
        $expected = json_decode($file, false, 512, JSON_THROW_ON_ERROR);
        $this->assertInstanceOf(\stdClass::class, $expected);
        $this->assertIsArray($expected->cases);
        /** @var array{menus: list<array<string, mixed>|null>} $main */
        $main = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/winkelmodellen.json'), true, 512, JSON_THROW_ON_ERROR);
        /** @var array{feeds: list<array{articles: list<array<string, mixed>>, specs?: array<string, mixed>|null}>} $lists */
        $lists = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/winkelmodellen-lijsten.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(200, $golden['cases']);
        foreach ($golden['cases'] as $index => $case) {
            $feed = $lists['feeds'][$case['feed']];
            $content = ShopPublicContent::from([...$case['api'], 'menu' => $main['menus'][$case['menu']]]);
            $catalogue = ShopCatalogue::build($feed, $content['tree']);
            /** @var list<array<string, mixed>> $groups */
            $groups = $catalogue['groups'];
            $articles = [];
            foreach ($feed['articles'] as $article) {
                $articles[is_string($article['code'] ?? null) ? $article['code'] : ''] = $article;
            }
            $input = [
                'content' => $content, 'shop' => $case['shop'], 'groups' => $groups, 'catalogue' => $catalogue,
                'plannerOn' => $case['plannerOn'], 'version' => $golden['version'], 'today' => $golden['today'],
            ];
            /** @phpstan-ignore argument.type (the golden flags have the shape of ShopPageState::flags) */
            $model = SearchPageModel::of(ShopQuery::parse($case['query']), $input, ['articles' => $articles, 'specs' => $feed['specs'] ?? null, 'vatChoice' => $case['vatCookie']])['model'];
            $this->assertInstanceOf(\stdClass::class, $expected->cases[$index]);
            foreach ((array) $expected->cases[$index]->model as $key => $value) {
                $this->assertSame(Canonical::json($value), Canonical::json($model[$key] ?? null), "case {$index} ?{$case['query']} {$key}");
            }
            // The page links came later (Melding: TAK-0533); the old page stopped after 60 results.
            $this->assertSame([...array_keys($case['model']), 'pages'], array_keys($model), "case {$index} keys");
        }
    }
}
