<?php

namespace Tests\Unit\Pariteit;

use App\Domains\Webshop\Storefront\Models\ContactPageModel;
use App\Domains\Webshop\Storefront\Models\HomePageModel;
use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use App\Domains\Webshop\Storefront\Models\ShopCatalogue;
use App\Domains\Webshop\Storefront\Models\ShopPublicContent;
use Tests\TestCase;

/**
 * Parity of the shop page view models with the old storefront (Melding: TAK-0183): for generated catalogue feeds,
 * published menus, content and visitor flags, the catalogue (products, subartikelen, categories, menu groups, prices,
 * discounts), the published content (site, pages, menu tree) and the contact page model (layout, head, page) built by
 * this app must be what the old storefront built, value for value. The golden file comes from the old code itself
 * (scripts/omzetting/pariteit/winkelmodellen.mjs).
 *
 * Values are compared as canonical JSON (keys sorted): the order of keys does not reach the page, but every value, its
 * type and every missing or extra field does.
 *
 * @phpstan-type Golden array{now: int, today: string, version: string, menus: list<array<string, mixed>|null>, trees: list<list<array<string, mixed>>>, catalogues: list<array{feed: array<string, mixed>, menu: int, catalogue: array<string, mixed>}>, pages: list<array{api: array<string, mixed>, menu: int, content: array<string, mixed>, groups: list<array<string, mixed>>, shop: array<string, mixed>, plannerOn: bool, sent: bool, model: array<string, mixed>}>, cmsFeeds: list<array<string, mixed>>, cmsCases: list<array{api: array<string, mixed>, menu: int, feed: int, shop: array<string, mixed>, plannerOn: bool, route: string, query: string, model: array<string, mixed>|null}>}
 */
final class WinkelmodellenTest extends TestCase
{
    /** @var Golden */
    private array $golden;

    /** The same file with objects kept as objects: the expected values, so an empty object stays {} and an empty list []. */
    private \stdClass $expected;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var Golden $decoded */
        $decoded = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/winkelmodellen.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->golden = $decoded;
        $expected = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/winkelmodellen.json'), false, 512, JSON_THROW_ON_ERROR);
        $this->assertInstanceOf(\stdClass::class, $expected);
        $this->expected = $expected;
    }

    /**
     * An expected value: a step of a string is a field, an int an element of a list.
     */
    private function expected(string|int ...$path): mixed
    {
        $value = $this->expected;
        foreach ($path as $step) {
            $value = match (true) {
                is_string($step) && $value instanceof \stdClass => $value->{$step} ?? null,
                is_int($step) && is_array($value) => $value[$step] ?? null,
                default => null,
            };
        }

        return $value;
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

        return (string) json_encode($sort(json_decode((string) json_encode($value, JSON_THROW_ON_ERROR))), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    public function test_the_published_menu_tree_matches_the_old_shop(): void
    {
        foreach ($this->golden['menus'] as $index => $menu) {
            $content = ShopPublicContent::from(['site' => null, 'menu' => $menu, 'pages' => []]);
            $this->assertSame(self::canonical($this->expected('trees', $index)), self::canonical($content['tree']), "menu {$index}");
        }
    }

    public function test_the_catalogue_matches_the_old_shop(): void
    {
        $this->assertCount(30, $this->golden['catalogues']);
        foreach ($this->golden['catalogues'] as $index => $case) {
            $catalogue = ShopCatalogue::build($case['feed'], $this->golden['trees'][$case['menu']]);
            foreach ((array) $this->expected('catalogues', $index, 'catalogue') as $key => $expected) {
                if ($key === 'featured') {
                    // Deliberately different: the old shop chose these before the pictures were in, so it never had any (ShopFeaturedProductsTest).
                    $this->assertSame([], $expected);

                    continue;
                }
                // The discounts are a map from code to percentage (a Map in the old shop): empty is an empty map.
                $actual = $key === 'discountByCode' ? (object) $catalogue[$key] : $catalogue[$key] ?? null;
                if ($key === 'subItemProducts') {
                    // A variant without its own picture shows that of its main product, on its own page too (Melding: TAK-0634, ArticleImagesShopTest).
                    foreach ((array) $expected as $subItem) {
                        if ($subItem instanceof \stdClass && $subItem->image === '') {
                            $subItem->image = $this->imageInGroup($catalogue['products'], $subItem->code);
                        }
                    }
                }
                $this->assertSame(self::canonical($expected), self::canonical($actual), "case {$index} {$key}");
            }
        }
    }

    /**
     * The picture a variant has in the choice list of its main product, which the old shop filled in already.
     *
     * @param  list<array<string, mixed>>  $products
     */
    private function imageInGroup(array $products, mixed $code): string
    {
        foreach ($products as $product) {
            foreach (is_array($product['subItems'] ?? null) ? $product['subItems'] : [] as $choice) {
                if (is_array($choice) && ($choice['code'] ?? null) === $code) {
                    return is_string($choice['image'] ?? null) ? $choice['image'] : '';
                }
            }
        }

        return '';
    }

    public function test_the_published_content_matches_the_old_shop(): void
    {
        foreach ($this->golden['pages'] as $index => $case) {
            $content = ShopPublicContent::from([...$case['api'], 'menu' => $this->golden['menus'][$case['menu']]]);
            $this->assertSame(self::canonical($this->expected('pages', $index, 'content', 'site')), self::canonical($content['site']), "case {$index} site");
            $this->assertSame(self::canonical($this->expected('pages', $index, 'content', 'pages')), self::canonical($content['pages']), "case {$index} pages");
        }
    }

    public function test_the_contact_page_model_matches_the_old_shop(): void
    {
        $this->assertCount(30, $this->golden['pages']);
        foreach ($this->golden['pages'] as $index => $case) {
            $content = ShopPublicContent::from([...$case['api'], 'menu' => $this->golden['menus'][$case['menu']]]);
            /** @phpstan-ignore argument.type (the golden flags have the shape of ShopPageState::flags) */
            $model = ContactPageModel::of($content, $case['shop'], $case['groups'], [
                'plannerOn' => $case['plannerOn'], 'version' => $this->golden['version'], 'today' => $this->golden['today'],
                'formOn' => true, 'sent' => $case['sent'], 'openedAt' => $this->golden['now'],
            ]);
            foreach ((array) $this->expected('pages', $index, 'model') as $key => $expected) {
                $this->assertSame(self::canonical($expected), self::canonical($model[$key] ?? null), "case {$index} {$key}");
            }
            $this->assertSame(array_keys($case['model']), array_keys($model), "case {$index} keys");
        }
    }

    public function test_the_cms_and_home_page_models_match_the_old_shop(): void
    {
        $this->assertCount(160, $this->golden['cmsCases']);
        foreach ($this->golden['cmsCases'] as $index => $case) {
            $content = ShopPublicContent::from([...$case['api'], 'menu' => $this->golden['menus'][$case['menu']]]);
            $catalogue = ShopCatalogue::build($this->golden['cmsFeeds'][$case['feed']], $content['tree']);
            // The old shop never had featured products (see the catalogue test); the rest of the home page is the same.
            $catalogue['featured'] = [];
            /** @var list<array<string, mixed>> $groups */
            $groups = $catalogue['groups'];
            $input = [
                'content' => $content, 'shop' => $case['shop'], 'groups' => $groups, 'catalogue' => $catalogue,
                'plannerOn' => $case['plannerOn'], 'version' => $this->golden['version'], 'today' => $this->golden['today'],
            ];
            /** @phpstan-ignore argument.type, argument.type (the golden flags have the shape of ShopPageState::flags) */
            $model = $case['route'] === '' ? HomePageModel::of($input) : NativeShopPages::cmsModel($case['route'], $case['query'], $input);
            $label = "case {$index} /{$case['route']}";
            if ($case['model'] === null) {
                $this->assertNull($model, $label);

                continue;
            }
            $this->assertNotNull($model, $label);
            $actual = $case['route'] === '' ? [...$model, 'page' => self::fixedSections((array) $model['page'])] : $model;
            foreach ((array) $this->expected('cmsCases', $index, 'model') as $key => $expected) {
                if ($key === 'scripts' && $expected instanceof \stdClass && $case['route'] !== '') {
                    // The old shop forgot the script of the choice list on a page with an artikelgroep (ADR 0177).
                    $expected->subItems = str_contains((string) json_encode(((array) $model['page'])['blocks'] ?? []), '"subItems":[{');
                }
                if ($key === 'page' && $expected instanceof \stdClass && isset($expected->popular) && $expected->popular instanceof \stdClass && $expected->popular->mode === 'none') {
                    // Without popular products the old page drew nothing; now there is no block at all.
                    $expected->popular = null;
                }
                $this->assertSame(self::canonical($expected), self::canonical($actual[$key] ?? null), "{$label} {$key}");
            }
            $this->assertSame(array_keys($case['model']), array_keys($model), "{$label} keys");
        }
    }

    /**
     * The start page as the old shop had it: fixed sections instead of a list of blocks (ADR 0177). It also proves that the
     * blocks taken over from the old sections stand in the old order.
     *
     * @param  array<array-key, mixed>  $page
     * @return array<string, mixed>
     */
    private static function fixedSections(array $page): array
    {
        $order = ['hero', 'assortment', 'planner', 'popular', 'banners', 'product-columns', 'benefits', 'brands', 'quote', 'business'];
        $sections = [];
        foreach ((array) $page['blocks'] as $block) {
            self::assertIsArray($block);
            self::assertArrayNotHasKey('look', $block);
            $type = $block['type'] ?? null;
            self::assertIsString($type);
            unset($block['type'], $block['main']);
            $sections[$type] = $block;
        }
        self::assertSame(array_values(array_intersect($order, array_keys($sections))), array_keys($sections));
        if ($page['empty'] === true) {
            return ['kind' => 'home', 'empty' => true, 'hero' => $sections['hero'] ?? null];
        }
        self::assertSame(['Assortiment', 'Alles voor jouw project'], [$sections['assortment']['title'] ?? null, $sections['assortment']['text'] ?? null]);

        return [
            'kind' => 'home', 'empty' => false, 'hero' => $sections['hero'] ?? null,
            'tiles' => $sections['assortment']['tiles'] ?? [],
            'popular' => $sections['popular'] ?? null,
            'banners' => $sections['banners']['items'] ?? [],
            'columns' => $sections['product-columns']['items'] ?? [],
            'benefits' => $sections['benefits']['items'] ?? [],
            'brands' => $sections['brands'] ?? null,
            'quote' => $sections['quote'] ?? null,
            'business' => $sections['business'] ?? null,
        ];
    }
}
