<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Webshop\Storefront\Catalogue\ShopSearch;

/**
 * The view model of the search page /zoeken/ (Melding: TAK-0183): a port of searchPageModel in
 * hub/backend/src/webshop/storefront-vue-model.js with what searchRoute in storefront.js decided before it (the search
 * text, the matches, the stock filter, the specification filters and the packagings).
 *
 * @phpstan-import-type Input from CmsPageModel
 * @phpstan-import-type Pair from ShopSpecFilters
 * @phpstan-import-type Entry from ShopSearch as SearchEntry
 */
final class SearchPageModel
{
    /** Results per page (MAX_SEARCH_RESULTS in storefront-pages.js). */
    private const int PAGE_SIZE = 60;

    /** The longest search text in code points. */
    private const int MAX_QUERY = 80;

    /** The most GA4 items in one event (MAX_EVENT_ITEMS). */
    private const int MAX_EVENT_ITEMS = 50;

    /**
     * The search text of a request: q only when it is one text, trimmed and cut to 80 code points.
     *
     * @param  array<int|string, mixed>  $query  The parsed query (ShopQuery).
     */
    public static function textOf(array $query): string
    {
        return is_string($query['q'] ?? null) ? mb_substr(JsValue::trim($query['q']), 0, self::MAX_QUERY) : '';
    }

    /**
     * The model of the search page.
     *
     * @param  array<int|string, mixed>  $query  The parsed query (ShopQuery).
     * @param  Input  $input  The page inputs.
     * @param  array{articles: array<string, array<string, mixed>>, specs: array<string, mixed>|null, vatChoice: string, index?: list<SearchEntry>}  $feed  The feed articles by code, the feed specs, the kept search texts and the visitor's VAT choice.
     * @return array{model: array<string, mixed>, text: string, found: int, onlyInStock: bool} The model, the search text, the number of matches and the stock filter.
     */
    public static function of(array $query, array $input, array $feed): array
    {
        $shop = $input['shop'];
        $text = self::textOf($query);
        $onlyInStock = ($query['voorraad'] ?? null) === '1';
        $catalogue = ShopKnowledge::listOf($input['catalogue']['products'] ?? null);
        // All matches: the filters and the number of results are about every match, the page is cut after them (Melding: TAK-0533).
        $search = ShopSearch::search($catalogue, $text, $onlyInStock, count($catalogue), $feed['index'] ?? null);
        $found = $search['products'];
        $articleOf = static fn (string $code): ?array => $feed['articles'][$code] ?? null;
        $spec = $text !== '' && ShopKnowledge::listOf($feed['specs']['attributes'] ?? null) !== []
            ? ShopSpecFilters::apply($found, $feed['specs'], $articleOf, $query, static fn (array $product): bool => ! $onlyInStock || JsValue::truthy($product['inStock'] ?? null))
            : ['products' => $found, 'params' => [], 'model' => null];
        $products = $spec['products'];
        $params = $spec['params'];
        $pageCount = max(1, (int) ceil(count($products) / self::PAGE_SIZE));
        $page = (int) min(max(1, BrowsePageModel::pageOf($query['pagina'] ?? null)), $pageCount);
        $shown = array_slice($products, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE);
        $packagingsOf = ShopListPackagings::of(array_values(array_map(static fn (array $product): string => JsValue::string($product['code'] ?? null), array_filter($shown, static fn (array $product): bool => ShopKnowledge::listOf($product['subItems'] ?? null) === []))), $feed['articles'], $shop, $feed['vatChoice']);
        $encoded = JsValue::encode($text);
        $specPart = $params !== [] ? '&'.ShopSpecFilters::query($params) : '';
        $site = $input['content']['site'];
        $contact = is_array($site['contact'] ?? null) ? $site['contact'] : [];
        $phone = JsValue::truthy($contact['phone'] ?? null) ? JsValue::string($contact['phone']) : '';
        $items = [];
        foreach ($shown as $index => $product) {
            $subItems = ShopKnowledge::listOf($product['subItems'] ?? null);
            $items[] = ShopCards::analyticsItem($product, ShopCards::analyticsPrice($shop, $subItems[0] ?? $product), ['listName' => 'Zoekresultaten', 'index' => ($page - 1) * self::PAGE_SIZE + $index + 1]);
        }
        $pageHref = static fn (int $number): string => self::link($encoded, $onlyInStock, $params, []).($number > 1 ? '&pagina='.$number : '');
        $events = JsValue::truthy($shop['analytics']) && $text !== '' ? self::events($items, $text, count($products)) : '';

        $model = [
            'layout' => ShopLayout::layout($input['content'], $shop, $input['groups'], $input['plannerOn'], $input['version'], $input['today']),
            'head' => [...ShopLayout::head($shop, ['title' => "Zoeken \u{2013} ".ShopLayout::SHOP_NAME, 'description' => 'Zoek een product in de webshop van AquaTech Service.', 'canonicalPath' => null, 'ogImage' => '', 'ogType' => 'website', 'jsonLd' => []], $input['version']), 'events' => $events],
            'root' => '../',
            'scripts' => ['subItems' => array_filter($shown, static fn (array $product): bool => JsValue::truthy($product['subItems'] ?? null)) !== [] || $packagingsOf !== [], 'productCards' => $shown !== []],
            'query' => $text,
            'summary' => $text !== '' ? ['countText' => JsValue::string(count($products)).' '.(count($products) === 1 ? 'product' : 'producten'), 'truncated' => $page === 1 && $pageCount > 1 ? count($shown) : 0] : null,
            'widened' => $text !== '' && $search['widened'] && $products !== [],
            'stockFilter' => $text !== '' ? ['onlyInStock' => $onlyInStock, 'allHref' => './?q='.$encoded.$specPart, 'stockHref' => './?q='.$encoded.'&voorraad=1'.$specPart] : null,
            'specFilters' => $spec['model'] !== null ? [
                'groups' => $spec['model']['groups'],
                'hidden' => [['name' => 'q', 'value' => $text], ...($onlyInStock ? [['name' => 'voorraad', 'value' => '1']] : [])],
                'params' => array_map(static fn (array $pair): array => ['name' => $pair[0], 'value' => $pair[1]], $params),
                'chips' => array_map(static fn (array $chip): array => ['label' => $chip['label'], 'href' => self::link($encoded, $onlyInStock, $params, $chip['remove'])], $spec['model']['chips']),
                'clearHref' => $params !== [] ? self::link($encoded, $onlyInStock, $params, $params) : '',
                'resultCount' => $spec['model']['resultCount'],
            ] : null,
            'noResults' => $text !== '' && $found === [] ? [
                'groups' => array_map(static fn (array $group): array => ['slug' => $group['slug'] ?? null, 'name' => $group['name'] ?? null], $input['groups']),
                'phone' => $phone, 'phoneHref' => $phone !== '' ? ContactPageModel::phoneLink($phone) : '',
            ] : null,
            'cards' => array_map(static fn (array $product): array => ShopCards::listCard($product, $shop, $packagingsOf[JsValue::string($product['code'] ?? null)] ?? []), $shown),
            'pages' => $pageCount > 1 ? [
                'links' => array_map(static fn (int $number): array => ['number' => $number, 'href' => $pageHref($number), 'current' => $number === $page], range(1, $pageCount)),
                'nextHref' => $page < $pageCount ? $pageHref($page + 1) : '',
            ] : null,
        ];

        return ['model' => $model, 'text' => $text, 'found' => count($found), 'onlyInStock' => $onlyInStock];
    }

    /**
     * The search address with the chosen filters, minus some specification filters.
     *
     * @param  string  $encoded  The search text, encoded for the address.
     * @param  list<Pair>  $params  The chosen specification filters.
     * @param  list<Pair>  $without  The pairs to leave out.
     */
    private static function link(string $encoded, bool $onlyInStock, array $params, array $without): string
    {
        $rest = ShopSpecFilters::query($params, $without);

        return './?q='.$encoded.($onlyInStock ? '&voorraad=1' : '').($rest !== '' ? '&'.$rest : '');
    }

    /**
     * The GA4 events of the search results as JSON (listEvents with a search term + eventsJson).
     *
     * @param  list<array<string, mixed>>  $items  The GA4 items of the shown products.
     * @param  string  $term  The search text.
     * @param  int  $resultCount  The number of results.
     */
    private static function events(array $items, string $term, int $resultCount): string
    {
        $cut = JsValue::slice($term, 80);
        $events = [['name' => 'view_search_results', 'params' => ['search_term' => $cut, 'result_count' => $resultCount]]];
        if ($resultCount === 0) {
            $events[] = ['name' => 'search_no_results', 'params' => ['search_term' => $cut]];
        }
        if ($items !== []) {
            $events[] = ['name' => 'view_item_list', 'params' => ['item_list_id' => 'zoekresultaten', 'item_list_name' => 'Zoekresultaten', 'items' => array_slice($items, 0, self::MAX_EVENT_ITEMS)]];
        }

        return JsValue::stringify($events);
    }
}
