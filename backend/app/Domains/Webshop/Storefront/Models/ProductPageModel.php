<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Webshop\Checkout\ShippingQuote;

/**
 * The view model of a product page (/product/<slug>/ and /product/<slug>/<verpakking>/) (Melding: TAK-0183): a port
 * of productPageModel and relatedModelOf in hub/backend/src/webshop/storefront-vue-model.js with what productRoute in
 * storefront.js decided before it (the product or subartikel, the chosen subartikel and packaging, the lead time and
 * delivery terms, the related articles, the stock alert), in API mode.
 *
 * @phpstan-import-type Input from CmsPageModel
 * @phpstan-import-type ProductFeed from ShopProductFeed
 * @phpstan-import-type Details from ShopProductFeed
 * @phpstan-import-type SpecHelp from ShopProductFeed
 * @phpstan-import-type Method from ShopProductFeed
 * @phpstan-import-type Flags from ShopPageState
 *
 * @phpstan-type Feed array{articles: array<string, array<string, mixed>>, product: ProductFeed, vatChoice: string, utcToday: string}
 * @phpstan-type Features array{related: bool, alerts: bool}
 */
final class ProductPageModel
{
    /** The schema.org availability addresses (AVAILABILITY in seo.js). */
    private const string IN_STOCK = 'https://schema.org/InStock';

    private const string OUT_OF_STOCK = 'https://schema.org/OutOfStock';

    /** The delivery methods of the delivery rules, lightest first (RULE_METHODS). */
    private const array RULE_METHODS = ['dpd', 'eigen', 'pallet'];

    /**
     * The model of a product page, or null when the product or the packaging page does not exist (the storefront's 404).
     *
     * @param  string  $slug  The product slug from the address.
     * @param  string|null  $pack  The packaging segment from the address (null on the page per unit).
     * @param  array<int|string, mixed>  $query  The parsed query (ShopQuery).
     * @param  Input  $input  The page inputs.
     * @param  Feed  $feed  The feed articles by code, the product parts of the feed, the visitor's VAT choice and today in UTC.
     * @param  Features  $features  Whether related articles and stock alerts are switched on.
     * @return array<string, mixed>|null
     */
    public static function of(string $slug, ?string $pack, array $query, array $input, array $feed, array $features): ?array
    {
        $catalogue = $input['catalogue'];
        $shop = $input['shop'];
        $products = ShopKnowledge::listOf($catalogue['products'] ?? null);
        $subItemProducts = ShopKnowledge::listOf($catalogue['subItemProducts'] ?? null);
        $subItem = self::find($subItemProducts, 'slug', $slug);
        $articleGroup = $subItem !== null ? self::find($products, 'slug', JsValue::string($subItem['articleGroupSlug'] ?? null)) : null;
        // A subartikel gets the choice list of its article group and is itself selected.
        $product = self::find($products, 'slug', $slug)
            ?? ($articleGroup !== null ? [...$subItem, 'subItems' => $articleGroup['subItems'] ?? null, 'attributeName' => $articleGroup['attributeName'] ?? null] : $subItem);
        if ($product === null) {
            return null;
        }
        $packPage = $pack !== null;
        $chosenCode = is_string($query['v'] ?? null) ? JsValue::slice($query['v'], 80) : ($subItem !== null ? JsValue::string($subItem['code'] ?? null) : '');
        $packagingsFor = static fn (string $code): array => ShopListPackagings::of([$code], $feed['articles'], $shop, $feed['vatChoice'])[$code] ?? [];
        $packCode = $pack !== null ? JsValue::slice($pack, 40) : (is_string($query['p'] ?? null) ? JsValue::slice($query['p'], 40) : '');
        $subItems = ShopKnowledge::listOf($product['subItems'] ?? null);
        if ($packPage) {
            // An unknown packaging, or one hidden for this visitor, has no page.
            $shownCode = $subItems !== [] ? JsValue::string(self::chosen($subItems, $chosenCode)['code'] ?? null) : JsValue::string($product['code'] ?? null);
            if (self::packOf($packagingsFor($shownCode), $packCode) === null) {
                return null;
            }
        }
        $productFeed = $feed['product'];
        $shipping = $productFeed['shipping'];
        $leadMethod = self::leadMethod($shipping);
        $firstZone = null;
        foreach ($leadMethod['zones'] ?? [] as $zone) {
            if ($zone['rates']) {
                $firstZone = $zone;
                break;
            }
        }
        $mainCode = JsValue::string(($articleGroup ?? $product)['code'] ?? null);
        $related = null;
        if ($features['related']) {
            $codes = array_values(array_unique([$mainCode, JsValue::string($product['code'] ?? null), $subItem !== null ? JsValue::string($subItem['code'] ?? null) : '']));
            $fits = [];
            $together = [];
            foreach ($codes as $code) {
                $part = $productFeed['related'][$code] ?? null;
                if ($part !== null) {
                    $fits = [...$fits, ...$part['fits']];
                    $together = [...$together, ...$part['together']];
                }
            }
            $fits = array_values(array_unique($fits));
            $together = array_values(array_unique($together));
            if ($fits !== [] || $together !== []) {
                $related = ['fits' => $fits, 'together' => $together, 'mainCode' => $mainCode];
            }
        }
        $pageChosenCode = $chosenCode !== '' ? $chosenCode : ($subItem !== null ? JsValue::string($subItem['code'] ?? null) : '');
        $melding = $query['melding'] ?? null;
        $options = [
            'packagingsFor' => $packagingsFor,
            'packCode' => $packCode,
            'packPage' => $packPage,
            'leadText' => static fn (string $code, bool $inStock): string => self::leadText($leadMethod, $productFeed['lead'][$code] ?? null, $inStock, $feed['utcToday']),
            'deliveryNote' => static fn (string $code): string => self::deliveryNote($productFeed['lead'][$code] ?? null, $shipping, $product['unit'] ?? null),
            'trust' => ['freeFrom' => $firstZone !== null ? $firstZone['freeFrom'] : 0, 'online' => $productFeed['online']],
            'stockAlert' => $features['alerts'] && $shop['ordering'] ? ['status' => $melding === 'ja' || $melding === 'fout' ? $melding : ''] : null,
            'related' => $related,
            'specHelp' => $productFeed['specHelp'] ?? null,
        ];

        /** @var array<string, mixed> $model */
        $model = JsValue::whole(self::model($product, $pageChosenCode, $productFeed['details'], $options, $input));

        return $model;
    }

    /**
     * The codes a product page reads details of: the product, its sub-articles and, for a sub-article, those of its group.
     *
     * @param  string  $slug  The product slug from the address.
     * @param  array<string, mixed>  $catalogue  The catalogue.
     * @return list<string>
     */
    public static function codes(string $slug, array $catalogue): array
    {
        $products = ShopKnowledge::listOf($catalogue['products'] ?? null);
        $subItem = self::find(ShopKnowledge::listOf($catalogue['subItemProducts'] ?? null), 'slug', $slug);
        $product = self::find($products, 'slug', $slug) ?? ($subItem !== null ? self::find($products, 'slug', JsValue::string($subItem['articleGroupSlug'] ?? null)) : null);
        $rows = array_filter([$product, $subItem, ...ShopKnowledge::listOf($product['subItems'] ?? null)]);

        return array_values(array_unique(array_map(static fn (array $row): string => JsValue::string($row['code'] ?? null), $rows)));
    }

    /**
     * productPageModel.
     *
     * @param  array<string, mixed>  $product
     * @param  array<string, Details>  $details
     * @param  array{packagingsFor: \Closure(string): list<array<string, mixed>>, packCode: string, packPage: bool, leadText: \Closure(string, bool): string, deliveryNote: \Closure(string): string, trust: array{freeFrom: float|int, online: bool}, stockAlert: array{status: mixed}|null, related: array{fits: list<string>, together: list<string>, mainCode: string}|null, specHelp: SpecHelp|null}  $options
     * @param  Input  $input
     * @return array<string, mixed>
     */
    private static function model(array $product, string $chosenCode, array $details, array $options, array $input): array
    {
        $shop = $input['shop'];
        $groups = $input['groups'];
        $baseUrl = JsValue::string($shop['baseUrl']);
        $root = $options['packPage'] ? '../../../' : '../../';
        $subItems = ShopKnowledge::listOf($product['subItems'] ?? null);
        $chosen = $subItems !== [] ? self::chosen($subItems, $chosenCode) : null;
        $shown = $chosen ?? $product;
        $pictured = $chosen !== null && JsValue::truthy($chosen['image'] ?? null) ? $chosen : $product;
        $imageUrl = JsValue::truthy($pictured['image'] ?? null) ? $pictured['image'] : '';
        $group = self::find($groups, 'slug', JsValue::string($product['groupSlug'] ?? null));
        $shownCode = JsValue::string($shown['code'] ?? null);
        $packagings = ($options['packagingsFor'])($shownCode);
        $pack = self::packOf($packagings, $options['packCode']);
        $productName = JsValue::string($product['name'] ?? null);
        $unit = JsValue::string($product['unit'] ?? null);
        $slug = JsValue::string($product['slug'] ?? null);
        $variantName = $chosen !== null ? (JsValue::truthy($chosen['name'] ?? null) ? JsValue::string($chosen['name']) : $productName.' '.JsValue::string($chosen['label'] ?? null)) : $productName;
        $shownName = $variantName.($pack !== null ? " \u{2013} ".JsValue::string($pack['name'] ?? null) : '');
        $keepChoice = $chosen !== null && ! JsValue::truthy($product['articleGroupSlug'] ?? null) ? '?v='.JsValue::encode(JsValue::string($chosen['code'] ?? null)) : '';
        $packHref = static fn (?array $packaging): string => $root.'product/'.$slug.'/'.($packaging !== null ? self::packSegment($packaging['packCode'] ?? null).'/' : '').$keepChoice;
        $packNote = $pack !== null ? ShopPrices::packNote($pack['unitPrice'] ?? null, $pack['price'] ?? null, $pack['factor'] ?? null, $product['unit'] ?? null) : null;
        $shownDetails = $details[$shownCode] ?? $details[JsValue::string($product['code'] ?? null)] ?? ['description' => '', 'specifications' => [], 'ean' => '', 'documents' => []];
        $stockQty = array_key_exists('stockQty', $shown) ? $shown['stockQty'] : null;
        $inStock = JsValue::truthy($pack !== null ? ($pack['inStock'] ?? null) : ($shown['inStock'] ?? null));
        $ending = ($shown['stockDisplay'] ?? null) === ArticleDirectory::PHASE_OUT;
        $ownStock = match (true) {
            $pack === null => ShopCards::display($shown['stockDisplay'] ?? null, $shown['stockDisplayDays'] ?? null, $stockQty, $shown['stockDisplayDaysMin'] ?? null),
            // A packaging has no quantity of its own, but it is phased out with its article (Melding: TAK-0589).
            $ending => ['text' => ShopCards::stockText($inStock).ShopCards::ENDING, 'available' => $inStock, 'ownLead' => true],
            default => null,
        };
        // `subItem` (not `subartikel`) is what the old page passes; kept so both pages send the same GA4 item.
        $viewed = ShopCards::analyticsItem(
            ['code' => $pack !== null ? ($pack['cartCode'] ?? null) : ($shown['code'] ?? null), 'name' => $product['name'] ?? null, 'categoryName' => $product['categoryName'] ?? null],
            $pack !== null ? ($pack['price'] ?? null) : ShopCards::analyticsPrice($shop, $shown),
            ['subItem' => $chosen !== null ? ($chosen['label'] ?? null) : ''],
        );
        $analytics = ShopPageState::sendsEvents($shop);
        $leadText = $ownStock !== null && $ownStock['ownLead'] ? '' : ($options['leadText'])($shownCode, $inStock);
        $readMore = [];
        $articles = ShopKnowledge::articles($input['content']['pages'], $input['today']);
        foreach ([$product, ...$subItems] as $item) {
            $wanted = mb_strtoupper(JsValue::text($item['code'] ?? null));
            foreach ($articles as $page) {
                if (in_array($wanted, is_array($page['codes'] ?? null) ? $page['codes'] : [], true)) {
                    // As a Map by slug: the first place, the last page.
                    $readMore[JsValue::string($page['slug'] ?? null)] = $page;
                }
            }
        }
        $readMore = array_map(static fn (array $page): array => ['path' => ShopLayout::pagePath($page), 'title' => $page['title'] ?? null], array_slice(array_values($readMore), 0, 6));
        // Head: the same title, description, canonical and JSON-LD as productPage().
        $productPath = 'product/'.$slug.'/'.($pack !== null ? self::packSegment($pack['packCode'] ?? null).'/' : '');
        $packLabel = $pack !== null ? JsValue::string($pack['name'] ?? null).' ('.JsValue::string($pack['factor'] ?? null).' '.$unit.')' : '';
        $subItemProduct = JsValue::truthy($product['articleGroupSlug'] ?? null) ? [...$product, 'subItems' => []] : $product;
        $jsonProduct = $pack !== null ? [...$subItemProduct, 'name' => $variantName." \u{2013} ".$packLabel, 'code' => $pack['cartCode'] ?? null, 'priceIncl' => $pack['priceIncl'] ?? null, 'inStock' => $pack['inStock'] ?? null, 'subItems' => []] : $subItemProduct;
        $description = $shownDetails['description'];
        $categoryName = JsValue::text($product['categoryName'] ?? null);
        $productDescription = $description !== '' ? self::shortText(self::toPlain($description), 500)
            : $productName.', artikelnummer '.JsValue::string($product['code'] ?? null).($categoryName !== '' ? ', uit de categorie '.$categoryName : '').' bij '.ShopLayout::SHOP_NAME.'.';
        $steps = [
            ['name' => 'Shop', 'path' => ''],
            ...($group !== null ? [['name' => $group['name'] ?? null, 'path' => 'groep/'.JsValue::string($group['slug'] ?? null).'/']] : []),
            ['name' => $product['categoryName'] ?? null, 'path' => 'categorie/'.JsValue::string($product['categorySlug'] ?? null).'/'],
            ['name' => $variantName, 'path' => 'product/'.$slug.'/'],
            ...($pack !== null ? [['name' => $pack['name'] ?? null, 'path' => $productPath]] : []),
        ];
        $vatWord = $shop['exclVat'] ? 'excl.' : 'incl.';
        $title = $pack !== null ? $shownName.' ('.JsValue::string($pack['factor'] ?? null).' '.$unit.") \u{2013} ".ShopLayout::SHOP_NAME : $shownName." \u{2013} ".ShopLayout::SHOP_NAME;
        $pageDescription = $pack !== null
            ? $productName.' per '.$packLabel.': '.ShopPrices::format($pack['price'] ?? null).' '.$vatWord.' btw bij '.ShopLayout::SHOP_NAME.'.'
            : ($description !== '' ? self::shortText(self::toPlain($description), 155) : $productName.' ('.ShopPrices::format(self::shownPrice($shop, $shown)).' '.$vatWord.' btw) bij AquaTech Service.');
        // The texts for search engines from the article form belong to the address of this page: a main product uses its own, also
        // with a chosen sub-article (?v=). A packaging page keeps its own title and description (Melding: TAK-0462).
        $pageDetails = $details[JsValue::string($product['code'] ?? null)] ?? $shownDetails;
        if ($pack === null) {
            $title = ($pageDetails['seoTitle'] ?? '') !== '' ? $pageDetails['seoTitle'] : $title;
            $pageDescription = ($pageDetails['seoDescription'] ?? '') !== '' ? $pageDetails['seoDescription'] : $pageDescription;
        }
        $brand = ($pageDetails['brand'] ?? '') !== '' ? $pageDetails['brand'] : ($shownDetails['brand'] ?? '');
        $jsonLd = [
            self::productJsonLd($jsonProduct, $baseUrl, $productPath, $productDescription, $shownDetails['ean'], $shownDetails['specifications'], $brand),
            ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => array_map(static fn (array $step, int $index): array => ['@type' => 'ListItem', 'position' => $index + 1, 'name' => $step['name'], 'item' => ShopLayout::absoluteUrl($baseUrl, $step['path'])], $steps, array_keys($steps))],
        ];
        $viewedPrice = $viewed['price'] ?? 0;
        $events = $analytics ? JsValue::stringify([['name' => 'view_item', 'params' => ['currency' => 'EUR', 'value' => JsValue::truthy($viewedPrice) ? $viewedPrice : 0, 'in_stock' => $inStock ? 'ja' : 'nee', 'items' => [(object) $viewed]]]]) : '';
        $shownItem = $shown;
        unset($shownItem['subItems']);

        return [
            'layout' => ShopLayout::layout($input['content'], $shop, $groups, $input['plannerOn'], $input['version'], $input['today']),
            'head' => [...ShopLayout::head($shop, ['title' => $title, 'description' => $pageDescription, 'canonicalPath' => $productPath, 'ogImage' => self::imageUrl($baseUrl, $imageUrl), 'ogType' => 'product', 'jsonLd' => $jsonLd], $input['version']), 'events' => $events],
            'root' => $root,
            'product' => [
                'code' => $product['code'] ?? null, 'name' => $product['name'] ?? null, 'slug' => $product['slug'] ?? null, 'unit' => $product['unit'] ?? null,
                'attributeName' => JsValue::text($product['attributeName'] ?? null), 'categoryName' => $product['categoryName'] ?? null, 'categorySlug' => $product['categorySlug'] ?? null,
                'articleGroupSlug' => JsValue::text($product['articleGroupSlug'] ?? null), 'parentName' => JsValue::text($product['parentName'] ?? null),
            ],
            'group' => $group !== null ? ['slug' => $group['slug'] ?? null, 'name' => $group['name'] ?? null] : null,
            'image' => $imageUrl,
            // Only with more than one: the row of small pictures below the main one (Melding: TAK-0634).
            ...(is_array($pictured['images'] ?? null) ? ['images' => $pictured['images']] : []),
            'shownName' => $shownName,
            'subItems' => array_map(static fn (array $item): array => ['code' => $item['code'] ?? null, 'label' => $item['label'] ?? null], $subItems),
            'chosen' => $chosen !== null ? ['code' => $chosen['code'] ?? null, 'meta' => JsValue::text($chosen['meta'] ?? null)] : null,
            'shown' => ShopCards::pickItem($shownItem, $shop['business']),
            'stockQty' => $stockQty,
            'packagings' => array_map(static fn (array $packaging): array => ['packCode' => $packaging['packCode'] ?? null, 'name' => $packaging['name'] ?? null, 'factor' => $packaging['factor'] ?? null, 'price' => $packaging['price'] ?? null, 'staffOnly' => JsValue::truthy($packaging['staffOnly'] ?? null), 'href' => $packHref($packaging)], $packagings),
            'unitHref' => $packHref(null),
            'pack' => $pack !== null ? ['packCode' => $pack['packCode'] ?? null, 'cartCode' => $pack['cartCode'] ?? null, 'name' => $pack['name'] ?? null, 'factor' => $pack['factor'] ?? null, 'price' => $pack['price'] ?? null, 'priceIncl' => $pack['priceIncl'] ?? null, 'inStock' => JsValue::truthy($pack['inStock'] ?? null)] : null,
            'packNote' => $packNote,
            'ownStock' => $ownStock,
            'leadText' => $leadText,
            'deliveryNote' => ($options['deliveryNote'])($shownCode),
            'viewedItem' => $analytics ? JsValue::stringify((object) $viewed) : '',
            'trust' => ['freeFrom' => $options['trust']['freeFrom'], 'online' => $options['trust']['online']],
            'stockAlert' => $options['stockAlert'] !== null && ! $ending && ! self::blockedAndEnding($shown, $shownCode) ? ['status' => JsValue::string($options['stockAlert']['status'])] : null,
            'details' => ['description' => $description, 'specifications' => ShopProductFeed::explained($shownDetails['specifications'], $options['specHelp']), 'documents' => array_map(static fn (array $document): array => ['id' => $document['id'], 'name' => $document['name'], 'size' => $document['size']], $shownDetails['documents']), ...self::pumpCurves($subItems !== [] ? $subItems : [$shown], $shownCode, $details)],
            'related' => $options['related'] !== null ? self::related($options['related'], $input['catalogue'], $product, $shown, $shop) : null,
            'readMore' => $readMore,
        ];
    }

    /**
     * The pump curves of the product in the order of its sub-articles, the shown one marked (Melding: TAK-0637); nothing when the
     * shown one has no points.
     *
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, Details>  $details
     * @return array{pumpCurves?: list<array{label: string, current: bool, points: list<array{float, float}>}>}
     */
    private static function pumpCurves(array $items, string $shownCode, array $details): array
    {
        if (! isset($details[$shownCode]['pumpCurve'])) {
            return [];
        }
        $curves = [];
        foreach ($items as $item) {
            $code = JsValue::string($item['code'] ?? null);
            if (isset($details[$code]['pumpCurve'])) {
                $curves[] = ['label' => JsValue::text($item['label'] ?? null), 'current' => $code === $shownCode, 'points' => $details[$code]['pumpCurve']];
            }
        }

        return ['pumpCurves' => $curves];
    }

    /**
     * An article that staff blocked for sale looks the same when it is phased out, but it is not bought again either: no stock alert
     * (Melding: TAK-0589).
     *
     * @param  array<string, mixed>  $shown
     */
    private static function blockedAndEnding(array $shown, string $code): bool
    {
        return ($shown['stockDisplay'] ?? null) === 'niet_leverbaar' && (app(ArticleDirectory::class)->byCodes([$code])[mb_strtoupper($code)]['phase_out'] ?? false);
    }

    /**
     * The related cards and the "Alles in winkelwagen" bundle (relatedModelOf).
     *
     * @param  array{fits: list<string>, together: list<string>, mainCode: string}  $related
     * @param  array<string, mixed>  $catalogue
     * @param  array<string, mixed>  $product
     * @param  array<string, mixed>  $shown
     * @param  Flags  $shop
     * @return array<string, mixed>
     */
    private static function related(array $related, array $catalogue, array $product, array $shown, array $shop): array
    {
        $byCode = [];
        $bySlug = [];
        foreach (ShopKnowledge::listOf($catalogue['products'] ?? null) as $entry) {
            $byCode[JsValue::string($entry['code'] ?? null)] = $entry;
            $bySlug[JsValue::string($entry['slug'] ?? null)] = $entry;
        }
        foreach (ShopKnowledge::listOf($catalogue['subItemProducts'] ?? null) as $subItem) {
            $code = JsValue::string($subItem['code'] ?? null);
            $slug = JsValue::string($subItem['articleGroupSlug'] ?? null);
            if (! array_key_exists($code, $byCode) && array_key_exists($slug, $bySlug)) {
                $byCode[$code] = $bySlug[$slug];
            }
        }
        $seen = [$related['mainCode'], JsValue::string($product['code'] ?? null)];
        $pick = static function (array $codes, int $limit) use ($byCode, &$seen): array {
            $picked = [];
            foreach ($codes as $code) {
                $candidate = is_string($code) ? ($byCode[$code] ?? null) : null;
                if ($candidate === null || in_array(JsValue::string($candidate['code'] ?? null), $seen, true) || ! self::available($candidate)) {
                    continue;
                }
                $seen[] = JsValue::string($candidate['code'] ?? null);
                $picked[] = $candidate;
                if (count($picked) >= $limit) {
                    break;
                }
            }

            return $picked;
        };
        $fits = $pick($related['fits'], 8);
        $together = $pick($related['together'], 4);
        $partners = array_slice(array_values(array_filter($together, static fn (array $entry): bool => ShopKnowledge::listOf($entry['subItems'] ?? null) === [])), 0, 2);
        $bundleItems = $shop['ordering'] && JsValue::truthy($shown['inStock'] ?? null) && $partners !== [] ? [$shown, ...$partners] : [];
        $bundle = null;
        if ($bundleItems !== []) {
            $total = 0.0;
            foreach ($bundleItems as $entry) {
                $total += self::shownPrice($shop, $entry);
            }
            $bundle = [
                'codes' => array_map(static fn (array $entry): mixed => $entry['code'] ?? null, $bundleItems),
                'names' => array_map(static fn (array $entry, int $index): mixed => $index > 0 ? ($entry['name'] ?? null) : ($product['name'] ?? null), $bundleItems, array_keys($bundleItems)),
                'total' => is_nan($total) ? null : $total,
            ];
        }

        return ['fits' => array_map(static fn (array $entry): array => ShopCards::card($entry, $shop), $fits), 'together' => array_map(static fn (array $entry): array => ShopCards::card($entry, $shop), $together), 'bundle' => $bundle];
    }

    /**
     * Whether a product can be bought: one of its subartikelen, or itself, in stock (productAvailable).
     *
     * @param  array<string, mixed>  $product
     */
    private static function available(array $product): bool
    {
        $subItems = ShopKnowledge::listOf($product['subItems'] ?? null);
        if ($subItems === []) {
            return JsValue::truthy($product['inStock'] ?? null);
        }
        foreach ($subItems as $subItem) {
            if (JsValue::truthy($subItem['inStock'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The chosen subartikel: the asked one, otherwise the first in stock, otherwise the first.
     *
     * @param  non-empty-list<array<string, mixed>>|list<array<string, mixed>>  $subItems
     * @return array<string, mixed>
     */
    private static function chosen(array $subItems, string $code): array
    {
        foreach ($subItems as $subItem) {
            if (($subItem['code'] ?? null) === $code) {
                return $subItem;
            }
        }
        foreach ($subItems as $subItem) {
            if (JsValue::truthy($subItem['inStock'] ?? null)) {
                return $subItem;
            }
        }

        return $subItems[0] ?? [];
    }

    /**
     * The packaging asked for in the address, never a staff-only one (the cart would refuse it, TAK-0135).
     *
     * @param  list<array<string, mixed>>  $packagings
     * @return array<string, mixed>|null
     */
    private static function packOf(array $packagings, string $packCode): ?array
    {
        foreach ($packagings as $packaging) {
            if (! JsValue::truthy($packaging['staffOnly'] ?? null) && mb_strtoupper(JsValue::string($packaging['packCode'] ?? null)) === mb_strtoupper($packCode)) {
                return $packaging;
            }
        }

        return null;
    }

    /**
     * The first item with this value in a field.
     *
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>|null
     */
    private static function find(array $items, string $field, string $value): ?array
    {
        foreach ($items as $item) {
            if (($item[$field] ?? null) === $value) {
                return $item;
            }
        }

        return null;
    }

    /**
     * The method whose lead time the page shows: the first delivery method that is on and has rates, otherwise pickup.
     *
     * @param  array{carriers: array<string, Method>, pickup: Method}  $shipping
     * @return Method|null
     */
    private static function leadMethod(array $shipping): ?array
    {
        foreach (ShopProductFeed::CARRIERS as $carrier) {
            $method = $shipping['carriers'][$carrier];
            if ($method['enabled'] && in_array(true, array_column($method['zones'], 'rates'), true)) {
                return $method;
            }
        }

        return $shipping['pickup']['enabled'] ? $shipping['pickup'] : null;
    }

    /**
     * The lead time text of an article (leadTextFor with leadFor in delivery-times.js).
     *
     * @param  Method|null  $method
     * @param  array{override: array{min: int|float, max: int|float}|null, supplierLeadDays: int|float|null, expectedDate: string, itemRules: list<mixed>}|null  $info
     */
    private static function leadText(?array $method, ?array $info, bool $inStock, string $today): string
    {
        if ($method === null) {
            return '';
        }
        $lead = null;
        if ($info !== null && $info['override'] !== null) {
            $lead = $info['override'];
        } elseif ($method['lead'] !== null) {
            if ($inStock) {
                $lead = $method['lead'];
            } else {
                $expected = $info !== null && $info['expectedDate'] !== '' ? self::daysUntil($info['expectedDate'], $today) : null;
                $supplier = $info['supplierLeadDays'] ?? null;
                $days = $expected ?? ($supplier !== null && is_finite((float) $supplier) ? max(0, (int) JsValue::round((float) $supplier)) : null);
                if ($days !== null) {
                    // The supplier and the calendar count calendar days, the shop working days.
                    $added = (int) ceil($days * 5 / 7);
                    $lead = ['min' => $method['lead']['min'] + $added, 'max' => $method['lead']['max'] + $added];
                }
            }
        }
        if ($lead !== null && $lead['max'] == 0) {
            return 'Direct beschikbaar';
        }

        return ShippingQuote::leadSentence($lead === null ? null : ['min' => (int) $lead['min'], 'max' => (int) $lead['max']]);
    }

    /** The calendar days from today (UTC) to a date (YYYY-MM-DD at the start), at least 0; null for no date. */
    private static function daysUntil(string $date, string $today): ?int
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $date, $match) !== 1 || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $today, $now) !== 1) {
            return null;
        }
        $target = gmmktime(0, 0, 0, (int) $match[2], (int) $match[3], (int) $match[1]);
        $start = gmmktime(0, 0, 0, (int) $now[2], (int) $now[3], (int) $now[1]);

        return max(0, (int) JsValue::round(($target - $start) / 86400));
    }

    /**
     * The delivery terms of an article in plain words (deliveryNoteFor: effectiveRules + describeRules).
     *
     * @param  array{override: mixed, supplierLeadDays: mixed, expectedDate: string, itemRules: list<array{method: string, minQty: int|float, maxQty: int|float|null}>}|null  $info
     * @param  array{carriers: array<string, Method>, pickup: Method}  $shipping
     */
    private static function deliveryNote(?array $info, array $shipping, mixed $unit): string
    {
        if ($info === null) {
            return '';
        }
        $rules = [];
        foreach ($info['itemRules'] as $rule) {
            if (! in_array($rule['method'], self::RULE_METHODS, true)) {
                continue;
            }
            $min = floor((float) $rule['minQty']);
            $max = $rule['maxQty'] === null ? null : floor((float) $rule['maxQty']);
            if (! is_finite($min) || $min < 1 || $min > 1000000 || ($max !== null && (! is_finite($max) || $max < $min || $max > 1000000))) {
                continue;
            }
            $rules[] = ['method' => $rule['method'], 'minQty' => (int) $min, 'maxQty' => $max === null ? null : (int) $max];
            if (count($rules) >= 12) {
                break;
            }
        }
        if ($rules === []) {
            return '';
        }
        $unitText = JsValue::trim(JsValue::truthy($unit) ? JsValue::string($unit) : 'stuks');
        $unitText = $unitText !== '' ? $unitText : 'stuks';
        usort($rules, static fn (array $left, array $right): int => ($left['minQty'] <=> $right['minQty']) ?: (array_search($left['method'], self::RULE_METHODS, true) <=> array_search($right['method'], self::RULE_METHODS, true)));

        return implode(' · ', array_map(static function (array $rule) use ($shipping, $unitText): string {
            $range = $rule['maxQty'] === null
                ? ($rule['minQty'] <= 1 ? 'in elk aantal' : "vanaf {$rule['minQty']} {$unitText}")
                : ($rule['minQty'] <= 1 ? "tot {$rule['maxQty']} {$unitText}" : "van {$rule['minQty']} tot {$rule['maxQty']} {$unitText}");

            return JsValue::trim($shipping['carriers'][$rule['method']]['label'].' '.$range);
        }, $rules));
    }

    /**
     * A product as schema.org Product with its offer (productJsonLd in seo.js).
     *
     * @param  array<string, mixed>  $product
     * @param  list<array{name: string, value: string}>  $specifications
     * @return array<string, mixed>
     */
    private static function productJsonLd(array $product, string $baseUrl, string $canonicalPath, string $description, string $ean, array $specifications, string $brand): array
    {
        $url = ShopLayout::absoluteUrl($baseUrl, $canonicalPath);
        $seller = ['@type' => 'Organization', 'name' => ShopLayout::SHOP_NAME];
        $subItems = ShopKnowledge::listOf($product['subItems'] ?? null);
        $images = array_values(array_filter(array_map(static fn (mixed $image): string => self::imageUrl($baseUrl, $image), is_array($product['images'] ?? null) ? $product['images'] : [$product['image'] ?? null])));
        if ($subItems !== []) {
            $prices = array_map(static fn (array $subItem): float => ShopProductFeed::number($subItem['priceIncl'] ?? null), $subItems);
            $inStock = in_array(true, array_map(static fn (array $subItem): bool => JsValue::truthy($subItem['inStock'] ?? null), $subItems), true);
            $offers = [
                '@type' => 'AggregateOffer', 'priceCurrency' => 'EUR', 'offerCount' => count($subItems), 'url' => $url,
                'lowPrice' => self::fixed(min($prices)), 'highPrice' => self::fixed(max($prices)),
                'availability' => $inStock ? self::IN_STOCK : self::OUT_OF_STOCK, 'itemCondition' => 'https://schema.org/NewCondition', 'seller' => $seller,
            ];
        } else {
            $offers = [
                '@type' => 'Offer', 'priceCurrency' => 'EUR', 'price' => self::fixed(ShopProductFeed::number($product['priceIncl'] ?? null)), 'url' => $url,
                'availability' => JsValue::truthy($product['inStock'] ?? null) ? self::IN_STOCK : self::OUT_OF_STOCK, 'itemCondition' => 'https://schema.org/NewCondition', 'seller' => $seller,
            ];
        }
        $properties = array_map(static fn (array $spec): array => ['@type' => 'PropertyValue', 'name' => $spec['name'], 'value' => $spec['value']], array_slice($specifications, 0, 40));
        $gtin = $subItems === [] && preg_match('/^(\d{8}|\d{13})$/', $ean) === 1 ? $ean : '';
        $categoryName = $product['categoryName'] ?? null;

        return [
            '@context' => 'https://schema.org', '@type' => 'Product', 'name' => $product['name'] ?? null, 'sku' => $product['code'] ?? null, 'description' => $description,
            ...($brand !== '' ? ['brand' => ['@type' => 'Brand', 'name' => $brand]] : []),
            ...($gtin !== '' ? [strlen($gtin) === 13 ? 'gtin13' : 'gtin8' => $gtin] : []),
            ...($images !== [] ? ['image' => $images] : []),
            ...(JsValue::truthy($categoryName) ? ['category' => $categoryName] : []),
            ...($properties !== [] ? ['additionalProperty' => $properties] : []),
            'url' => $url, 'offers' => $offers,
        ];
    }

    /** Number.prototype.toFixed(2). */
    private static function fixed(float $value): string
    {
        return is_nan($value) ? 'NaN' : sprintf('%.2f', $value);
    }

    /** The absolute address of a product image (imageUrlOf): own images via artikelfoto/, https addresses as they are. */
    private static function imageUrl(string $baseUrl, mixed $image): string
    {
        $text = JsValue::text($image);
        if (str_starts_with($text, 'own:')) {
            return ShopLayout::absoluteUrl($baseUrl, 'artikelfoto/'.substr($text, 4));
        }

        return str_starts_with($text, 'https://') ? $text : '';
    }

    /** The address segment of a packaging (packSegmentOf). */
    private static function packSegment(mixed $packCode): string
    {
        return JsValue::encode(mb_strtolower(JsValue::string($packCode)));
    }

    /**
     * The price the visitor sees (shownPriceOf), NaN when it is missing.
     *
     * @param  array<string, mixed>  $shop
     * @param  array<string, mixed>  $item
     */
    private static function shownPrice(array $shop, array $item): float
    {
        $value = $shop['business'] ? ($shop['exclVat'] ? ($item['priceBusiness'] ?? null) : ($item['priceBusinessIncl'] ?? null)) : ($shop['exclVat'] ? ($item['priceExcl'] ?? null) : ($item['priceIncl'] ?? null));

        return is_int($value) || is_float($value) ? (float) $value : NAN;
    }

    /** A description as plain text (toPlain in description-format.js): no heading marks, bullets as •, no bold marks. */
    private static function toPlain(string $text): string
    {
        $text = (string) preg_replace('/^#{2,3}\s+/mu', '', $text);
        $text = (string) preg_replace('/^[*-]\s+/mu', "\u{2022} ", $text);

        return (string) preg_replace('/\*\*(?=\S)(.+?)\*\*/u', '$1', $text);
    }

    /** A text shortened to whole words with an ellipsis (shortText). */
    private static function shortText(string $text, int $maxLength): string
    {
        $flat = JsValue::trim(JsValue::squash($text));
        if (mb_strlen($flat) <= $maxLength) {
            return $flat;
        }
        $cut = mb_substr($flat, 0, $maxLength - 1);
        $space = mb_strrpos($cut, ' ');

        return JsValue::trim($space !== false && $space > $maxLength * 0.6 ? mb_substr($cut, 0, $space) : $cut)."\u{2026}";
    }
}
