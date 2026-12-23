<?php

namespace App\Domains\Webshop\Storefront\Models;

/**
 * The view model of the wholesale window /groothandel/ (Melding: TAK-0183): a port of wholesalePageModel in
 * hub/backend/src/webshop/storefront-vue-wholesale-model.js with orderableProducts (storefront-wholesale-pages.js) and
 * wholesalePrice (wholesale.js). Every orderable article (loose articles and each sub-article, by name), its price for
 * this customer at the minimum quantity and at every higher tier, its terms, the categories for the filter and the last
 * orders to order again.
 *
 * @phpstan-import-type Input from CmsPageModel
 *
 * @phpstan-type Recent array{id: string, number: string, createdAt: string|null, total: int|float}
 */
final class WholesalePageModel
{
    /**
     * The model of the window.
     *
     * @param  Input  $input  The page inputs (the catalogue is the same for every visitor).
     * @param  int|float  $discount  The fixed discount (%) of the customer.
     * @param  list<Recent>  $recent  The customer's last orders that are not cancelled.
     * @param  array<string, mixed>  $page  Extra page fields: the outcome of an action and the pasted text (empty on a visit).
     * @param  (\Closure(string, int): (float|null))|null  $customerPrice  The unit price excl. VAT of an article code at a
     *                                                                     quantity as the cart charges this customer (its Prijsafspraken, Melding: TAK-0332); null = priceAt.
     * @return array<string, mixed>
     */
    public static function of(array $input, int|float $discount, array $recent, array $page = [], ?\Closure $customerPrice = null): array
    {
        $catalogue = $input['catalogue'];
        $shop = $input['shop'];
        /** @var list<array<string, mixed>> $categories */
        $categories = $catalogue['categories'] ?? [];
        /** @var list<array<string, mixed>> $products */
        $products = $catalogue['products'] ?? [];
        /** @var list<array<string, mixed>> $subItemProducts */
        $subItemProducts = $catalogue['subItemProducts'] ?? [];

        /** @var array<string, mixed> */
        return JsValue::whole([
            'layout' => ShopLayout::layout($input['content'], $shop, $input['groups'], $input['plannerOn'], $input['version'], $input['today']),
            'head' => [...ShopLayout::head($shop, ['title' => "Groothandel \u{2013} ".ShopLayout::SHOP_NAME, 'description' => 'Bestel in bulk bij '.ShopLayout::SHOP_NAME.'.', 'canonicalPath' => null, 'ogImage' => '', 'ogType' => 'website', 'jsonLd' => []], $input['version']), 'events' => ''],
            'canonical' => false,
            'root' => '../',
            'scripts' => ['subItems' => false, 'productCards' => false, 'extra' => 'groothandel.js'],
            'page' => [
                'kind' => 'wholesale',
                'discount' => $discount,
                'categories' => array_map(static fn (array $category): array => ['slug' => $category['slug'] ?? null, 'name' => $category['name'] ?? null], $categories),
                'recent' => array_map(static fn (array $order): array => ['id' => $order['id'], 'number' => $order['number'], 'date' => self::date($order['createdAt']), 'total' => $order['total']], $recent),
                'rows' => array_map(static fn (array $product): array => self::row($product, $discount, $customerPrice), self::orderable($products, $subItemProducts)),
                ...$page,
            ],
        ]);
    }

    /**
     * Every orderable article: loose articles and each sub-article on its own (an article group itself is not orderable),
     * by name and then code (orderableProducts in storefront-wholesale-pages.js).
     *
     * @param  list<array<string, mixed>>  $products  The listed products.
     * @param  list<array<string, mixed>>  $subItemProducts  The sub-articles.
     * @return list<array<string, mixed>>
     */
    public static function orderable(array $products, array $subItemProducts): array
    {
        $rows = [...array_values(array_filter($products, static fn (array $product): bool => ! JsValue::truthy($product['subItems'] ?? null))), ...$subItemProducts];
        usort($rows, static fn (array $left, array $right): int => JsValue::compareNumeric(JsValue::string($left['name'] ?? null), JsValue::string($right['name'] ?? null))
            ?: JsValue::compare(JsValue::string($left['code'] ?? null), JsValue::string($right['code'] ?? null)));

        return $rows;
    }

    /**
     * The unit price excl. VAT for a wholesale customer at a quantity (wholesalePrice in wholesale.js): the business list
     * price minus the largest of tier, customer and category discount, capped at the consumer promo price.
     *
     * @param  array<string, mixed>  $product  The article.
     * @param  int|float  $quantity  The quantity.
     * @param  int|float  $discount  The fixed discount (%) of the customer.
     */
    public static function priceAt(array $product, int|float $quantity, int|float $discount): float
    {
        $fromTier = 0;
        foreach (self::tiers($product) as $tier) {
            if ($quantity >= $tier['minQty'] && $tier['discountPct'] > $fromTier) {
                $fromTier = $tier['discountPct'];
            }
        }
        $fromCategory = max(0, self::number($product['categoryDiscountPct'] ?? null));
        $pct = max($fromTier, max(0, $discount), $fromCategory);
        $base = self::number($product['priceBusinessList'] ?? null);
        $unit = JsValue::round(($pct > 0 ? $base * (1 - $pct / 100) : $base) * 100) / 100;
        $cap = $product['promoCapExcl'] ?? null;

        return is_int($cap) || is_float($cap) ? min($unit, JsValue::round($cap * 100) / 100) : $unit;
    }

    /**
     * One line of the quick order list (rowOf).
     *
     * @param  array<string, mixed>  $product  The article.
     * @param  int|float  $discount  The fixed discount (%) of the customer.
     * @param  (\Closure(string, int): (float|null))|null  $customerPrice  The customer's own unit price (of).
     * @return array<string, mixed>
     */
    private static function row(array $product, int|float $discount, ?\Closure $customerPrice = null): array
    {
        $code = JsValue::string($product['code'] ?? null);
        $priceAt = static fn (int|float $quantity): float => ($customerPrice !== null ? $customerPrice($code, max(1, (int) $quantity)) : null) ?? self::priceAt($product, $quantity, $discount);
        $minimum = $product['minimum'] ?? null;
        $minimumNumber = self::number($minimum);
        $packSize = self::number($product['packSize'] ?? null);
        $values = $product['values'] ?? null;
        $meta = '';
        if (JsValue::truthy($values) && (is_array($values) || is_object($values))) {
            $meta = implode(' | ', array_map(static fn (string|int $name, mixed $value): string => $name.': '.JsValue::string($value), array_keys((array) $values), array_values((array) $values)));
        }
        $terms = [];
        if ($packSize > 1) {
            $terms[] = 'per '.JsValue::string($product['packSize']);
        }
        if ($minimumNumber > 1) {
            $terms[] = 'min. '.JsValue::string($minimum);
        }
        $categoryName = $product['categoryName'] ?? null;

        return [
            'code' => $product['code'] ?? null,
            'name' => $product['name'] ?? null,
            'meta' => $meta,
            'search' => JsValue::lower(JsValue::string($product['code'] ?? null).' '.JsValue::string($product['name'] ?? null).' '.(JsValue::truthy($categoryName) ? JsValue::string($categoryName) : '')),
            'category' => $product['categorySlug'] ?? null,
            'price' => $priceAt($minimumNumber),
            'unit' => $product['unit'] ?? null,
            'tiers' => array_values(array_map(
                static fn (array $tier): array => ['minQty' => $tier['minQty'], 'price' => $priceAt($tier['minQty'])],
                array_filter(self::tiers($product), static fn (array $tier): bool => $tier['minQty'] > $minimumNumber),
            )),
            'terms' => implode(', ', $terms),
            'inStock' => JsValue::truthy($product['inStock'] ?? null),
            'packSize' => $product['packSize'] ?? null,
            'minimum' => $minimum,
        ];
    }

    /**
     * The tiers of an article as numbers.
     *
     * @param  array<string, mixed>  $product  The article.
     * @return list<array{minQty: int|float, discountPct: int|float}>
     */
    private static function tiers(array $product): array
    {
        $tiers = [];
        foreach (is_array($product['tiers'] ?? null) ? $product['tiers'] : [] as $tier) {
            if (is_array($tier)) {
                $tiers[] = ['minQty' => self::numeric($tier['minQty'] ?? null), 'discountPct' => self::numeric($tier['discountPct'] ?? null)];
            }
        }

        return $tiers;
    }

    /** A number as it is, anything else 0 (Number(value) || 0 for the values the catalogue carries). */
    private static function numeric(mixed $value): int|float
    {
        return is_int($value) || is_float($value) ? $value : self::number($value);
    }

    /** Number(value) || 0. */
    private static function number(mixed $value): float
    {
        return match (true) {
            is_int($value), is_float($value) => (float) $value,
            is_string($value) && is_numeric(trim($value)) => (float) trim($value),
            default => 0.0,
        };
    }

    /** The order date as dd-mm-yyyy: String(createdAt).slice(0, 10).split('-').reverse().join('-'). */
    private static function date(?string $createdAt): string
    {
        return implode('-', array_reverse(explode('-', substr($createdAt ?? 'null', 0, 10))));
    }
}
