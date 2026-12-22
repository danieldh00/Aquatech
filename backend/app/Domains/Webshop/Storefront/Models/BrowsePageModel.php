<?php

namespace App\Domains\Webshop\Storefront\Models;

/**
 * The view model of a main category page (/groep/<slug>/) and a category page (/categorie/<slug>/) (Melding: TAK-0183):
 * a port of browsePageModel in hub/backend/src/webshop/storefront-vue-model.js with what groupRoute/categoryRoute in
 * storefront.js decided before it (the category, its products, the filters from the address, the packagings).
 *
 * @phpstan-import-type Input from CmsPageModel
 * @phpstan-import-type SpecResult from ShopSpecFilters
 * @phpstan-import-type Pair from ShopSpecFilters
 *
 * @phpstan-type Options array{onlyInStock?: bool, min?: ?float, max?: ?float, sort?: string, page?: float, specFilter: array<int|string, mixed>|null, packagings?: bool}
 */
final class BrowsePageModel
{
    /** Products per page (PAGE_SIZE in storefront-pages.js). */
    private const int PAGE_SIZE = 24;

    /** The sort orders of a category page: key in the address and text (SORTS). */
    private const array SORTS = [['key' => '', 'label' => 'Op naam'], ['key' => 'prijs-laag', 'label' => 'Prijs: laag - hoog'], ['key' => 'prijs-hoog', 'label' => 'Prijs: hoog - laag']];

    /** The most GA4 items in one event (MAX_EVENT_ITEMS). */
    private const int MAX_EVENT_ITEMS = 50;

    /**
     * The model of a browse page, or null when the main category or category does not exist (the storefront's 404).
     *
     * @param  string  $kind  'groep' or 'categorie'.
     * @param  string  $slug  The slug from the address.
     * @param  array<int|string, mixed>  $query  The parsed query (ShopQuery).
     * @param  Input  $input  The page inputs.
     * @param  array{articles: array<string, array<string, mixed>>, specs: array<string, mixed>|null, vatChoice: string}  $feed  The feed articles by code, the feed specs and the visitor's VAT choice.
     * @return array<string, mixed>|null
     */
    public static function of(string $kind, string $slug, array $query, array $input, array $feed): ?array
    {
        $catalogue = $input['catalogue'];
        $specFilter = ShopKnowledge::listOf($feed['specs']['attributes'] ?? null) !== [] ? $query : null;
        if ($kind === 'groep') {
            $group = self::find($input['groups'], $slug);

            return $group === null ? null : self::model($group, null, [], ['specFilter' => $specFilter], $input, $feed);
        }
        $category = self::find(ShopKnowledge::listOf($catalogue['categories'] ?? null), $slug);
        if ($category === null) {
            return null;
        }
        $options = [
            'onlyInStock' => ($query['voorraad'] ?? null) === '1',
            'min' => self::priceLimit($query['min'] ?? null), 'max' => self::priceLimit($query['max'] ?? null),
            'sort' => in_array($query['sorteer'] ?? null, ['prijs-laag', 'prijs-hoog'], true) ? $query['sorteer'] : '',
            'page' => self::pageOf($query['pagina'] ?? null),
            'specFilter' => $specFilter,
            'packagings' => true,
        ];
        $inCategory = array_values(array_filter(ShopKnowledge::listOf($catalogue['products'] ?? null), static fn (array $product): bool => ($product['categorySlug'] ?? null) === $category['slug']));
        $group = self::find($input['groups'], JsValue::string($category['groupSlug'] ?? null))
            ?? ['slug' => $category['groupSlug'] ?? null, 'name' => $category['name'] ?? null, 'categories' => [$category], 'count' => $category['count'] ?? null];

        return self::model($group, $category, $inCategory, $options, $input, $feed);
    }

    /**
     * browsePageModel.
     *
     * @param  array<string, mixed>  $group
     * @param  array<string, mixed>|null  $category
     * @param  list<array<string, mixed>>  $products
     * @param  Options  $options
     * @param  Input  $input
     * @param  array{articles: array<string, array<string, mixed>>, specs: array<string, mixed>|null, vatChoice: string}  $feed
     * @return array<string, mixed>
     */
    private static function model(array $group, ?array $category, array $products, array $options, array $input, array $feed): array
    {
        $shop = $input['shop'];
        $onlyInStock = $options['onlyInStock'] ?? false;
        $min = $options['min'] ?? null;
        $max = $options['max'] ?? null;
        $sort = $options['sort'] ?? '';
        $subject = $category ?? $group;
        $children = array_values(array_filter(ShopKnowledge::listOf($category !== null ? ($category['children'] ?? null) : ($group['categories'] ?? null)), static fn (array $child): bool => ! JsValue::truthy($child['hidden'] ?? null)));
        $groupCategories = ShopKnowledge::listOf($group['categories'] ?? null);
        $chain = $category !== null ? (self::chainTo($groupCategories, JsValue::string($category['slug'] ?? null)) ?? [$category]) : [];
        $open = array_map(static fn (array $item): mixed => $item['slug'] ?? null, $chain);
        $narrowed = array_values(array_filter($products, static fn (array $product): bool => (! $onlyInStock || JsValue::truthy($product['inStock'] ?? null))
            && ($min === null || self::shownPrice($shop, $product) >= $min) && ($max === null || self::shownPrice($shop, $product) <= $max)));
        $articleOf = static fn (string $code): ?array => $feed['articles'][$code] ?? null;
        $spec = $options['specFilter'] !== null
            ? ShopSpecFilters::apply($narrowed, $feed['specs'], $articleOf, $options['specFilter'])
            : ['products' => $narrowed, 'params' => [], 'model' => null];
        $params = $spec['params'];
        $state = ['onlyInStock' => $onlyInStock, 'min' => $min, 'max' => $max, 'sort' => $sort, 'params' => $params];
        $link = static fn (array $changes, array $withoutSpecs = []): string => self::link($state, $changes, $withoutSpecs);
        $ordered = $spec['products'];
        if ($sort === 'prijs-laag' || $sort === 'prijs-hoog') {
            $ordered = self::sortByPrice($shop, $ordered, $sort === 'prijs-hoog');
        }
        $total = count($ordered);
        $pageCount = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = (int) min(max(1, $options['page'] ?? 1), $pageCount);
        $shown = array_slice($ordered, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE);
        $packagingsOf = ($options['packagings'] ?? false) === true
            ? ShopListPackagings::of(array_values(array_map(static fn (array $product): string => JsValue::string($product['code'] ?? null), array_filter($shown, static fn (array $product): bool => ShopKnowledge::listOf($product['subItems'] ?? null) === []))), $feed['articles'], $shop, $feed['vatChoice'])
            : [];
        $browsePath = ($category !== null ? 'categorie/'.JsValue::string($category['slug'] ?? null) : 'groep/'.JsValue::string($group['slug'] ?? null)).'/'.($page > 1 ? '?pagina='.$page : '');
        $steps = [['name' => 'Shop', 'path' => ''], ['name' => $group['name'] ?? null, 'path' => 'groep/'.JsValue::string($group['slug'] ?? null).'/'], ...array_map(static fn (array $item): array => ['name' => $item['name'] ?? null, 'path' => 'categorie/'.JsValue::string($item['slug'] ?? null).'/'], $chain)];
        $jsonLd = [[
            '@context' => 'https://schema.org', '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(static fn (array $step, int $index): array => ['@type' => 'ListItem', 'position' => $index + 1, 'name' => $step['name'], 'item' => ShopLayout::absoluteUrl(JsValue::string($shop['baseUrl']), JsValue::string($step['path']))], $steps, array_keys($steps)),
        ]];
        $subjectName = JsValue::string($subject['name'] ?? null);
        $own = JsValue::trim(JsValue::text($subject['seoTitle'] ?? null));
        $title = $own !== '' ? $own : $subjectName." \u{2013} ".ShopLayout::SHOP_NAME;
        $description = JsValue::truthy($subject['seoDescription'] ?? null) ? JsValue::string($subject['seoDescription']) : $subjectName.' van AquaTech Service: '.self::productCount($subject['count'] ?? null).'.';
        $items = [];
        foreach ($shown as $index => $product) {
            $subItems = ShopKnowledge::listOf($product['subItems'] ?? null);
            $items[] = ShopCards::analyticsItem($product, ShopCards::analyticsPrice($shop, $subItems[0] ?? $product), ['listName' => $subject['name'] ?? null, 'index' => $index + 1]);
        }
        $events = JsValue::truthy($shop['analytics']) ? self::listEvents($subjectName, $items) : '';
        $hiddenOf = static fn (bool $withPrices): array => [
            ...($onlyInStock ? [['name' => 'voorraad', 'value' => '1']] : []),
            ...($withPrices && $min !== null ? [['name' => 'min', 'value' => JsValue::numberString($min)]] : []),
            ...($withPrices && $max !== null ? [['name' => 'max', 'value' => JsValue::numberString($max)]] : []),
            ...($sort !== '' ? [['name' => 'sorteer', 'value' => $sort]] : []),
        ];

        return [
            'layout' => ShopLayout::layout($input['content'], $shop, $input['groups'], $input['plannerOn'], $input['version'], $input['today']),
            'head' => [...ShopLayout::head($shop, ['title' => $title, 'description' => $description, 'canonicalPath' => $browsePath, 'ogImage' => '', 'ogType' => 'website', 'jsonLd' => $jsonLd], $input['version']), 'events' => $events],
            'root' => '../../',
            'scripts' => ['subItems' => array_filter($shown, static fn (array $product): bool => JsValue::truthy($product['subItems'] ?? null)) !== [] || $packagingsOf !== [], 'productCards' => $shown !== []],
            'group' => ['slug' => $group['slug'] ?? null, 'name' => $group['name'] ?? null],
            'chain' => array_map(static fn (array $item): array => ['slug' => $item['slug'] ?? null, 'name' => $item['name'] ?? null], $chain),
            'hasCategory' => $category !== null,
            'subject' => ['name' => $subject['name'] ?? null, 'intro' => self::intro($subject['intro'] ?? null)],
            'sideTree' => self::sideTree($groupCategories, $open, $category !== null ? JsValue::string($category['slug'] ?? null) : ''),
            'plannerPromo' => preg_match('/beregening/iu', JsValue::text($group['slug'] ?? null).' '.JsValue::text($group['name'] ?? null)) === 1,
            'blocks' => array_map(static fn (array $child): array => ['slug' => $child['slug'] ?? null, 'name' => $child['name'] ?? null, 'image' => self::imageRef($child['image'] ?? null), 'countText' => self::productCount($child['count'] ?? null)], $children),
            'priceForm' => $products !== [] ? [
                'min' => $min === null ? '' : JsValue::numberString($min), 'max' => $max === null ? '' : JsValue::numberString($max),
                'hidden' => [...$hiddenOf(false), ...array_map(static fn (array $pair): array => ['name' => $pair[0], 'value' => $pair[1]], $params)],
                'clearHref' => $min !== null || $max !== null ? $link(['min' => '', 'max' => '']) : '',
            ] : null,
            'specFilters' => $spec['model'] !== null ? [
                'groups' => $spec['model']['groups'],
                'hidden' => $hiddenOf(true),
                'params' => array_map(static fn (array $pair): array => ['name' => $pair[0], 'value' => $pair[1]], $params),
                'chips' => array_map(static fn (array $chip): array => ['label' => $chip['label'], 'href' => $link([], $chip['remove'])], $spec['model']['chips']),
                'clearHref' => $params !== [] ? $link([], $params) : '',
                'resultCount' => $spec['model']['resultCount'],
            ] : null,
            'list' => $products !== [] ? [
                'resultText' => $total > 0 ? 'Resultaat '.(($page - 1) * self::PAGE_SIZE + 1)."\u{2013}".(($page - 1) * self::PAGE_SIZE + count($shown)).' van de '.$total.' '.($total === 1 ? 'resultaat' : 'resultaten') : 'Geen resultaten',
                'onlyInStock' => $onlyInStock,
                'allHref' => $link(['voorraad' => '']),
                'stockHref' => $link(['voorraad' => '1']),
                'sorts' => array_map(static fn (array $item): array => ['label' => $item['label'], 'href' => $link(['sorteer' => $item['key']]), 'current' => $item['key'] === $sort], self::SORTS),
                'empty' => $total === 0,
                'cards' => array_map(static fn (array $product): array => ShopCards::listCard($product, $shop, $packagingsOf[JsValue::string($product['code'] ?? null)] ?? []), $shown),
                'pages' => $pageCount > 1 ? [
                    'links' => array_map(static fn (int $number): array => ['number' => $number, 'href' => $link(['pagina' => $number === 1 ? '' : $number]), 'current' => $number === $page], range(1, $pageCount)),
                    'nextHref' => $page < $pageCount ? $link(['pagina' => $page + 1]) : '',
                ] : null,
            ] : null,
        ];
    }

    /**
     * The address of this page with some filters changed (linkWith in browsePageModel).
     *
     * @param  array{onlyInStock: bool, min: ?float, max: ?float, sort: string, params: list<Pair>}  $state  The filters of the page.
     * @param  array<mixed>  $changes  The changed address parameters ('' = left out).
     * @param  array<mixed>  $withoutSpecs  The specification pairs to leave out.
     */
    private static function link(array $state, array $changes, array $withoutSpecs): string
    {
        $values = ['voorraad' => $state['onlyInStock'] ? '1' : '', 'min' => $state['min'] ?? '', 'max' => $state['max'] ?? '', 'sorteer' => $state['sort'], 'pagina' => '', 'voorbeeld' => '', ...$changes];
        $pairs = [];
        foreach ($values as $key => $value) {
            if ($value !== '' && $value !== null) {
                $pairs[] = $key.'='.JsValue::encode(is_string($value) ? $value : JsValue::numberString(is_int($value) || is_float($value) ? $value : 0));
            }
        }
        $without = [];
        foreach ($withoutSpecs as $pair) {
            if (is_array($pair) && is_string($pair[0] ?? null) && is_string($pair[1] ?? null)) {
                $without[] = [$pair[0], $pair[1]];
            }
        }
        $query = implode('&', array_filter([implode('&', $pairs), ShopSpecFilters::query($state['params'], $without)], static fn (string $part): bool => $part !== ''));

        return './'.($query !== '' ? '?'.$query : '');
    }

    /**
     * The first item with this slug.
     *
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>|null
     */
    private static function find(array $items, string $slug): ?array
    {
        foreach ($items as $item) {
            if (($item['slug'] ?? null) === $slug) {
                return $item;
            }
        }

        return null;
    }

    /**
     * The categories from the top down to the one with this slug (chainTo), or null.
     *
     * @param  list<array<string, mixed>>  $categories
     * @return list<array<string, mixed>>|null
     */
    private static function chainTo(array $categories, string $slug): ?array
    {
        foreach ($categories as $category) {
            if (($category['slug'] ?? null) === $slug) {
                return [$category];
            }
            $below = self::chainTo(ShopKnowledge::listOf($category['children'] ?? null), $slug);
            if ($below !== null) {
                return [$category, ...$below];
            }
        }

        return null;
    }

    /**
     * The side tree: hidden categories left out, subcategories only along the path to the current page (sideTreeOf).
     *
     * @param  list<array<string, mixed>>  $categories
     * @param  list<mixed>  $open
     * @return list<array<string, mixed>>
     */
    private static function sideTree(array $categories, array $open, string $current): array
    {
        $tree = [];
        foreach ($categories as $category) {
            if (JsValue::truthy($category['hidden'] ?? null)) {
                continue;
            }
            $children = array_values(array_filter(ShopKnowledge::listOf($category['children'] ?? null), static fn (array $child): bool => ! JsValue::truthy($child['hidden'] ?? null)));
            $tree[] = ['slug' => $category['slug'] ?? null, 'name' => $category['name'] ?? null, 'current' => ($category['slug'] ?? null) === $current, 'children' => $children !== [] && in_array($category['slug'] ?? null, $open, true) ? self::sideTree($children, $open, $current) : []];
        }

        return $tree;
    }

    /**
     * The intro of a category in parts: paragraphs, and "## " lines as headings.
     *
     * @return list<array{heading: bool, text: string}>
     */
    private static function intro(mixed $intro): array
    {
        $parts = [];
        foreach (preg_split('/\n['.JsValue::SPACE.']*\n/u', JsValue::text($intro)) ?: [] as $part) {
            $part = JsValue::trim($part);
            if ($part !== '') {
                $parts[] = str_starts_with($part, '## ') ? ['heading' => true, 'text' => substr($part, 3)] : ['heading' => false, 'text' => $part];
            }
        }

        return $parts;
    }

    /**
     * The file reference of a Beheer image ('asset:<file>' or 'media:<id>') as parts (imageRefOf).
     *
     * @return array{kind: string, name: string}|null
     */
    private static function imageRef(mixed $reference): ?array
    {
        $parts = explode(':', JsValue::text($reference));
        $kind = $parts[0];
        $name = $parts[1] ?? '';

        return ($kind === 'asset' || $kind === 'media') && $name !== '' ? ['kind' => $kind, 'name' => $name] : null;
    }

    /** "1 product" or "5 producten". */
    private static function productCount(mixed $count): string
    {
        return JsValue::string($count).' '.($count === 1 ? 'product' : 'producten');
    }

    /**
     * Sorts by shown price. Loose subartikel cards of one artikelgroep stay together: the group sorts by its cheapest
     * (laag) or dearest (hoog) card, then by group code, then by the card's own price.
     *
     * @param  array<string, mixed>  $shop
     * @param  list<array<string, mixed>>  $cards
     * @return list<array<string, mixed>>
     */
    private static function sortByPrice(array $shop, array $cards, bool $high): array
    {
        $groupPrice = [];
        foreach ($cards as $card) {
            $groupCode = JsValue::string($card['variantGroup'] ?? null);
            if ($groupCode !== '') {
                $price = self::shownPrice($shop, $card);
                $groupPrice[$groupCode] = isset($groupPrice[$groupCode]) ? ($high ? max($groupPrice[$groupCode], $price) : min($groupPrice[$groupCode], $price)) : $price;
            }
        }
        /** @var \Closure(array<string, mixed>): float $keyOf */
        $keyOf = static fn (array $card): float => $groupPrice[JsValue::string($card['variantGroup'] ?? null)] ?? self::shownPrice($shop, $card);
        usort($cards, static fn (array $left, array $right): int => ($high ? $keyOf($right) <=> $keyOf($left) : $keyOf($left) <=> $keyOf($right))
            ?: strcmp(JsValue::string($left['variantGroup'] ?? null), JsValue::string($right['variantGroup'] ?? null))
            ?: ($high ? self::shownPrice($shop, $right) <=> self::shownPrice($shop, $left) : self::shownPrice($shop, $left) <=> self::shownPrice($shop, $right)));

        return $cards;
    }

    /**
     * The price the visitor sees (shownPriceOf).
     *
     * @param  array<string, mixed>  $shop
     * @param  array<string, mixed>  $item
     */
    private static function shownPrice(array $shop, array $item): float
    {
        $value = $shop['business'] ? ($shop['exclVat'] ? ($item['priceBusiness'] ?? null) : ($item['priceBusinessIncl'] ?? null)) : ($shop['exclVat'] ? ($item['priceExcl'] ?? null) : ($item['priceIncl'] ?? null));

        return is_int($value) || is_float($value) ? (float) $value : NAN;
    }

    /** A price limit from the address (comma or point as decimal sign), or null. */
    private static function priceLimit(mixed $value): ?float
    {
        $amount = is_string($value) && JsValue::trim($value) !== '' ? JsValue::number(preg_replace('/,/', '.', $value, 1) ?? '') : NAN;

        return is_finite($amount) && $amount >= 0 ? $amount : null;
    }

    /** Number.parseInt(pagina, 10) || 1, then Number(...) || 1 in the model. */
    private static function pageOf(mixed $value): float
    {
        $page = JsValue::parseInt($value);

        return is_nan($page) || $page == 0 ? 1.0 : $page;
    }

    /**
     * The GA4 events of a list page as JSON (listEvents + eventsJson).
     *
     * @param  list<array<string, mixed>>  $items
     */
    private static function listEvents(string $listName, array $items): string
    {
        if ($items === []) {
            return '';
        }
        $id = JsValue::slice((string) preg_replace('/[^a-z0-9]+/', '_', mb_strtolower($listName)), 60);

        return JsValue::stringify([['name' => 'view_item_list', 'params' => ['item_list_id' => $id, 'item_list_name' => JsValue::slice($listName, 100), 'items' => array_slice($items, 0, self::MAX_EVENT_ITEMS)]]]);
    }
}
