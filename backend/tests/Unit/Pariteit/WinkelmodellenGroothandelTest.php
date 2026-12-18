<?php

namespace Tests\Unit\Pariteit;

use App\Domains\Webshop\Storefront\Models\ShopCatalogue;
use App\Domains\Webshop\Storefront\Models\ShopPublicContent;
use App\Domains\Webshop\Storefront\Models\WholesalePageModel;
use Tests\TestCase;

/**
 * Parity of the wholesale window model built in PHP with the old storefront (Melding: TAK-0183): wholesalePageModel in
 * storefront-vue-wholesale-model.js (orderableProducts, wholesalePrice) on random feeds with wholesale terms and tiers,
 * customer discounts, last orders, the outcome of an action and visitor flags. The golden file comes from the old code
 * itself (scripts/omzetting/pariteit/winkelmodellen.mjs).
 *
 * @phpstan-type Golden array{today: string, version: string, feeds: list<array<string, mixed>>, cases: list<array{api: array<string, mixed>, menu: int, feed: int, shop: array<string, mixed>, plannerOn: bool, discountBp: int, recent: list<array{id: string, number: string, createdAt: string, total: int|float}>, extra: array<string, mixed>|null, model: array<string, mixed>}>}
 */
final class WinkelmodellenGroothandelTest extends TestCase
{
    public function test_the_wholesale_page_models_match_the_old_shop(): void
    {
        $file = (string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/winkelmodellen-groothandel.json');
        /** @var Golden $golden */
        $golden = json_decode($file, true, 512, JSON_THROW_ON_ERROR);
        $expected = json_decode($file, false, 512, JSON_THROW_ON_ERROR);
        $this->assertInstanceOf(\stdClass::class, $expected);
        $this->assertIsArray($expected->cases);
        /** @var array{menus: list<array<string, mixed>|null>} $main */
        $main = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/winkelmodellen.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(120, $golden['cases']);
        foreach ($golden['cases'] as $index => $case) {
            $content = ShopPublicContent::from([...$case['api'], 'menu' => $main['menus'][$case['menu']]]);
            $catalogue = ShopCatalogue::build($golden['feeds'][$case['feed']], $content['tree']);
            /** @var list<array<string, mixed>> $groups */
            $groups = $catalogue['groups'];
            $input = [
                'content' => $content, 'shop' => $case['shop'], 'groups' => $groups, 'catalogue' => $catalogue,
                'plannerOn' => $case['plannerOn'], 'version' => $golden['version'], 'today' => $golden['today'],
            ];
            /** @phpstan-ignore argument.type (the golden file has the shapes of ShopPublicContent and ShopPageState::flags) */
            $model = WholesalePageModel::of($input, $case['discountBp'] / 100, $case['recent'], $case['extra'] ?? []);
            $this->assertInstanceOf(\stdClass::class, $expected->cases[$index]);
            foreach ((array) $expected->cases[$index]->model as $key => $value) {
                $this->assertSame(Canonical::json($value), Canonical::json($model[$key] ?? null), "case {$index} {$key}");
            }
            $this->assertSame(array_keys($case['model']), array_keys($model), "case {$index} keys");
            $this->assertIsArray($model['page']);
            $this->assertIsArray($case['model']['page']);
            $this->assertSame(array_keys($case['model']['page']), array_keys($model['page']), "case {$index} page keys");
        }
    }
}
