<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Webshop\Checkout\ShippingQuote;

/**
 * Product cards of the shop page models (Melding: TAK-0183): a port of pickItem, cardModelOf and listCardOf in
 * hub/backend/src/webshop/storefront-vue-model.js, with the stock line of a card (stockLabelOf in storefront-pages.js,
 * displayOf in stock-display.js) and the GA4 item of a card (itemOfProduct in shop-analytics.js).
 *
 * @phpstan-import-type Flags from ShopPageState
 */
final class ShopCards
{
    /** The fields of a catalogue product or subartikel that a card or the page reads, in this order. */
    private const array ITEM_FIELDS = ['code', 'name', 'label', 'meta', 'slug', 'unit', 'image', 'inStock', 'priceIncl', 'priceExcl', 'priceBusiness', 'priceBusinessIncl', 'vatRate', 'promo', 'itemId', 'categoryName', 'categorySlug', 'attributeName'];

    /** Behind the stock line of an article that is phased out (Melding: TAK-0589). */
    public const string ENDING = ' · Uitlopend';

    /** Item fields only a business customer may see. */
    private const array BUSINESS_FIELDS = ['priceBusiness', 'priceBusinessIncl'];

    /**
     * The fields of a catalogue item the page uses, with its stock line (pickItem); subartikelen one level deep.
     *
     * @param  array<string, mixed>  $item  A product or subartikel of the catalogue.
     * @return array<string, mixed>
     */
    public static function pickItem(array $item, bool $business): array
    {
        $picked = [];
        foreach (self::ITEM_FIELDS as $field) {
            if (! $business && in_array($field, self::BUSINESS_FIELDS, true)) {
                continue;
            }
            if (array_key_exists($field, $item)) {
                $picked[$field] = $item[$field];
            }
        }
        if (array_key_exists('inStock', $item)) {
            $picked['stockLabel'] = self::stockLabel($item);
        }
        if (array_key_exists('subItems', $item) && is_array($item['subItems'])) {
            $picked['subItems'] = array_map(static fn (array $subItem): array => self::pickItem($subItem, $business), ShopKnowledge::listOf($item['subItems']));
        }

        return $picked;
    }

    /**
     * A product as a card with, when the shop measures, the GA4 item of its preselected subartikel (cardModelOf).
     *
     * @param  array<string, mixed>  $entry  A product of the catalogue.
     * @param  Flags  $shop  The shop flags of this visitor.
     * @return array<string, mixed>
     */
    public static function card(array $entry, array $shop): array
    {
        $subItems = self::subItems($entry);
        $selected = $entry;
        if ($subItems !== []) {
            $selected = $subItems[0];
            foreach ($subItems as $subItem) {
                if (JsValue::truthy($subItem['inStock'] ?? null)) {
                    $selected = $subItem;
                    break;
                }
            }
        }
        $item = self::analyticsItem(
            ['code' => $selected['code'] ?? null, 'name' => $entry['name'] ?? null, 'categoryName' => $entry['categoryName'] ?? null],
            self::analyticsPrice($shop, $selected),
            ['subItem' => $subItems !== [] ? ($selected['label'] ?? null) : ''],
        );

        return [...self::pickItem($entry, $shop['business']), 'analyticsItem' => ShopPageState::sendsEvents($shop) ? JsValue::stringify((object) $item) : ''];
    }

    /**
     * A product card in a list (listCardOf); the packagings of the card come with the list pages.
     *
     * @param  array<string, mixed>  $entry  A product of the catalogue.
     * @param  Flags  $shop  The shop flags of this visitor.
     * @param  list<array<string, mixed>>  $packagings  The packagings this visitor may choose for the product.
     * @return array<string, mixed>
     */
    public static function listCard(array $entry, array $shop, array $packagings = []): array
    {
        $card = self::card($entry, $shop);
        if (JsValue::truthy($entry['variantCode'] ?? null)) {
            // A subartikel with an active specification filter: a card of its own that links to ?v=<code> (Melding: TAK-0340).
            $card['variantCode'] = $entry['variantCode'];
        }
        if ($packagings === []) {
            return $card;
        }
        $card['packagings'] = array_map(static fn (array $packaging): array => [
            'packCode' => $packaging['packCode'] ?? null, 'cartCode' => $packaging['cartCode'] ?? null, 'name' => $packaging['name'] ?? null, 'factor' => $packaging['factor'] ?? null, 'price' => $packaging['price'] ?? null,
            'inStock' => JsValue::truthy($packaging['inStock'] ?? null), 'staffOnly' => JsValue::truthy($packaging['staffOnly'] ?? null),
            // The chosen packaging keeps the label of its article (Melding: TAK-0589).
            ...(($entry['stockDisplay'] ?? null) === ArticleDirectory::PHASE_OUT ? ['stockLabel' => self::stockText(JsValue::truthy($packaging['inStock'] ?? null)).self::ENDING] : []),
            'note' => ShopPrices::packNote($packaging['unitPrice'] ?? null, $packaging['price'] ?? null, $packaging['factor'] ?? null, $entry['unit'] ?? null),
        ], $packagings);

        return $card;
    }

    /**
     * The stock line of a card: the own display of the article, otherwise the automatic text (stockLabelOf).
     *
     * @param  array<string, mixed>  $item  A product or subartikel.
     * @return array{text: string, state: string}
     */
    public static function stockLabel(array $item): array
    {
        $quantity = array_key_exists('stockQty', $item) ? $item['stockQty'] : null;
        $own = self::display($item['stockDisplay'] ?? null, $item['stockDisplayDays'] ?? null, $quantity, $item['stockDisplayDaysMin'] ?? null);
        if ($own !== null) {
            return ['text' => $own['text'], 'state' => $own['available'] ? 'in' : 'out'];
        }
        $inStock = JsValue::truthy($item['inStock'] ?? null);

        return ['text' => self::stockText($inStock, $quantity), 'state' => $inStock ? 'in' : 'out'];
    }

    /**
     * The own stock display of an article (displayOf in stock-display.js), null for automatic. `$daysMin` is the lower bound
     * when the lead time is a range (Melding: TAK-0633).
     *
     * @return array{text: string, available: bool, ownLead: bool}|null
     */
    public static function display(mixed $status, mixed $days, mixed $quantity, mixed $daysMin = null): ?array
    {
        return match ($status) {
            'voorraad' => ['text' => 'Op voorraad', 'available' => true, 'ownLead' => false],
            'aantal' => ['text' => self::atLeastOne($quantity) ? JsValue::string($quantity).' op voorraad' : 'Op voorraad', 'available' => true, 'ownLead' => false],
            'nalevering' => ['text' => is_numeric($days) ? ShippingQuote::leadSentence(['min' => is_numeric($daysMin) ? (int) $daysMin : (int) $days, 'max' => (int) $days]) : 'In nalevering', 'available' => true, 'ownLead' => true],
            // Phased out (Melding: TAK-0589): what is left is all there is, so the quantity and the label stand there and no delivery time.
            'uitlopend' => ['text' => self::stockText(self::atLeastOne($quantity), $quantity).self::ENDING, 'available' => self::atLeastOne($quantity), 'ownLead' => true],
            'niet_leverbaar' => ['text' => 'Niet leverbaar', 'available' => false, 'ownLead' => true],
            'samengesteld' => ['text' => 'Wordt samengesteld', 'available' => true, 'ownLead' => true],
            default => null,
        };
    }

    /**
     * The price for analytics (analyticsPriceOf): the business price for a business customer, otherwise incl. VAT.
     *
     * @param  Flags  $shop  The shop flags of this visitor.
     * @param  array<string, mixed>  $item  A product or subartikel.
     */
    public static function analyticsPrice(array $shop, array $item): mixed
    {
        return $shop['business'] ? ($item['priceBusiness'] ?? null) : ($item['priceIncl'] ?? null);
    }

    /**
     * A catalogue item as GA4 item (itemOfProduct/itemOf in shop-analytics.js); empty fields are left out.
     *
     * @param  array<string, mixed>  $product  code, name, categoryName.
     * @param  mixed  $price  The price (null = none).
     * @param  array<string, mixed>  $extra  subItem, listName, index, quantity.
     * @return array<string, mixed>
     */
    public static function analyticsItem(array $product, mixed $price, array $extra = []): array
    {
        $item = ['item_id' => JsValue::slice(JsValue::text($product['code'] ?? null), 100), 'item_name' => JsValue::slice(JsValue::text($product['name'] ?? null), 100)];
        if (JsValue::truthy($product['categoryName'] ?? null)) {
            $item['item_category'] = JsValue::slice(JsValue::string($product['categoryName']), 100);
        }
        if (JsValue::truthy($extra['subItem'] ?? null)) {
            $item['item_variant'] = JsValue::slice(JsValue::string($extra['subItem']), 100);
        }
        if ($price !== null) {
            $item['price'] = JsValue::money($price);
        }
        if (array_key_exists('quantity', $extra)) {
            $quantity = is_numeric($extra['quantity']) ? (int) floor((float) $extra['quantity']) : 0;
            $item['quantity'] = max(1, $quantity !== 0 ? $quantity : 1);
        }
        if (JsValue::truthy($extra['listName'] ?? null)) {
            $item['item_list_name'] = JsValue::slice(JsValue::string($extra['listName']), 100);
        }
        if (array_key_exists('index', $extra)) {
            $item['index'] = max(0, is_numeric($extra['index']) ? (int) floor((float) $extra['index']) : 0);
        }

        return $item;
    }

    /**
     * The subartikelen of a product.
     *
     * @param  array<string, mixed>  $entry
     * @return list<array<string, mixed>>
     */
    public static function subItems(array $entry): array
    {
        return ShopKnowledge::listOf($entry['subItems'] ?? null);
    }

    /** The automatic stock text (stockText in storefront-pages.js). */
    public static function stockText(bool $inStock, mixed $quantity = null): string
    {
        if (! $inStock) {
            return 'Niet op voorraad';
        }

        return self::atLeastOne($quantity) ? JsValue::string($quantity).' op voorraad' : 'Op voorraad';
    }

    /** quantity !== null && quantity >= 1. */
    private static function atLeastOne(mixed $quantity): bool
    {
        return (is_int($quantity) || is_float($quantity)) && $quantity >= 1;
    }
}
