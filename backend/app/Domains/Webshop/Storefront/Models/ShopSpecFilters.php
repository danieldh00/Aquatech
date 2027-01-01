<?php

namespace App\Domains\Webshop\Storefront\Models;

use NumberFormatter;

/**
 * Filters on technical specifications of the category and search pages (port of storefront-spec-filters.js, Melding:
 * TAK-0162, TAK-0183). The attributes and the filter settings per category come from the catalogue feed (specs), the
 * values per article from the feed article (spec_values, spec_category_id). Filtering is per variant: an artikelgroep
 * matches when one of its subartikelen matches all chosen filters, and each fitting subartikel then is a card of its own
 * (Melding: TAK-0340).
 *
 * Address parameters: f-<key>=<value> (repeatable) for a list or a step class, f-<key>-van / f-<key>-tot for a number, and
 * f-<key>=<number> for a range attribute: what the customer needs has to lie within it (Melding: TAK-0640).
 *
 * @phpstan-type Filter array{key: string, attribute: array<string, mixed>, mode: string, step: float, position: float}
 * @phpstan-type Choice array{values?: list<string>, from?: ?float, to?: ?float, needed?: float}
 * @phpstan-type Pair array{0: string, 1: string}
 * @phpstan-type Variant array{item: mixed, values: array<mixed>, category: mixed}
 * @phpstan-type Entry array{product: array<string, mixed>, variants: list<Variant>}
 * @phpstan-type SpecModel array{groups: list<array<string, mixed>>, chips: list<array{label: string, remove: list<Pair>}>, resultCount: int}
 * @phpstan-type SpecResult array{products: list<array<string, mixed>>, params: list<Pair>, model: SpecModel|null}
 */
final class ShopSpecFilters
{
    public const string PREFIX = 'f-';

    private static ?NumberFormatter $dutch = null;

    /**
     * Applies the filters to the products of a page and builds what the page shows (applySpecFilters).
     *
     * @param  list<array<string, mixed>>  $products  The products of the page, before paging.
     * @param  array<string, mixed>|null  $specs  The feed specs (attributes, filters per category id).
     * @param  callable(string): ?array<string, mixed>  $articleOf  The feed article by code.
     * @param  array<int|string, mixed>  $query  The parsed query (ShopQuery).
     * @param  (callable(array<string, mixed>): bool)|null  $fits  The other filters of the page (stock, price). An artikelgroep
     *                                                             as one card is judged as a whole; as cards of its own and in the counts each subartikel is judged by itself.
     * @return SpecResult
     */
    public static function apply(array $products, ?array $specs, callable $articleOf, array $query, ?callable $fits = null): array
    {
        $fits ??= static fn (array $product): bool => true;
        $whole = array_values(array_filter($products, $fits));
        $attributeList = self::maps($specs['attributes'] ?? []);
        if ($attributeList === [] || $products === []) {
            return ['products' => $whole, 'params' => [], 'model' => null];
        }
        $attributes = [];
        foreach ($attributeList as $attribute) {
            $attributes["\0".JsValue::string($attribute['key'] ?? null)] = $attribute;
        }
        $entries = [];
        foreach ($products as $product) {
            $items = is_array($product['subItems'] ?? null) && $product['subItems'] !== [] ? array_values($product['subItems']) : [$product];
            $variants = [];
            foreach ($items as $item) {
                if (! $fits($items === [$product] || ! is_array($item) ? $product : self::looseCard($product, $item))) {
                    continue;
                }
                $article = $articleOf(JsValue::string(is_array($item) ? ($item['code'] ?? null) : null));
                $values = $article !== null && is_array($article['spec_values'] ?? null) ? $article['spec_values'] : [];
                $category = $article !== null ? (JsValue::truthy($article['spec_category_id'] ?? null) ? $article['spec_category_id'] : ($article['category_id'] ?? null)) : null;
                $variants[] = ['item' => $item, 'values' => $values, 'category' => JsValue::truthy($category) ? $category : null];
            }
            if ($variants !== []) {
                $entries[] = ['product' => $product, 'variants' => $variants];
            }
        }

        // The filters of this page: the union of the filter settings of the categories of the listed products.
        $settings = is_array($specs['filters'] ?? null) ? $specs['filters'] : [];
        /** @var array<string, Filter> $filters */
        $filters = [];
        $categories = [];
        foreach ($entries as $entry) {
            foreach ($entry['variants'] as $variant) {
                if ($variant['category'] !== null && ! in_array(JsValue::string($variant['category']), $categories, true)) {
                    $categories[] = JsValue::string($variant['category']);
                }
            }
        }
        foreach ($categories as $category) {
            foreach (self::maps($settings[$category] ?? []) as $setting) {
                $key = JsValue::string($setting['key'] ?? null);
                $attribute = $attributes["\0".$key] ?? null;
                if ($attribute === null || isset($filters["\0".$key])) {
                    continue;
                }
                $step = self::numeric($setting['step'] ?? null);
                $mode = match ($attribute['type'] ?? null) {
                    'getal' => ($setting['mode'] ?? null) === 'steps' && $step > 0 ? 'steps' : 'range',
                    'bereik' => 'contains',
                    default => 'list',
                };
                $filters["\0".$key] = ['key' => $key, 'attribute' => $attribute, 'mode' => $mode, 'step' => is_nan($step) ? 0.0 : $step, 'position' => self::numberOr0($setting['position'] ?? null)];
            }
        }
        if ($filters === []) {
            return ['products' => $whole, 'params' => [], 'model' => null];
        }

        $chosen = self::chosen($query, $filters);
        $params = [];
        foreach ($chosen as $slot => $choice) {
            $key = substr($slot, 1);
            foreach ($choice['values'] ?? [] as $value) {
                $params[] = [self::PREFIX.$key, $value];
            }
            if (isset($choice['needed'])) {
                $params[] = [self::PREFIX.$key, self::paramNumber($choice['needed'])];
            }
            if (($choice['from'] ?? null) !== null) {
                $params[] = [self::PREFIX.$key.'-van', self::paramNumber($choice['from'])];
            }
            if (($choice['to'] ?? null) !== null) {
                $params[] = [self::PREFIX.$key.'-tot', self::paramNumber($choice['to'])];
            }
        }

        // Per product the variants that fit all choices.
        $result = $chosen === [] ? $whole : [];
        foreach ($chosen === [] ? [] : $entries as $entry) {
            $fit = array_values(array_filter($entry['variants'], static fn (array $variant): bool => self::fitsAll($filters, $chosen, $variant['values'])));
            if ($fit === []) {
                continue;
            }
            $product = $entry['product'];
            $subItems = is_array($product['subItems'] ?? null) ? $product['subItems'] : [];
            // Without a chosen filter the cards stay as they are. With a filter each fitting subartikel is its own card,
            // next to the others of its artikelgroep (Melding: TAK-0340).
            if ($subItems === []) {
                $result[] = $product;

                continue;
            }
            foreach ($fit as $variant) {
                if (is_array($variant['item'])) {
                    $result[] = self::looseCard($product, $variant['item']);
                }
            }
        }

        $ordered = array_values($filters);
        usort($ordered, static fn (array $left, array $right): int => ($left['position'] <=> $right['position']) ?: JsValue::compare(JsValue::string($left['attribute']['name'] ?? null), JsValue::string($right['attribute']['name'] ?? null)));
        $groups = [];
        foreach ($ordered as $filter) {
            $group = self::group($filter, $entries, $filters, $chosen);
            if ($group !== null) {
                $groups[] = $group;
            }
        }

        $chips = [];
        foreach ($chosen as $slot => $choice) {
            $filter = $filters[$slot];
            $key = substr($slot, 1);
            foreach ($choice['values'] ?? [] as $value) {
                $chips[] = ['label' => $filter['mode'] === 'steps' ? self::stepLabel($filter['attribute'], $value, $filter['step']) : self::valueLabel($filter['attribute'], $value), 'remove' => [[self::PREFIX.$key, $value]]];
            }
            if (isset($choice['needed'])) {
                $chips[] = ['label' => JsValue::string($filter['attribute']['name'] ?? null).' '.self::dutch($choice['needed']).(JsValue::truthy($filter['attribute']['unit'] ?? null) ? ' '.JsValue::string($filter['attribute']['unit']) : ''), 'remove' => [[self::PREFIX.$key, self::paramNumber($choice['needed'])]]];
            }
            $from = $choice['from'] ?? null;
            $to = $choice['to'] ?? null;
            if ($from !== null || $to !== null) {
                $unit = JsValue::truthy($filter['attribute']['unit'] ?? null) ? ' '.JsValue::string($filter['attribute']['unit']) : '';
                $label = $from !== null && $to !== null ? self::dutch($from)."\u{2013}".self::dutch($to).$unit : ($from !== null ? 'vanaf '.self::dutch($from).$unit : 'tot '.self::dutch((float) $to).$unit);
                $chips[] = ['label' => JsValue::string($filter['attribute']['name'] ?? null).' '.$label, 'remove' => [[self::PREFIX.$key.'-van', $from === null ? '' : self::paramNumber($from)], [self::PREFIX.$key.'-tot', $to === null ? '' : self::paramNumber($to)]]];
            }
        }

        return ['products' => $result, 'params' => $params, 'model' => ['groups' => $groups, 'chips' => $chips, 'resultCount' => count($result)]];
    }

    /**
     * One fitting subartikel as a card of its own: the artikelgroep's card without the choice of subartikel, with the
     * name of the group plus the label, the data of the subartikel (price, stock, code) and `variantCode`, which makes
     * the card link to /product/<slug>/?v=<code>. `variantGroup` is the group's code, to keep the cards together.
     *
     * @param  array<string, mixed>  $product  The artikelgroep.
     * @param  array<array-key, mixed>  $subItem  The subartikel.
     * @return array<string, mixed>
     */
    private static function looseCard(array $product, array $subItem): array
    {
        $card = $product;
        unset($card['subItems']);
        foreach ($subItem as $field => $value) {
            if (is_string($field) && ! in_array($field, ['name', 'slug', 'attributeName'], true) && ! ($field === 'image' && ! JsValue::truthy($value))) {
                $card[$field] = $value;
            }
        }
        $label = JsValue::string($subItem['label'] ?? null);
        $card['name'] = JsValue::string($product['name'] ?? null).($label !== '' ? ' '.$label : '');
        $card['variantCode'] = JsValue::string($subItem['code'] ?? null);
        $card['variantGroup'] = JsValue::string($product['code'] ?? null);

        return $card;
    }

    /**
     * The query part of the chosen filters, minus the given pairs (specQuery).
     *
     * @param  list<Pair>  $params
     * @param  list<Pair>  $without
     */
    public static function query(array $params, array $without = []): string
    {
        $skip = array_map(static fn (array $pair): string => $pair[0]."\0".$pair[1], $without);
        $parts = [];
        foreach ($params as [$name, $value]) {
            if (! in_array($name."\0".$value, $skip, true)) {
                $parts[] = JsValue::encode($name).'='.JsValue::encode($value);
            }
        }

        return implode('&', $parts);
    }

    /**
     * The block of one filter in the side bar, or null when it has nothing to show.
     *
     * @param  Filter  $filter
     * @param  list<Entry>  $entries
     * @param  array<string, Filter>  $filters
     * @param  array<string, Choice>  $chosen
     * @return array<string, mixed>|null
     */
    private static function group(array $filter, array $entries, array $filters, array $chosen): ?array
    {
        $key = $filter['key'];
        $attribute = $filter['attribute'];
        $choice = $chosen["\0".$key] ?? [];
        $others = [];
        foreach ($entries as $entry) {
            $fitting = array_values(array_filter($entry['variants'], static fn (array $variant): bool => self::fitsAll($filters, $chosen, $variant['values'], $key)));
            if ($fitting !== []) {
                $others[] = $fitting;
            }
        }
        if ($filter['mode'] === 'range' || $filter['mode'] === 'contains') {
            $numbers = [];
            foreach ($others as $list) {
                foreach ($list as $variant) {
                    foreach (self::listOf($variant['values'][$key] ?? null) as $value) {
                        $number = self::numberOf($value);
                        if ($number !== null) {
                            $numbers[] = $number;
                        }
                    }
                }
            }
            if ($filter['mode'] === 'contains') {
                return $numbers === [] && ! isset($choice['needed']) ? null : [
                    'key' => $key, 'name' => $attribute['name'] ?? null, 'unit' => JsValue::truthy($attribute['unit'] ?? null) ? $attribute['unit'] : '', ...self::help($attribute), 'kind' => 'contains',
                    'fieldName' => self::PREFIX.$key, 'value' => isset($choice['needed']) ? self::paramNumber($choice['needed']) : '',
                    'min' => $numbers !== [] ? self::dutch(min($numbers)) : '', 'max' => $numbers !== [] ? self::dutch(max($numbers)) : '',
                ];
            }
            if ($numbers === [] && ($choice['from'] ?? null) === null && ($choice['to'] ?? null) === null) {
                return null;
            }

            return [
                'key' => $key, 'name' => $attribute['name'] ?? null, 'unit' => JsValue::truthy($attribute['unit'] ?? null) ? $attribute['unit'] : '', ...self::help($attribute), 'kind' => 'range',
                'fromName' => self::PREFIX.$key.'-van', 'toName' => self::PREFIX.$key.'-tot',
                'from' => ($choice['from'] ?? null) === null ? '' : self::paramNumber($choice['from']), 'to' => ($choice['to'] ?? null) === null ? '' : self::paramNumber($choice['to']),
                'min' => $numbers !== [] ? self::dutch(min($numbers)) : '', 'max' => $numbers !== [] ? self::dutch(max($numbers)) : '',
            ];
        }
        $counts = [];
        foreach ($others as $list) {
            $seen = [];
            foreach ($list as $variant) {
                foreach (self::listOf($variant['values'][$key] ?? null) as $value) {
                    if ($filter['mode'] === 'steps') {
                        $number = self::numberOf($value);
                        $value = $number === null ? '' : self::stepClass($number, $filter['step']);
                    } else {
                        $value = JsValue::string($value);
                    }
                    if ($value !== '' && ! in_array($value, $seen, true)) {
                        $seen[] = $value;
                    }
                }
            }
            foreach ($seen as $value) {
                $counts["\0".$value] = ($counts["\0".$value] ?? 0) + 1;
            }
        }
        $countKeys = array_map(static fn (string $slot): string => substr($slot, 1), array_keys($counts));
        $wanted = $choice['values'] ?? [];
        if ($filter['mode'] === 'steps') {
            $order = $countKeys;
            usort($order, static fn (string $left, string $right): int => JsValue::number($left) <=> JsValue::number($right));
        } elseif (($attribute['type'] ?? null) === 'getal') {
            $order = $countKeys;
            usort($order, static fn (string $left, string $right): int => (self::numberOf($left) ?? 0) <=> (self::numberOf($right) ?? 0));
        } else {
            $choices = array_map(JsValue::string(...), self::listOf($attribute['choices'] ?? null));
            $rest = array_values(array_filter($countKeys, static fn (string $value): bool => ! in_array($value, $choices, true)));
            usort($rest, JsValue::compare(...));
            $order = [...array_values(array_filter($choices, static fn (string $value): bool => isset($counts["\0".$value]))), ...$rest];
        }
        $values = [...$order, ...array_values(array_filter($wanted, static fn (string $value): bool => ! isset($counts["\0".$value])))];
        if ($values === []) {
            return null;
        }

        return [
            'key' => $key, 'name' => $attribute['name'] ?? null, 'unit' => JsValue::truthy($attribute['unit'] ?? null) ? $attribute['unit'] : '', ...self::help($attribute), 'kind' => 'list', 'fieldName' => self::PREFIX.$key,
            'options' => array_map(static fn (string $value): array => [
                'value' => $value,
                'label' => $filter['mode'] === 'steps' ? self::stepLabel($attribute, $value, $filter['step']) : self::valueLabel($attribute, $value),
                'count' => $counts["\0".$value] ?? 0,
                'checked' => in_array($value, $wanted, true),
            ], $values),
        ];
    }

    /**
     * The explanation for customers of a filter, only when there is one (Melding: TAK-0632).
     *
     * @param  array<string, mixed>  $attribute
     * @return array{help?: string}
     */
    private static function help(array $attribute): array
    {
        $text = JsValue::trim(JsValue::text($attribute['help'] ?? null));

        return $text === '' ? [] : ['help' => $text];
    }

    /**
     * The chosen filters from the query (chosenOf), in the order of the filters.
     *
     * @param  array<int|string, mixed>  $query
     * @param  array<string, Filter>  $filters
     * @return array<string, Choice>
     */
    private static function chosen(array $query, array $filters): array
    {
        $chosen = [];
        foreach ($filters as $slot => $filter) {
            $key = substr($slot, 1);
            if ($filter['mode'] === 'range') {
                $from = self::numberOf($query[self::PREFIX.$key.'-van'] ?? null);
                $to = self::numberOf($query[self::PREFIX.$key.'-tot'] ?? null);
                if ($from !== null || $to !== null) {
                    $chosen[$slot] = ['from' => $from, 'to' => $to];
                }

                continue;
            }
            $raw = $query[self::PREFIX.$key] ?? null;
            if ($filter['mode'] === 'contains') {
                $needed = self::typedNumber($raw);
                if ($needed !== null) {
                    $chosen[$slot] = ['needed' => $needed];
                }

                continue;
            }
            $list = is_array($raw) && array_is_list($raw) ? $raw : [$raw];
            $values = [];
            foreach (array_slice(array_values(array_filter($list, static fn (mixed $value): bool => is_string($value) && $value !== '')), 0, 50) as $value) {
                if (! in_array($value, $values, true)) {
                    $values[] = $value;
                }
            }
            if ($values !== []) {
                $chosen[$slot] = ['values' => $values];
            }
        }

        return $chosen;
    }

    /**
     * Whether the values of one article fit all choices, optionally leaving one filter out.
     *
     * @param  array<string, Filter>  $filters
     * @param  array<string, Choice>  $chosen
     * @param  array<mixed>  $values
     */
    private static function fitsAll(array $filters, array $chosen, array $values, string $skip = ''): bool
    {
        foreach ($chosen as $slot => $choice) {
            $key = substr($slot, 1);
            if ($key === $skip) {
                continue;
            }
            $filter = $filters[$slot] ?? null;
            if ($filter !== null && ! self::fits($filter, $choice, self::listOf($values[$key] ?? null))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the values of one article fit one filter choice.
     *
     * @param  Filter  $filter
     * @param  Choice  $choice
     * @param  list<mixed>  $values
     */
    private static function fits(array $filter, array $choice, array $values): bool
    {
        if ($values === []) {
            return false;
        }
        if ($filter['mode'] === 'range') {
            foreach ($values as $value) {
                $number = self::numberOf($value);
                if ($number !== null && (($choice['from'] ?? null) === null || $number >= $choice['from']) && (($choice['to'] ?? null) === null || $number <= $choice['to'])) {
                    return true;
                }
            }

            return false;
        }
        if ($filter['mode'] === 'contains') {
            $numbers = array_values(array_filter(array_map(self::numberOf(...), $values), static fn (?float $number): bool => $number !== null));

            return $numbers !== [] && isset($choice['needed']) && $choice['needed'] >= min($numbers) && $choice['needed'] <= max($numbers);
        }
        $wanted = $choice['values'] ?? [];
        foreach ($values as $value) {
            if ($filter['mode'] === 'steps') {
                $number = self::numberOf($value);
                if ($number !== null && in_array(self::stepClass($number, $filter['step']), $wanted, true)) {
                    return true;
                }
            } elseif (in_array($value, $wanted, true)) {
                return true;
            }
        }

        return false;
    }

    /** The text of one stored value for the visitor: "0,37 kW", "Ja", "1\"" (valueLabel). */
    private static function valueLabel(mixed $attribute, string $value): string
    {
        $attribute = is_array($attribute) ? $attribute : [];
        if (($attribute['type'] ?? null) === 'getal') {
            $number = self::numberOf($value);

            return $number === null ? $value : self::dutch($number).(JsValue::truthy($attribute['unit'] ?? null) ? ' '.JsValue::string($attribute['unit']) : '');
        }
        if (($attribute['type'] ?? null) === 'janee') {
            return $value === 'ja' ? 'Ja' : ($value === 'nee' ? 'Nee' : $value);
        }

        return $value;
    }

    /** The lower bound of the step class of a number, as stored text (stepClassOf). */
    private static function stepClass(float $value, float $step): string
    {
        return JsValue::numberString(JsValue::round(floor($value / $step) * $step * 10000) / 10000);
    }

    /** The label of a step class: "0,5–1 kW" (stepLabel). */
    private static function stepLabel(mixed $attribute, string $lower, float $step): string
    {
        $attribute = is_array($attribute) ? $attribute : [];
        $from = JsValue::number($lower);

        return self::dutch($from)."\u{2013}".self::dutch(JsValue::round(($from + $step) * 10000) / 10000).(JsValue::truthy($attribute['unit'] ?? null) ? ' '.JsValue::string($attribute['unit']) : '');
    }

    /** A stored ("0.37") or typed ("0,37") number, or null (numberOf). */
    private static function numberOf(mixed $text): ?float
    {
        $clean = is_string($text) ? preg_replace('/,/', '.', JsValue::trim($text), 1) ?? '' : '';
        if ($clean === '') {
            return null;
        }
        $value = JsValue::number($clean);

        return is_finite($value) ? $value : null;
    }

    /** A number as a customer types it: "3.000" is three thousand. */
    private static function typedNumber(mixed $text): ?float
    {
        $plain = is_string($text) ? preg_replace('/\s+/u', '', $text) ?? '' : '';

        return self::numberOf(preg_match('/^-?[1-9]\d{0,2}(?:\.\d{3})+(?:,\d+)?$/', $plain) === 1 ? str_replace('.', '', $plain) : $plain);
    }

    /** A number for the address bar: no thousands separator, Dutch comma (paramNumber). */
    private static function paramNumber(float $value): string
    {
        return preg_replace('/\./', ',', JsValue::numberString($value), 1) ?? '';
    }

    /** A number the Dutch way, at most four decimals ("0,37", "7.200"). */
    private static function dutch(float $value): string
    {
        if (self::$dutch === null) {
            self::$dutch = new NumberFormatter('nl_NL', NumberFormatter::DECIMAL);
            self::$dutch->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, 4);
            self::$dutch->setAttribute(NumberFormatter::ROUNDING_MODE, NumberFormatter::ROUND_HALFUP);
        }

        return (string) self::$dutch->format($value);
    }

    /** Number(value) of a feed number, NaN when it is none. */
    private static function numeric(mixed $value): float
    {
        return match (true) {
            is_int($value), is_float($value) => (float) $value,
            is_string($value) => JsValue::number($value),
            is_bool($value) => $value ? 1.0 : 0.0,
            $value === null => 0.0,
            default => NAN,
        };
    }

    /** Number(value) || 0. */
    private static function numberOr0(mixed $value): float
    {
        $number = self::numeric($value);

        return is_nan($number) ? 0.0 : $number;
    }

    /**
     * A list value of the feed (not a list = empty).
     *
     * @return list<mixed>
     */
    private static function listOf(mixed $value): array
    {
        return is_array($value) && array_is_list($value) ? $value : [];
    }

    /**
     * The arrays in a list (objects of the feed).
     *
     * @return list<array<string, mixed>>
     */
    private static function maps(mixed $value): array
    {
        $result = [];
        foreach (is_array($value) ? $value : [] as $item) {
            if (is_array($item)) {
                /** @var array<string, mixed> $item */
                $result[] = $item;
            }
        }

        return $result;
    }
}
