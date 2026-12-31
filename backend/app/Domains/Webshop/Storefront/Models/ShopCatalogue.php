<?php

namespace App\Domains\Webshop\Storefront\Models;

use Collator;
use Normalizer;

/**
 * The shop catalogue as the shop pages read it (Melding: TAK-0183): the products with their slugs, place in the menu tree,
 * prices and stock, the categories and main categories with counts, and the featured products of the start page.
 *
 * A port of the old storefront's catalogFromFeed (hub/backend/src/webshop/api-storefront-data.js) over buildCatalog,
 * arrangeCategories and pickFeatured (storefront-data.js) and placeIn (category-tree.js): the input is the same
 * catalogue feed (CatalogueFeed::build, the API answer the old storefront read) and the menu tree, the output is the
 * same structure, field for field (prices in euros, as the shop pages show them). The parity test compares both on
 * generated feeds (tests/Unit/Pariteit/WinkelmodellenTest, fixture from scripts/omzetting/pariteit/winkelmodellen.mjs).
 * No money is computed here: the prices come from the feed in cents (ADR 0016).
 *
 * @phpstan-type Product array<string, mixed>
 * @phpstan-type GroupRow array{id: mixed, code: mixed, name: mixed, unit: mixed, is_group: true, categories: list<string>|null, aliases: string}
 * @phpstan-type ItemRow array{id: mixed, code: mixed, name: mixed, unit: mixed, is_group: false, group_id: mixed, sub_values: array<mixed>, sub_sort: int|float, stock_managed: bool, on_hand: int|float, sale_price: int|float, vat_rate: mixed, order_pack_size: mixed, order_min_qty: mixed, tiers: list<array<mixed>>, stock_display: mixed, stock_display_days: mixed, stock_display_days_min: mixed, categories: list<string>|null, aliases: string}
 * @phpstan-type PictureFields array{image: string, images?: list<string>}
 * @phpstan-type Catalogue array{products: list<Product>, subItemProducts: list<Product>, categories: list<array<string, mixed>>, groups: list<array<string, mixed>>, featured: list<Product>, bestsellers: list<Product>, discountByCode: array<string, float|int>}
 */
final class ShopCatalogue
{
    use FeedValues;

    /** Category for products without one. */
    private const string FALLBACK_CATEGORY = 'Overig';

    /** Number of featured products on the start page. */
    private const int FEATURED_COUNT = 8;

    /** Number of best sellers on the start page. */
    private const int BESTSELLER_COUNT = 10;

    /**
     * Main categories of the shop: a loose category goes into the first one whose pattern fits its name (order counts),
     * else into Overig.
     */
    private const array GROUPS = [
        ['slug' => 'beregening', 'name' => 'Beregening', 'pattern' => '/sproei|druppel|driptape|beregening|regensensor|computer|verdeler|manifold|magneetklep|kleppenput/iu'],
        ['slug' => 'elektra', 'name' => 'Elektra', 'pattern' => '/^elektra/iu'],
        ['slug' => 'pomp-techniek', 'name' => 'Pomp & techniek', 'pattern' => '/pomp|bronkop|expansievat|aansluitkast|kabel|waterbehandeling|filter|^techniek/iu'],
        ['slug' => 'leidingen-toebehoren', 'name' => 'Leidingen & toebehoren', 'pattern' => '/tyleen|draadfitting|kraan|kranen|koppeling|pvc|leiding|slang|fitting|unidelta|muurplaat/iu'],
    ];

    /** Main category for what fits nowhere. */
    private const array OTHER_GROUP = ['slug' => 'overig', 'name' => 'Overig'];

    /** The new app names the stock display op_voorraad; the shop pages know it as voorraad (TAK-0139, TAK-0156). */
    private const array STOCK_DISPLAY_NAMES = ['op_voorraad' => 'voorraad', 'met_aantal' => 'auto', 'samengesteld' => 'auto'];

    /** An article or group id (uuid). */
    private const string UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    /** A picture hash from the feed (SHA-256, hex); the address takes its first 16 characters. */
    private const string IMAGE_HASH = '/^[0-9a-f]{16,64}$/';

    /** Named HTML entities the old shop reads in names (html-entities.js). */
    private const array NAMED_ENTITIES = [
        'amp' => '&', 'lt' => '<', 'gt' => '>', 'Lt' => '≪', 'Gt' => '≫', 'quot' => '"', 'apos' => "'", 'nbsp' => "\u{00a0}",
        'euro' => '€', 'deg' => '°', 'plusmn' => '±', 'times' => '×', 'frac12' => '½', 'micro' => 'µ', 'sup2' => '²', 'sup3' => '³',
        'ndash' => '–', 'mdash' => '—', 'hellip' => '…', 'lsquo' => '‘', 'rsquo' => '’', 'ldquo' => '“', 'rdquo' => '”', 'prime' => '′', 'Prime' => '″',
        'eacute' => 'é', 'egrave' => 'è', 'euml' => 'ë', 'iuml' => 'ï', 'ouml' => 'ö', 'uuml' => 'ü', 'auml' => 'ä', 'ecirc' => 'ê',
        'reg' => '®', 'copy' => '©', 'trade' => '™', 'middot' => '·', 'bull' => '•', 'laquo' => '«', 'raquo' => '»', 'sbquo' => '‚', 'bdquo' => '„',
        'aacute' => 'á', 'agrave' => 'à', 'acirc' => 'â', 'iacute' => 'í', 'oacute' => 'ó', 'ograve' => 'ò', 'ocirc' => 'ô', 'uacute' => 'ú', 'ugrave' => 'ù', 'ccedil' => 'ç', 'szlig' => 'ß',
        'Eacute' => 'É', 'Euml' => 'Ë', 'Ouml' => 'Ö', 'Uuml' => 'Ü', 'Auml' => 'Ä',
    ];

    /** Entities that are also read in capitals (&AMP;). */
    private const array CASE_INSENSITIVE = ['amp', 'lt', 'gt', 'quot', 'nbsp', 'reg', 'copy'];

    private static ?Collator $collator = null;

    private static ?Collator $numericCollator = null;

    /** @var array<string, true> */
    private array $usedSlugs = [];

    /** @var array<string, array{node: array<mixed>, group: string, depth: int, root: bool}> */
    private array $index = [];

    /**
     * Builds the catalogue.
     *
     * @param  array<string, mixed>  $feed  The catalogue feed (CatalogueFeed::build, or its JSON decoded).
     * @param  list<array<string, mixed>>  $tree  The menu tree (published or default, cleaned).
     * @return Catalogue The catalogue.
     */
    public static function build(array $feed, array $tree): array
    {
        return (new self)->assemble($feed, $tree);
    }

    /**
     * @param  array<string, mixed>  $feed
     * @param  list<array<string, mixed>>  $tree
     * @return Catalogue
     */
    private function assemble(array $feed, array $tree): array
    {
        $this->indexTree($tree);
        $catalogue = $this->buildCatalog(self::rowsOf($feed), $tree);

        // Prices and pictures from the feed (catalogFromFeed): the shop computes nothing itself.
        $byCode = [];
        foreach (self::listOf($feed['articles'] ?? null) as $article) {
            $byCode[self::text($article['code'] ?? '')] = $article;
        }
        $groupImages = [];
        $groupCode = [];
        foreach ($catalogue['products'] as $product) {
            if (isset($product['subItems'])) {
                $groupCode[self::text($product['slug'])] = self::text($product['code']);
            }
        }
        foreach (self::listOf($feed['groups'] ?? null) as $group) {
            $groupImages[self::text($group['code'] ?? '')] = self::imagesOf($group);
        }
        foreach ($catalogue['subItemProducts'] as $key => $product) {
            $article = $byCode[self::text($product['code'])] ?? null;
            if ($article !== null) {
                $catalogue['subItemProducts'][$key] = self::withGroupImages(self::applyPrices($product, $article), $groupImages[$groupCode[self::text($product['articleGroupSlug'] ?? '')] ?? ''] ?? []);
            }
        }
        foreach ($catalogue['products'] as $key => $product) {
            $catalogue['products'][$key] = self::withFeedPrices($product, $byCode, $groupImages);
        }

        // Only now: the featured products need a picture, and the pictures come from the feed.
        $catalogue['featured'] = self::pickFeatured($catalogue['products']);
        $catalogue['bestsellers'] = self::pickBestsellers($catalogue['products'], is_array($feed['sales'] ?? null) ? $feed['sales'] : []);

        $discounts = [];
        foreach ([...$catalogue['products'], ...$catalogue['subItemProducts']] as $product) {
            $discount = $product['categoryDiscountPct'] ?? 0;
            if (! isset($product['subItems']) && (is_int($discount) || is_float($discount)) && $discount > 0) {
                $discounts[self::text($product['code'])] = $discount;
            }
        }
        $catalogue['discountByCode'] = $discounts;

        return $catalogue;
    }

    /**
     * A product with the prices and pictures of the feed (catalogFromFeed): an artikelgroep shows the lowest price of its
     * subartikelen and its own pictures, else those of the first subartikel that has them. A subartikel without its own
     * pictures shows those of the artikelgroep (Melding: TAK-0634).
     *
     * @param  Product  $product  The product of buildCatalog.
     * @param  array<string, array<mixed>>  $byCode  The feed's articles by code.
     * @param  array<string, PictureFields>  $groupImages  The pictures of each artikelgroep by code.
     * @return Product The product.
     */
    private static function withFeedPrices(array $product, array $byCode, array $groupImages): array
    {
        $code = self::text($product['code']);
        if (! isset($product['subItems']) || ! is_array($product['subItems']) || $product['subItems'] === []) {
            $article = $byCode[$code] ?? null;

            return $article !== null ? self::applyPrices($product, $article) : $product;
        }
        /** @var list<Product> $choices */
        $choices = array_values(array_filter($product['subItems'], 'is_array'));
        foreach ($choices as $key => $choice) {
            $article = $byCode[self::text($choice['code'])] ?? null;
            if ($article === null) {
                continue;
            }
            $choices[$key] = self::withGroupImages(self::applyPrices($choice, $article), $groupImages[$code] ?? []);
        }
        $cheapest = $choices[0];
        $cheapestBusiness = $choices[0];
        foreach ($choices as $choice) {
            if (self::lessThan($choice['priceIncl'] ?? null, $cheapest['priceIncl'] ?? null)) {
                $cheapest = $choice;
            }
            if (self::lessThan($choice['priceBusiness'] ?? null, $cheapestBusiness['priceBusiness'] ?? null)) {
                $cheapestBusiness = $choice;
            }
        }
        $product['subItems'] = $choices;
        $product['priceExcl'] = $cheapest['priceExcl'] ?? null;
        $product['priceIncl'] = $cheapest['priceIncl'] ?? null;
        $product['promo'] = $cheapest['promo'] ?? null;
        $product['priceBusiness'] = $cheapestBusiness['priceBusiness'] ?? null;
        $product['priceBusinessIncl'] = $cheapestBusiness['priceBusinessIncl'] ?? null;
        $product = [...$product, 'image' => '', ...($groupImages[$code] ?? [])];
        foreach ($choices as $choice) {
            $product = self::withGroupImages($product, array_intersect_key($choice, ['image' => true, 'images' => true]));
        }

        return $product;
    }

    /**
     * The product with these pictures when it has none of its own.
     *
     * @param  Product  $product
     * @param  array<string, mixed>  $images  PictureFields.
     * @return Product
     */
    private static function withGroupImages(array $product, array $images): array
    {
        return self::truthy($product['image'] ?? null) ? $product : [...$product, ...$images];
    }

    /** Whether a < b as JavaScript compares two numbers (anything not a number never is). */
    private static function lessThan(mixed $left, mixed $right): bool
    {
        return (is_int($left) || is_float($left)) && (is_int($right) || is_float($right)) && $left < $right;
    }

    /**
     * The feed as the rows buildCatalog works with (rowsOf in api-storefront-data.js); prices follow from the feed later.
     *
     * @param  array<string, mixed>  $feed
     * @return list<GroupRow|ItemRow>
     */
    private static function rowsOf(array $feed): array
    {
        $categories = [];
        foreach (self::listOf($feed['categories'] ?? null) as $category) {
            $categories[self::text($category['id'] ?? '')] = $category;
        }
        $rows = [];
        foreach (self::listOf($feed['groups'] ?? null) as $group) {
            $rows[] = [
                'id' => $group['id'] ?? null, 'code' => $group['code'] ?? null, 'name' => $group['name'] ?? null,
                'unit' => self::truthy($group['unit'] ?? null) ? $group['unit'] : 'st', 'is_group' => true,
                'categories' => self::categoryNames($categories, $group['category_id'] ?? null, null),
                'aliases' => self::join($group['aliases'] ?? null),
            ];
        }
        foreach (self::listOf($feed['articles'] ?? null) as $article) {
            $stock = is_array($article['stock'] ?? null) ? $article['stock'] : null;
            $wholesale = is_array($article['wholesale'] ?? null) ? $article['wholesale'] : null;
            $price = is_array($article['price'] ?? null) ? $article['price'] : [];
            $rows[] = [
                'id' => $article['id'] ?? null, 'code' => $article['code'] ?? null, 'name' => $article['name'] ?? null,
                'unit' => self::truthy($article['unit'] ?? null) ? $article['unit'] : 'st', 'is_group' => false,
                'group_id' => self::truthy($article['group_id'] ?? null) ? $article['group_id'] : null,
                // The feed writes it as an object (so an empty one stays {} in JSON); built in-process it is still a stdClass.
                'sub_values' => self::mapOf($article['sub_values'] ?? null),
                'sub_sort' => self::number($article['sub_sort'] ?? 0),
                'stock_managed' => $stock !== null && self::truthy($stock['managed'] ?? null),
                'on_hand' => $stock !== null ? self::number($stock['available'] ?? 0) : 0,
                'sale_price' => self::euros($price['excl_cents'] ?? 0),
                'vat_rate' => $article['vat_rate'] ?? null,
                'order_pack_size' => $wholesale !== null ? ($wholesale['pack_size'] ?? null) : 1,
                'order_min_qty' => $wholesale !== null ? ($wholesale['minimum'] ?? null) : 1,
                'tiers' => $wholesale !== null ? self::listOf($wholesale['tiers'] ?? null) : [],
                'stock_display' => $stock !== null && self::truthy($stock['display'] ?? null) ? $stock['display'] : 'auto',
                'stock_display_days' => $stock !== null && ($stock['display_days'] ?? null) !== null ? $stock['display_days'] : null,
                'stock_display_days_min' => $stock !== null ? ($stock['display_days_min'] ?? null) : null,
                'categories' => self::categoryNames($categories, $article['category_id'] ?? null, $article['legacy_category_names'] ?? null),
                'aliases' => self::join($article['aliases'] ?? null),
            ];
        }

        return $rows;
    }

    /**
     * The category names of an article as the old catalogue gave them (categoryNamesJson + categoryNamesOf): own category,
     * parent, grandparent; without own category the old webshop category names. Entities read, trimmed, empty ones left out.
     *
     * @param  array<string, array<mixed>>  $categories
     * @return list<string>|null Null without any name (then an artikelgroep follows its first sub-article).
     */
    private static function categoryNames(array $categories, mixed $categoryId, mixed $legacyNames): ?array
    {
        $names = [];
        if (! self::truthy($categoryId) && is_array($legacyNames)) {
            $names = array_values(array_filter($legacyNames, static fn (mixed $name): bool => is_string($name) && trim($name) !== ''));
        }
        if ($names === []) {
            $current = self::truthy($categoryId) ? ($categories[self::text($categoryId)] ?? null) : null;
            for ($depth = 0; $current !== null && $depth < 3; $depth++) {
                $names[] = self::text($current['name'] ?? '');
                $parent = $current['parent_id'] ?? null;
                $current = self::truthy($parent) ? ($categories[self::text($parent)] ?? null) : null;
            }
        }
        if ($names === []) {
            return null;
        }

        return array_values(array_filter(array_map(static fn (string $name): string => self::jsTrim(self::decodeEntities($name)), $names), static fn (string $name): bool => $name !== ''));
    }

    /**
     * buildCatalog of storefront-data.js for the rows of the feed (no promotions, no own business prices, no category
     * discount: the feed carries the final prices, which are put over these afterwards).
     *
     * @param  list<GroupRow|ItemRow>  $rows
     * @param  list<array<string, mixed>>  $tree
     * @return Catalogue
     */
    private function buildCatalog(array $rows, array $tree): array
    {
        $groupRows = [];
        $itemRows = [];
        foreach ($rows as $row) {
            if ($row['is_group']) {
                $groupRows[self::text($row['id'])] = $row;
            } else {
                $itemRows[] = $row;
            }
        }
        usort($itemRows, self::compareByName(...));

        $standalone = [];
        $subItemsOfGroup = [];
        $subItemProducts = [];
        foreach ($itemRows as $row) {
            $product = $this->toProduct($row);
            $groupId = $row['group_id'] === null ? null : self::text($row['group_id']);
            $articleGroup = $groupId !== null ? ($groupRows[$groupId] ?? null) : null;
            if ($articleGroup === null) {
                self::applyCategoryDiscount($product);
                $standalone[] = $product;

                continue;
            }
            $product['values'] = $row['sub_values'];
            $product['subSort'] = $row['sub_sort'] ?: 0;
            $product['groupName'] = self::decodeEntities(self::text($articleGroup['name']));
            $subItemsOfGroup[$groupId][] = count($subItemProducts);
            $subItemProducts[] = $product;
        }

        $listing = $standalone;
        foreach ($subItemsOfGroup as $groupId => $indexes) {
            $articleGroup = $groupRows[$groupId];
            $subItems = array_map(static fn (int $index): array => $subItemProducts[$index], $indexes);
            // The order set in Artikelen (sub_sort) wins; sub-articles without one follow, by their values (TAK-0167).
            $order = array_keys($subItems);
            usort($order, static function (int $left, int $right) use ($subItems): int {
                $leftItem = $subItems[$left];
                $rightItem = $subItems[$right];
                if ($leftItem['subSort'] && $rightItem['subSort']) {
                    return $leftItem['subSort'] <=> $rightItem['subSort'];
                }
                if ((bool) $leftItem['subSort'] !== (bool) $rightItem['subSort']) {
                    return $leftItem['subSort'] ? -1 : 1;
                }
                $byValues = self::numericCollator()->compare(implode(' ', array_map(self::jsString(...), self::valuesOf($leftItem['values']))), implode(' ', array_map(self::jsString(...), self::valuesOf($rightItem['values']))));

                return $byValues !== 0 && $byValues !== false ? $byValues : self::compareByName($leftItem, $rightItem);
            });
            $sortedIndexes = array_map(static fn (int $position): int => $indexes[$position], $order);
            $first = $subItemProducts[$sortedIndexes[0]];
            $placement = $articleGroup['categories'] !== null
                ? $this->placementOf($articleGroup['categories'])
                : ['categoryKey' => $first['categoryKey'], 'categoryName' => $first['categoryName'], 'groupSlug' => $first['groupSlug'], 'treeSlug' => $first['treeSlug'] ?? null];
            foreach ($sortedIndexes as $index) {
                $subItemProducts[$index]['treeSlug'] = $placement['treeSlug'] ?? null;
                self::applyCategoryDiscount($subItemProducts[$index]);
            }
            $subItems = array_map(static fn (int $index): array => $subItemProducts[$index], $sortedIndexes);
            $cheapest = $subItems[0];
            $cheapestBusiness = $subItems[0];
            foreach ($subItems as $subItem) {
                if ($subItem['priceIncl'] < $cheapest['priceIncl']) {
                    $cheapest = $subItem;
                }
                if ($subItem['priceBusiness'] < $cheapestBusiness['priceBusiness']) {
                    $cheapestBusiness = $subItem;
                }
            }
            $groupImage = '';
            foreach ($subItems as $subItem) {
                if (self::truthy($subItem['image'])) {
                    $groupImage = $subItem['image'];
                    break;
                }
            }
            $group = [
                'slug' => $this->uniqueSlug($articleGroup['name'], $articleGroup['code']), 'itemId' => self::text($articleGroup['id']), 'code' => self::text($articleGroup['code']),
                'aliases' => self::text($articleGroup['aliases']), 'name' => self::decodeEntities(self::text($articleGroup['name'])),
                'unit' => self::text(self::truthy($articleGroup['unit']) ? $articleGroup['unit'] : $subItems[0]['unit']),
                ...$placement,
                'priceExcl' => $cheapest['priceExcl'], 'vatRate' => $cheapest['vatRate'], 'priceIncl' => $cheapest['priceIncl'], 'promo' => $cheapest['promo'],
                'priceBusiness' => $cheapestBusiness['priceBusiness'], 'priceBusinessIncl' => $cheapestBusiness['priceBusinessIncl'],
                'updatedAt' => '',
                'inStock' => in_array(true, array_column($subItems, 'inStock'), true),
                'image' => $groupImage,
                // Always "Variant" above the dropdown, whatever the option is called inside (TAK-0157).
                'attributeName' => 'Variant',
                'subItems' => array_map(static function (array $subItem): array {
                    $label = self::subItemLabel(is_array($subItem['values']) ? $subItem['values'] : []);

                    return [
                        'slug' => $subItem['slug'], 'itemId' => $subItem['itemId'], 'code' => $subItem['code'], 'name' => $subItem['name'], 'aliases' => $subItem['aliases'],
                        'label' => $label !== '' ? $label : $subItem['code'],
                        'meta' => $subItem['values'] !== [] ? 'Variant: '.$label : '',
                        'priceIncl' => $subItem['priceIncl'], 'priceExcl' => $subItem['priceExcl'], 'promo' => $subItem['promo'], 'priceBusiness' => $subItem['priceBusiness'],
                        'priceBusinessIncl' => $subItem['priceBusinessIncl'], 'vatRate' => $subItem['vatRate'], 'inStock' => $subItem['inStock'], 'stockQty' => $subItem['stockQty'],
                        'stockDisplay' => $subItem['stockDisplay'], 'stockDisplayDays' => $subItem['stockDisplayDays'], ...(isset($subItem['stockDisplayDaysMin']) ? ['stockDisplayDaysMin' => $subItem['stockDisplayDaysMin']] : []), 'image' => $subItem['image'],
                    ];
                }, $subItems),
            ];
            foreach ($sortedIndexes as $index) {
                $subItemProducts[$index]['articleGroupSlug'] = $group['slug'];
                $subItemProducts[$index]['categoryKey'] = $group['categoryKey'];
                $subItemProducts[$index]['categoryName'] = $group['categoryName'];
                $subItemProducts[$index]['groupSlug'] = $group['groupSlug'];
                $subItemProducts[$index]['treeSlug'] = $group['treeSlug'] ?? null;
            }
            $listing[] = $group;
        }
        usort($listing, self::compareByName(...));
        [$categoryList, $groups] = self::arrangeCategories($listing, $subItemProducts, $tree);

        return [
            'products' => $listing,
            'subItemProducts' => $subItemProducts,
            'categories' => $categoryList,
            'groups' => $groups,
            // Chosen in assemble(), once the products have their pictures.
            'featured' => [],
            'bestsellers' => [],
            'discountByCode' => [],
        ];
    }

    /**
     * One row as a product (toProduct in storefront-data.js), without its place in the category list yet.
     *
     * @param  ItemRow  $row
     * @return Product
     */
    private function toProduct(array $row): array
    {
        $regularExcl = $row['sale_price'];
        $vatRate = $row['vat_rate'] === null ? 21 : self::number($row['vat_rate']);
        $priceIncl = self::jsRound($regularExcl * (1 + $vatRate / 100) * 100) / 100;
        $priceBusiness = self::jsRound($regularExcl * 100) / 100;
        $managed = $row['stock_managed'];
        $balance = self::jsRound($row['on_hand'] * 1000) / 1000;

        return [
            'promo' => null,
            'promoCapExcl' => null,
            'slug' => $this->uniqueSlug($row['name'], $row['code']), 'itemId' => self::text($row['id']), 'code' => self::text($row['code']),
            'aliases' => self::text($row['aliases']), 'name' => self::decodeEntities(self::text($row['name'])),
            'unit' => self::text($row['unit']),
            ...$this->placementOf($row['categories']),
            'priceExcl' => $regularExcl, 'vatRate' => $vatRate,
            'priceIncl' => $priceIncl,
            'priceBusiness' => $priceBusiness, 'priceBusinessIncl' => self::jsRound($priceBusiness * (1 + $vatRate / 100) * 100) / 100,
            'explicitBusinessPrice' => false,
            // Only "Niet leverbaar" lowers the availability; other displays only change the text (TAK-0139).
            'inStock' => $row['stock_display'] === 'niet_leverbaar' ? false : ($managed ? $balance > 0 : true),
            'stockQty' => $managed ? max(0, (int) floor($balance)) : null,
            'stockDisplay' => self::STOCK_DISPLAY_NAMES[self::text($row['stock_display'])] ?? self::text($row['stock_display']),
            'stockDisplayDays' => $row['stock_display_days'] === null ? null : self::number($row['stock_display_days']),
            ...($row['stock_display_days_min'] === null ? [] : ['stockDisplayDaysMin' => self::number($row['stock_display_days_min'])]),
            'image' => '', 'updatedAt' => '',
            'packSize' => self::number($row['order_pack_size']) ?: 1,
            'minimum' => self::minimumOf($row['order_pack_size'], $row['order_min_qty']),
            'tiers' => self::tiersOf($row['tiers']),
        ];
    }

    /**
     * The business price fields after the category discount: none here (the feed carries the final business price).
     *
     * @param  Product  $product
     */
    private static function applyCategoryDiscount(array &$product): void
    {
        $product['priceBusinessList'] = $product['priceBusiness'];
        $product['categoryDiscountPct'] = 0;
    }

    /**
     * The catalogue with the business prices of one customer (its Prijsafspraken, Melding: TAK-0332) instead of the
     * prices for every business customer: on loose articles, sub-articles and the choices of an artikelgroep, which
     * then shows the lowest business price of its choices again. Articles without a price of their own stay as they are.
     *
     * @param  Catalogue  $catalogue  The catalogue (build).
     * @param  array<string, array<string, mixed>>  $businessByCode  The business price per article code, as the feed carries it.
     * @return Catalogue The catalogue for this customer.
     */
    public static function withBusinessPrices(array $catalogue, array $businessByCode): array
    {
        if ($businessByCode === []) {
            return $catalogue;
        }
        foreach ($catalogue['subItemProducts'] as $key => $product) {
            $catalogue['subItemProducts'][$key] = self::withOwnBusiness($product, $businessByCode);
        }
        foreach ($catalogue['products'] as $key => $product) {
            if (! isset($product['subItems']) || ! is_array($product['subItems']) || $product['subItems'] === []) {
                $catalogue['products'][$key] = self::withOwnBusiness($product, $businessByCode);

                continue;
            }
            /** @var list<Product> $choices */
            $choices = array_values(array_filter($product['subItems'], 'is_array'));
            $choices = array_map(static fn (array $choice): array => self::withOwnBusiness($choice, $businessByCode), $choices);
            $cheapest = $choices[0] ?? null;
            foreach ($choices as $choice) {
                if (self::lessThan($choice['priceBusiness'] ?? null, $cheapest['priceBusiness'] ?? null)) {
                    $cheapest = $choice;
                }
            }
            $product['subItems'] = $choices;
            if ($cheapest !== null) {
                $product['priceBusiness'] = $cheapest['priceBusiness'] ?? null;
                $product['priceBusinessIncl'] = $cheapest['priceBusinessIncl'] ?? null;
            }
            $catalogue['products'][$key] = $product;
        }
        $byKey = [];
        foreach ($catalogue['products'] as $product) {
            $byKey[self::text($product['slug'])] = $product;
        }
        foreach (['featured', 'bestsellers'] as $list) {
            $catalogue[$list] = array_map(static fn (array $product): array => $byKey[self::text($product['slug'])] ?? $product, $catalogue[$list]);
        }

        return $catalogue;
    }

    /**
     * A product with its own business price from the map, when it has one.
     *
     * @param  Product  $product
     * @param  array<string, array<string, mixed>>  $businessByCode
     * @return Product
     */
    private static function withOwnBusiness(array $product, array $businessByCode): array
    {
        $business = $businessByCode[self::text($product['code'] ?? '')] ?? null;

        return $business === null ? $product : self::applyBusiness($product, $business);
    }

    /**
     * The business price fields of a product from a feed business price.
     *
     * @param  Product  $product
     * @param  array<mixed>  $business
     * @return Product
     */
    private static function applyBusiness(array $product, array $business): array
    {
        $product['priceBusiness'] = self::euros($business['excl_cents'] ?? 0);
        $product['priceBusinessIncl'] = self::euros($business['incl_cents'] ?? 0);
        $product['priceBusinessList'] = self::euros($business['list_excl_cents'] ?? 0);
        $product['categoryDiscountPct'] = self::number($business['category_discount_bp'] ?? 0) / 100;

        return $product;
    }

    /**
     * The prices and picture of an article from the feed on a product, sub-article or choice (applyPrices).
     *
     * @param  Product  $product
     * @param  array<mixed>  $article
     * @return Product
     */
    private static function applyPrices(array $product, array $article): array
    {
        $price = is_array($article['price'] ?? null) ? $article['price'] : [];
        $business = is_array($article['business'] ?? null) ? $article['business'] : [];
        $product['priceExcl'] = self::euros($price['excl_cents'] ?? 0);
        $product['priceIncl'] = self::euros($price['incl_cents'] ?? 0);
        $regularIncl = $price['regular_incl_cents'] ?? null;
        $product['promo'] = $regularIncl === null ? null : [
            'percent' => $price['promo_percent'] ?? null, 'regularIncl' => self::euros($regularIncl), 'saveIncl' => self::euros(self::number($regularIncl) - self::number($price['incl_cents'] ?? 0)),
            'regularExcl' => self::euros($price['regular_excl_cents'] ?? 0), 'saveExcl' => self::euros(self::number($price['regular_excl_cents'] ?? 0) - self::number($price['excl_cents'] ?? 0)),
            ...(is_string($price['promo_until'] ?? null) ? ['until' => $price['promo_until']] : []),
        ];
        $product = self::applyBusiness($product, $business);

        return [...$product, ...self::imagesOf($article)];
    }

    /**
     * The place of a product: the deepest tree category matching one of its names; else the first name as a loose
     * category in the main category its name fits; only a main category named = "Overig" of that main category.
     *
     * @param  list<string>|null  $names
     * @return array{categoryKey: string, categoryName: string, groupSlug: string, treeSlug?: string}
     */
    private function placementOf(?array $names): array
    {
        $names ??= [];
        $place = $this->placeIn($names);
        if ($place !== null && ! $place['root']) {
            return ['categoryKey' => 'boom:'.self::text($place['node']['slug'] ?? ''), 'categoryName' => self::text($place['node']['name'] ?? ''), 'groupSlug' => $place['group'], 'treeSlug' => self::text($place['node']['slug'] ?? '')];
        }
        if ($place !== null) {
            return ['categoryKey' => 'overig:'.$place['group'], 'categoryName' => self::FALLBACK_CATEGORY, 'groupSlug' => $place['group']];
        }
        $categoryName = $names[0] ?? self::FALLBACK_CATEGORY;

        return ['categoryKey' => mb_strtolower($categoryName), 'categoryName' => $categoryName, 'groupSlug' => self::groupOf($categoryName)['slug']];
    }

    /**
     * The search index of the tree (indexOf in category-tree.js): normalised name => place; the deepest place wins.
     *
     * @param  list<array<string, mixed>>  $tree
     */
    private function indexTree(array $tree): void
    {
        $visit = function (array $node, string $group, int $depth) use (&$visit): void {
            $match = is_array($node['match'] ?? null) && $node['match'] !== [] ? $node['match'] : [$node['name'] ?? ''];
            foreach ($match as $name) {
                $key = self::normalizeName($name);
                $known = $this->index[$key] ?? null;
                if ($known === null || $known['depth'] < $depth) {
                    $this->index[$key] = ['node' => $node, 'group' => $group, 'depth' => $depth, 'root' => $depth === 0];
                }
            }
            foreach (self::listOf($node['children'] ?? null) as $child) {
                $visit($child, $group, $depth + 1);
            }
        };
        foreach ($tree as $root) {
            $visit($root, self::text($root['group'] ?? ''), 0);
        }
    }

    /**
     * The deepest place in the tree for a list of category names (placeIn).
     *
     * @param  list<string>  $names
     * @return array{node: array<mixed>, group: string, depth: int, root: bool}|null
     */
    private function placeIn(array $names): ?array
    {
        $best = null;
        foreach ($names as $name) {
            $hit = $this->index[self::normalizeName($name)] ?? null;
            if ($hit !== null && ($best === null || $hit['depth'] > $best['depth'])) {
                $best = $hit;
            }
        }

        return $best;
    }

    /**
     * A unique slug from name and article code: the code stays whole, only the name is shortened (uniqueSlug).
     */
    private function uniqueSlug(mixed $name, mixed $code): string
    {
        $codeSlug = self::slugify($code);
        $namePart = rtrim(substr(self::slugify($name), 0, max(0, 80 - strlen($codeSlug) - 1)), '-');
        $base = implode('-', array_filter([$namePart, $codeSlug], static fn (string $part): bool => $part !== ''));
        $base = $base !== '' ? $base : 'artikel';
        $slug = $base;
        for ($counter = 2; isset($this->usedSlugs[$slug]); $counter++) {
            $slug = $base.'-'.$counter;
        }
        $this->usedSlugs[$slug] = true;

        return $slug;
    }

    /**
     * The present slug of an article (Melding: TAK-0533).
     *
     * @param  string  $articleId  The article.
     * @param  array<string, mixed>  $catalogue  The catalogue (build).
     * @return string|null The slug; null when the shop does not show the article.
     */
    public static function slugOfArticle(string $articleId, array $catalogue): ?string
    {
        foreach (['products', 'subItemProducts'] as $list) {
            foreach (ShopKnowledge::listOf($catalogue[$list] ?? null) as $product) {
                if (($product['itemId'] ?? null) === $articleId) {
                    return self::text($product['slug'] ?? null);
                }
            }
        }

        return null;
    }

    /**
     * The page of the first of these categories that the shop shows (Melding: TAK-0589).
     *
     * @param  list<string>  $names  Category names, the nearest one first.
     * @param  array<string, mixed>  $catalogue  The catalogue (build).
     * @return string|null The path; null when none of them has a page.
     */
    public static function pathOfCategory(array $names, array $catalogue): ?string
    {
        foreach ($names as $name) {
            foreach (['categories' => 'categorie', 'groups' => 'groep'] as $list => $kind) {
                foreach (ShopKnowledge::listOf($catalogue[$list] ?? null) as $category) {
                    if (self::normalizeName($category['name'] ?? null) === self::normalizeName($name)) {
                        return '/'.$kind.'/'.rawurlencode(self::text($category['slug'] ?? null)).'/';
                    }
                }
            }
        }

        return null;
    }

    /**
     * Puts the products into categories and builds the tree (arrangeCategories): tree categories with their count
     * including subcategories (empty ones left out) and loose categories for what is not in the tree. Sets
     * `categorySlug` on every product and drops the temporary `categoryKey` and `treeSlug`.
     *
     * @param  list<Product>  $products
     * @param  list<Product>  $subItemProducts
     * @param  list<array<string, mixed>>  $tree
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private static function arrangeCategories(array &$products, array &$subItemProducts, array $tree): array
    {
        $flat = [];
        $ownCounts = [];
        foreach ($products as $product) {
            $treeSlug = $product['treeSlug'] ?? null;
            if (self::truthy($treeSlug)) {
                $ownCounts[self::text($treeSlug)] = ($ownCounts[self::text($treeSlug)] ?? 0) + 1;

                continue;
            }
            $key = self::text($product['categoryKey']);
            $flat[$key] ??= ['key' => $key, 'name' => $product['categoryName'], 'count' => 0, 'groupSlug' => $product['groupSlug']];
            $flat[$key]['count']++;
        }
        // A slug per category that only depends on its own name: the slug of the name plus a short fingerprint.
        foreach ($flat as $key => $category) {
            $base = self::slugify($category['name']);
            $flat[$key]['slug'] = ($base !== '' ? $base : 'overig').'-'.substr(hash('sha256', (string) $key), 0, 6);
        }
        foreach ([&$products, &$subItemProducts] as &$list) {
            foreach ($list as &$product) {
                $treeSlug = $product['treeSlug'] ?? null;
                $product['categorySlug'] = self::truthy($treeSlug) ? $treeSlug : $flat[self::text($product['categoryKey'])]['slug'];
                unset($product['categoryKey'], $product['treeSlug']);
            }
            unset($product);
        }
        unset($list);

        $entries = [];
        $build = function (array $node, int $depth, string $groupSlug, string $parentSlug) use (&$build, &$entries, $ownCounts): ?array {
            $children = [];
            foreach (self::listOf($node['children'] ?? null) as $child) {
                $built = $build($child, $depth + 1, $groupSlug, self::text($node['slug'] ?? ''));
                if ($built !== null) {
                    $children[] = $built;
                }
            }
            $slug = self::text($node['slug'] ?? '');
            $ownCount = $ownCounts[$slug] ?? 0;
            $count = $ownCount + array_sum(array_column($children, 'count'));
            if ($count === 0) {
                return null;
            }
            $entry = [
                'slug' => $node['slug'] ?? null, 'name' => $node['name'] ?? null, 'count' => $count, 'ownCount' => $ownCount, 'groupSlug' => $groupSlug, 'parentSlug' => $parentSlug, 'depth' => $depth,
                'intro' => self::truthy($node['intro'] ?? null) ? $node['intro'] : '', 'seoTitle' => self::truthy($node['seoTitle'] ?? null) ? $node['seoTitle'] : '',
                'seoDescription' => self::truthy($node['seoDescription'] ?? null) ? $node['seoDescription'] : '', 'image' => self::truthy($node['image'] ?? null) ? $node['image'] : '',
                'hidden' => self::truthy($node['hidden'] ?? null), 'loose' => false, 'children' => $children,
            ];
            $entries[] = $entry;

            return $entry;
        };
        $topOf = [];
        $rootOf = [];
        foreach ($tree as $root) {
            $group = self::text($root['group'] ?? '');
            $rootOf[$group] = $root;
            $tops = [];
            foreach (self::listOf($root['children'] ?? null) as $child) {
                $built = $build($child, 1, $group, '');
                if ($built !== null) {
                    $tops[] = $built;
                }
            }
            $topOf[$group] = $tops;
        }
        foreach ($flat as $category) {
            $entry = [
                'slug' => $category['slug'], 'name' => $category['name'], 'count' => $category['count'], 'ownCount' => $category['count'], 'groupSlug' => $category['groupSlug'], 'parentSlug' => '', 'depth' => 1,
                'intro' => '', 'seoTitle' => '', 'seoDescription' => '', 'image' => '', 'hidden' => false, 'loose' => true, 'children' => [],
            ];
            $entries[] = $entry;
            $topOf[self::text($category['groupSlug'])][] = $entry;
        }
        $groups = [];
        foreach ([...self::GROUPS, self::OTHER_GROUP] as $group) {
            $members = $topOf[$group['slug']] ?? [];
            // The tree order (Beheer) stays; loose categories from the webshop follow alphabetically.
            $inTree = array_values(array_filter($members, static fn (array $category): bool => ! $category['loose']));
            $loose = array_values(array_filter($members, static fn (array $category): bool => $category['loose']));
            usort($loose, static fn (array $left, array $right): int => self::compare($left['name'], $right['name']));
            $members = [...$inTree, ...$loose];
            if ($members === []) {
                continue;
            }
            $root = $rootOf[$group['slug']] ?? null;
            $groups[] = [
                'slug' => $group['slug'], 'name' => $root !== null && self::truthy($root['name'] ?? null) ? $root['name'] : $group['name'], 'categories' => $members,
                'count' => array_sum(array_column($members, 'count')),
                'intro' => $root !== null && self::truthy($root['intro'] ?? null) ? $root['intro'] : '', 'seoTitle' => $root !== null && self::truthy($root['seoTitle'] ?? null) ? $root['seoTitle'] : '',
                'seoDescription' => $root !== null && self::truthy($root['seoDescription'] ?? null) ? $root['seoDescription'] : '', 'image' => $root !== null && self::truthy($root['image'] ?? null) ? $root['image'] : '',
            ];
        }
        usort($entries, static fn (array $left, array $right): int => self::compare($left['name'], $right['name']));

        return [$entries, $groups];
    }

    /**
     * Products taken in turns from every main category, at most FEATURED_COUNT (the featured order of pickFeatured).
     *
     * @param  list<Product>  $candidates
     * @return list<Product>
     */
    private static function interleave(array $candidates): array
    {
        $queues = [];
        foreach ($candidates as $product) {
            $queues[self::text($product['groupSlug'] ?? '')][] = $product;
        }
        $picked = [];
        $lists = array_values($queues);
        $longest = $lists === [] ? 0 : max(array_map('count', $lists));
        for ($round = 0; count($picked) < self::FEATURED_COUNT && $round < $longest; $round++) {
            foreach ($lists as $list) {
                if ($round < count($list) && count($picked) < self::FEATURED_COUNT) {
                    $picked[] = $list[$round];
                }
            }
        }

        return $picked;
    }

    /**
     * The featured products of the start page: products with a picture, preferably in stock, taken in turns from every
     * main category (pickFeatured); with too few in stock it adds products with a picture.
     *
     * @param  list<Product>  $products
     * @return list<Product>
     */
    private static function pickFeatured(array $products): array
    {
        $withImage = array_values(array_filter($products, static fn (array $product): bool => self::truthy($product['image'])));
        $featured = self::interleave(array_values(array_filter($withImage, static fn (array $product): bool => self::truthy($product['inStock']))));
        if (count($featured) < self::FEATURED_COUNT) {
            $chosen = array_fill_keys(array_map(self::text(...), array_column($featured, 'slug')), true);
            $rest = self::interleave(array_values(array_filter($withImage, static fn (array $product): bool => ! isset($chosen[self::text($product['slug'])]))));
            array_push($featured, ...array_slice($rest, 0, self::FEATURED_COUNT - count($featured)));
        }

        return $featured;
    }

    /**
     * The best sellers of the start page: the products in stock that were in the most orders, an artikelgroep with the orders
     * of all its sub-articles together. Without sales figures in the feed there are none.
     *
     * @param  list<Product>  $products
     * @param  array<mixed>  $sales  The number of orders by article id (CatalogueFeed).
     * @return list<Product>
     */
    private static function pickBestsellers(array $products, array $sales): array
    {
        $orders = [];
        foreach ($products as $key => $product) {
            if (! self::truthy($product['inStock'])) {
                continue;
            }
            $count = 0;
            foreach (self::listOf($product['subItems'] ?? null) ?: [$product] as $item) {
                $count += self::number($sales[self::text($item['itemId'] ?? '')] ?? 0);
            }
            if ($count > 0) {
                $orders[$key] = $count;
            }
        }
        // A stable sort: products with as many orders stay in the order of their names.
        arsort($orders);

        return array_map(static fn (int $key): array => $products[$key], array_slice(array_keys($orders), 0, self::BESTSELLER_COUNT));
    }

    /**
     * The choice text of a sub-article: values joined with " / "; a diameter with a thread size reads "<diameter> x <thread>".
     *
     * @param  array<array-key, mixed>  $values
     */
    private static function subItemLabel(array $values): string
    {
        $diameter = null;
        $thread = null;
        foreach ($values as $name => $value) {
            if ($diameter === null && preg_match('/^diameter$/i', (string) $name) === 1) {
                $diameter = $name;
            }
            if ($thread === null && preg_match('/^draadmaat$/i', (string) $name) === 1) {
                $thread = $name;
            }
        }
        if ($diameter !== null && $thread !== null && self::jsTrim(self::jsString($values[$diameter])) !== '' && self::jsTrim(self::jsString($values[$thread])) !== '') {
            $rest = [];
            foreach ($values as $name => $value) {
                if ($name !== $diameter && $name !== $thread) {
                    $rest[] = self::jsString($value);
                }
            }
            $size = self::jsTrim((string) preg_replace('/\s*mm$/i', '', self::jsString($values[$diameter]))).' x '.self::jsTrim((string) preg_replace('/\s*["”″]$/u', '', self::jsString($values[$thread])));

            return implode(' / ', [$size, ...$rest]);
        }

        return implode(' / ', array_map(static fn (mixed $value): string => self::jsString($value), array_values($values)));
    }

    /**
     * The main category of a loose category by its name (groupOf).
     *
     * @return array{slug: string, name: string}
     */
    private static function groupOf(string $categoryName): array
    {
        foreach (self::GROUPS as $group) {
            if (preg_match($group['pattern'], $categoryName) === 1) {
                return ['slug' => $group['slug'], 'name' => $group['name']];
            }
        }

        return self::OTHER_GROUP;
    }

    /** The order quantity the article is sold in at least (Wholesale.minimumOf). */
    private static function minimumOf(mixed $packSize, mixed $minimum): int
    {
        $pack = max(1, self::number($packSize) ?: 1);

        return (int) (ceil(max(1, self::number($minimum) ?: 1) / $pack) * $pack);
    }

    /**
     * The quantity tiers of an article (Wholesale.tiersOf over the feed's tiers): all or nothing, like the old check.
     *
     * @param  list<mixed>  $tiers
     * @return list<array{minQty: int|float, discountPct: int|float}>
     */
    private static function tiersOf(array $tiers): array
    {
        if (count($tiers) > 5) {
            return [];
        }
        $checked = [];
        foreach ($tiers as $tier) {
            $minQty = is_array($tier) ? self::number($tier['min_qty'] ?? null) : NAN;
            $discountPct = is_array($tier) ? self::number($tier['discount_bp'] ?? 0) / 100 : NAN;
            if (! is_finite($minQty) || floor($minQty) !== (float) $minQty || $minQty < 2 || $minQty > 9999) {
                return [];
            }
            if (! is_finite($discountPct) || $discountPct <= 0 || $discountPct > 90) {
                return [];
            }
            if (in_array($minQty, array_column($checked, 'minQty'), false)) {
                return [];
            }
            $checked[] = ['minQty' => self::whole($minQty), 'discountPct' => self::whole(self::jsRound($discountPct * 100) / 100)];
        }
        usort($checked, static fn (array $left, array $right): int => $left['minQty'] <=> $right['minQty']);

        return $checked;
    }

    /**
     * The main picture of an article or group of the feed, and all its pictures when there are more (Melding: TAK-0634).
     *
     * @param  array<mixed>  $row
     * @return PictureFields
     */
    private static function imagesOf(array $row): array
    {
        $id = $row['id'] ?? '';
        $images = array_values(array_filter(array_map(static fn (mixed $hash): string => self::imageValueOf($id, $hash), is_array($row['images'] ?? null) ? $row['images'] : [])));

        return ['image' => self::imageValueOf($id, $row['image'] ?? null), ...(count($images) > 1 ? ['images' => $images] : [])];
    }

    /**
     * The catalogue value of a picture: 'own:<id>.<hash>' (the page makes `artikelfoto/<id>.<hash>` of it), or ''.
     */
    private static function imageValueOf(mixed $id, mixed $hash): string
    {
        $id = self::text($id);
        $hash = self::text($hash ?? '');

        return preg_match(self::UUID, $id) === 1 && preg_match(self::IMAGE_HASH, $hash) === 1 ? 'own:'.$id.'.'.substr($hash, 0, 16) : '';
    }

    /**
     * Reads HTML entities (&amp;, &#8243;, &eacute;) in names as plain text (decodeHtmlEntities).
     */
    public static function decodeEntities(string $text): string
    {
        return (string) preg_replace_callback('/&(#x[0-9a-f]+|#\d+|[a-z][a-z0-9]*);/i', static function (array $match): string {
            $name = $match[1];
            if ($name[0] === '#') {
                $codePoint = strtolower($name[1]) === 'x' ? hexdec(substr($name, 2)) : (float) substr($name, 1);

                return $codePoint > 0 && $codePoint <= 0x10FFFF && ! ($codePoint >= 0xD800 && $codePoint <= 0xDFFF) ? (string) mb_chr((int) $codePoint, 'UTF-8') : $match[0];
            }
            $key = isset(self::NAMED_ENTITIES[$name]) ? $name : strtolower($name);
            if (isset(self::NAMED_ENTITIES[$key]) && ($key === $name || (in_array($key, self::CASE_INSENSITIVE, true) && $name === strtoupper($name)))) {
                return self::NAMED_ENTITIES[$key];
            }

            return $match[0];
        }, $text);
    }

    /**
     * A URL-friendly name: small letters, digits and dashes, without accents (slugify in storefront-data.js).
     */
    public static function slugify(mixed $text): string
    {
        $text = self::jsString($text ?? '');
        $normalized = Normalizer::normalize($text, Normalizer::FORM_D);
        $text = is_string($normalized) ? $normalized : $text;
        $text = (string) preg_replace('/[\x{0300}-\x{036f}]/u', '', $text);
        $text = str_replace('&', ' en ', mb_strtolower($text));
        $text = trim((string) preg_replace('/[^a-z0-9]+/', '-', $text), '-');

        return rtrim(substr($text, 0, 80), '-');
    }

    /** A comparable key of a category name (normalizeName in category-tree.js). */
    private static function normalizeName(mixed $name): string
    {
        $text = self::jsString($name ?? '');
        $normalized = Normalizer::normalize($text, Normalizer::FORM_D);
        $text = is_string($normalized) ? $normalized : $text;
        $text = (string) preg_replace('/[\x{0300}-\x{036f}]/u', '', $text);
        $text = str_replace('&', ' en ', mb_strtolower($text));

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $text));
    }

    /**
     * By name, then by article code (compareByName).
     *
     * @param  array<string, mixed>  $left
     * @param  array<string, mixed>  $right
     */
    private static function compareByName(array $left, array $right): int
    {
        return self::compare(self::jsString($left['name']), self::jsString($right['name'])) ?: self::compare(self::jsString($left['code']), self::jsString($right['code']));
    }

    /** Dutch text order, as String.localeCompare(…, 'nl'). */
    public static function compare(mixed $left, mixed $right): int
    {
        self::$collator ??= new Collator('nl_NL');
        $result = self::$collator->compare(self::jsString($left), self::jsString($right));

        return $result === false ? 0 : $result;
    }

    /** Dutch text order with numbers by value ({ numeric: true }). */
    private static function numericCollator(): Collator
    {
        if (self::$numericCollator === null) {
            self::$numericCollator = new Collator('nl_NL');
            self::$numericCollator->setAttribute(Collator::NUMERIC_COLLATION, Collator::ON);
        }

        return self::$numericCollator;
    }
}
