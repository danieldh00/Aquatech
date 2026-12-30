<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Webshop\CartPrices;
use App\Domains\Webshop\Checkout\CheckoutCarts;
use App\Domains\Webshop\Checkout\ShippingQuote;
use App\Domains\Webshop\Content\ContentSanitizer;
use App\Domains\Webshop\ShippingSettings;

/**
 * The view model of the cart page /winkelwagen/ (Melding: TAK-0183): a port of cartHandler in
 * hub/backend/src/webshop/storefront.js (API mode) and cartPageModel in storefront-vue-cart-model.js. The lines as the
 * price API gave them (CartPrices, mapped as api-web-orders.js lineFromApi), prices incl. or excl. VAT per the visitor's
 * choice, the notices of the address (planner, reorder, project list, quote request, full cart), the totals, the
 * shipping hint for the first delivery country, the payment note and which actions the visitor gets.
 *
 * @phpstan-import-type Priced from CartPrices
 * @phpstan-import-type Shipping from ShippingSettings
 * @phpstan-import-type Option from ShippingQuote
 * @phpstan-import-type Input from CmsPageModel
 *
 * @phpstan-type Extras array{paymentOptions: list<string>, quoteRequest: bool, projectList: bool, continuePath: string}
 * @phpstan-type Line array{code: string, name: string, qty: int, available: int, unitExcl: float, unitIncl: float, lineTotal: float, lineExcl: float|null, enough: bool, discountPct: float, discountSource: string, packProblem: string}
 */
final class CartPageModel
{
    /** GA4: at most this many items in one event (MAX_EVENT_ITEMS in shop-analytics.js). */
    private const int MAX_EVENT_ITEMS = 50;

    /** What the shop API's unlimited stock is shown as (UNLIMITED in api-web-orders.js). */
    private const int UNLIMITED = 9999;

    /** How a discount on a cart line is called, per source (DISCOUNT_LABELS in storefront-order-pages.js). */
    private const array DISCOUNT_LABELS = ['staffel' => 'staffelkorting', 'klant' => 'groothandelskorting', 'categorie' => 'categoriekorting', 'actie' => 'actiekorting'];

    /** The fixed notices of a failed quote request (QUOTE_ERRORS in storefront-order-pages.js). */
    private const array QUOTE_ERRORS = [
        'niet' => 'Een offerte aanvragen kan niet bij deze winkelwagen. Controleer of alles te bestellen is en of het bedrag hoog genoeg is.',
        'limiet' => 'Je hebt vandaag al veel offertes aangevraagd. Probeer het morgen opnieuw of neem contact met ons op.',
        'fout' => 'Je offerteaanvraag is niet gelukt. Probeer het later opnieuw of neem contact met ons op.',
    ];

    /** The notices of the project lists (NOTICES in storefront-project-list-pages.js): class and text. */
    private const array PROJECT_LIST_NOTICES = [
        'opgeslagen' => ['form-info', 'Je projectlijst is opgeslagen.'],
        'verwijderd' => ['form-info', 'De projectlijst is verwijderd.'],
        'limiet' => ['form-error', 'Je hebt het maximum aantal projectlijsten bereikt. Verwijder eerst een lijst.'],
        'ongeldig' => ['form-error', 'Geef de lijst een naam (maximaal 120 tekens).'],
        'leeg' => ['form-error', 'Je winkelwagen is leeg.'],
        'fout' => ['form-error', 'Dat is niet gelukt. Probeer het later opnieuw.'],
        'toegevoegd' => ['form-info', 'De artikelen staan in je winkelwagen. Controleer de aantallen en prijzen.'],
    ];

    /** The notice of a cart that could not take a change (cartHandler, ?vol=1). */
    private const string FULL = 'Je winkelwagen is vol: deze wijziging paste er niet meer bij. Plaats eerst deze bestelling en bestel de rest daarna.';

    /**
     * The model.
     *
     * @param  Priced  $priced  The cart priced for this visitor.
     * @param  Shipping  $shipping  The shipping settings.
     * @param  array<int|string, mixed>  $query  The query of the address (ShopQuery::parse).
     * @param  Input  $input  The page inputs.
     * @param  Extras  $extras  What the visitor may do: payment methods, quote request, project lists, and the last list page.
     * @return array<string, mixed>
     */
    public static function of(array $priced, array $shipping, array $query, array $input, array $extras): array
    {
        $shop = $input['shop'];
        $cart = $priced['cart'];
        $lines = self::lines($priced);
        $empty = $lines === [] && $cart['missing'] === [];
        $business = $cart['totals']['prices_excl'];
        $fromPlan = array_key_exists('plan', $query) ? ['added' => self::count($query['plan']), 'notOrderable' => self::codes($query['niet'] ?? null), 'otherUnit' => self::codes($query['eenheid'] ?? null)] : null;
        $total = $cart['totals']['incl_cents'] / 100;
        $events = '';
        if (ShopPageState::sendsEvents($shop)) {
            $items = $empty ? [] : array_map(static fn (array $line): array => ShopCards::analyticsItem(['code' => $line['code'], 'name' => $line['name']], $business ? $line['unitExcl'] : $line['unitIncl'], ['quantity' => $line['qty']]), $lines);
            $list = [];
            if ($fromPlan !== null && ($fromPlan['added'] ?? 0) > 0) {
                $list[] = ['name' => 'planner_to_cart', 'params' => ['item_count' => $fromPlan['added']]];
            }
            if ($items !== []) {
                $list[] = ['name' => 'view_cart', 'params' => ['currency' => 'EUR', 'value' => JsValue::money($total), 'items' => array_slice($items, 0, self::MAX_EVENT_ITEMS)]];
            }
            $events = $list === [] ? '' : JsValue::stringify($list);
        }
        $base = [
            'layout' => ShopLayout::layout($input['content'], $shop, $input['groups'], $input['plannerOn'], $input['version'], $input['today']),
            'head' => [...ShopLayout::head($shop, ['title' => "Winkelwagen \u{2013} ".ShopLayout::SHOP_NAME, 'description' => 'Je winkelwagen bij '.ShopLayout::SHOP_NAME.'.', 'canonicalPath' => null, 'ogImage' => '', 'ogType' => 'website', 'jsonLd' => []], $input['version']), 'events' => $events],
            'canonical' => false,
            'root' => '../',
            'scripts' => ['subItems' => false, 'productCards' => false, 'extra' => $empty ? '' : 'winkelwagen.js'],
        ];
        if ($empty) {
            // Nothing could be added (Melding: TAK-0533): the empty cart says which articles.
            $notices = self::notices($query, [], []);
            $named = data_get($notices, 'reordered.notOrderable', []) !== [] || ($notices['leftOut'] ?? []) !== [];

            return self::finished([...$base, 'page' => ['kind' => 'cart', 'empty' => true, 'plan' => $fromPlan, 'continuePath' => $extras['continuePath'], ...($named ? ['notices' => $notices] : [])]]);
        }
        $showExcl = $shop['exclVat'];
        $hint = $lines === [] ? null : self::shippingHint($priced, $shipping);
        $subtotal = 0;
        $byRate = [];
        foreach ($cart['totals']['by_rate'] as $row) {
            $subtotal += $row['excl_cents'] / 100;
            $byRate[] = ['rate' => $row['rate'], 'excl' => $row['excl_cents'] / 100, 'vat' => $row['vat_cents'] / 100, 'incl' => $row['incl_cents'] / 100];
        }
        $online = in_array('online', $extras['paymentOptions'], true);

        return self::finished([
            ...$base,
            'page' => [
                'kind' => 'cart',
                'empty' => false,
                'plan' => $fromPlan,
                'notices' => self::notices($query, $cart['missing'], array_column($lines, 'name', 'code')),
                'suffix' => $showExcl ? ' excl. btw' : ($business ? ' incl. btw' : ''),
                'rows' => array_map(static fn (array $line): array => self::row($line, $showExcl), $lines),
                'totals' => ['business' => $business, 'subtotal' => $subtotal, 'byRate' => $byRate, 'total' => $total],
                'shipping' => self::shippingBlock($hint),
                'note' => ['business' => $business, 'showExcl' => $showExcl, 'payment' => self::paymentNote($extras['paymentOptions'])],
                'continuePath' => $extras['continuePath'],
                'projectList' => $extras['projectList'],
                'quote' => $extras['quoteRequest'] ? ($extras['projectList'] ? 'link' : 'form') : '',
                'canCheckout' => $cart['ok'],
                'trust' => [
                    'leadText' => $hint === null ? '' : mb_strtoupper(mb_substr($hint['leadText'], 0, 1)).mb_substr($hint['leadText'], 1),
                    'freeFrom' => $hint === null ? 0 : $hint['freeFrom'],
                    'business' => $business,
                    'online' => $online,
                ],
            ],
        ]);
    }

    /**
     * The model with whole amounts as whole numbers, as JSON from JavaScript writes them.
     *
     * @param  array<string, mixed>  $model
     * @return array<string, mixed>
     */
    private static function finished(array $model): array
    {
        /** @var array<string, mixed> $whole */
        $whole = JsValue::whole($model);

        return $whole;
    }

    /**
     * The path of the last list page the visitor saw (lastListPath in storefront-cart.js): `categorie/<slug>/` or
     * `groep/<slug>/`, empty when nothing (valid) is remembered.
     *
     * @param  string|null  $cookie  The value of the cookie aquatech_laatste_lijst.
     */
    public static function lastListPath(?string $cookie): string
    {
        if ($cookie === null || $cookie === '' || strlen($cookie) > 200) {
            return '';
        }
        // Buffer.from(raw, 'base64url') skips characters outside the alphabet; JSON.parse fails on what is not JSON.
        $bytes = base64_decode(strtr((string) preg_replace('/[^A-Za-z0-9\-_+\/]/', '', $cookie), '-_', '+/'));
        $decoded = json_decode(mb_convert_encoding($bytes, 'UTF-8', 'UTF-8'), true);
        if (! is_array($decoded) || ! array_is_list($decoded)) {
            return '';
        }
        $kind = $decoded[0] ?? null;
        $value = $decoded[1] ?? null;
        if (! in_array($kind, ['categorie', 'groep'], true) || ! is_string($value) || $value === '' || JsValue::length($value) > 80) {
            return '';
        }

        return preg_match(ContentSanitizer::CATEGORY_SLUG, $value) === 1 ? "{$kind}/{$value}/" : '';
    }

    /**
     * The priced lines in the shape of the old storefront (lineFromApi): euros, unlimited stock as 9999, the discount
     * and pack problem only for a wholesale line.
     *
     * @param  Priced  $priced
     * @return list<Line>
     */
    private static function lines(array $priced): array
    {
        $business = $priced['cart']['totals']['prices_excl'];

        return array_map(static fn (array $line): array => [
            'code' => $line['code'],
            'name' => $line['name'],
            'qty' => $line['qty'],
            'available' => $line['available'] ?? self::UNLIMITED,
            'unitExcl' => $line['unit_excl_cents'] / 100,
            'unitIncl' => $line['unit_incl_cents'] / 100,
            'lineTotal' => $line['line_incl_cents'] / 100,
            'lineExcl' => $business ? $line['line_excl_cents'] / 100 : null,
            'enough' => $line['enough'],
            'discountPct' => $line['wholesale'] !== null ? $line['discount_bp'] / 100 : 0.0,
            'discountSource' => $line['wholesale'] !== null ? ($line['discount_source'] ?? '') : '',
            'packProblem' => $line['wholesale']['problem'] ?? '',
        ], $priced['cart']['lines']);
    }

    /**
     * One row of the cart table (rowsOf in storefront-vue-cart-model.js).
     *
     * @param  Line  $line
     * @return array<string, mixed>
     */
    private static function row(array $line, bool $showExcl): array
    {
        $stockNote = '';
        if (! $line['enough']) {
            $stockNote = $line['available'] > 0 ? 'Nog maar '.$line['available'].' beschikbaar' : 'Niet meer op voorraad';
        }

        return [
            'code' => $line['code'],
            'name' => $line['name'],
            'problem' => ! ($line['enough'] && $line['packProblem'] === ''),
            'stockNote' => $stockNote,
            'packProblem' => $line['packProblem'],
            'unit' => $showExcl ? $line['unitExcl'] : $line['unitIncl'],
            'discount' => $line['discountPct'] > 0 ? ['pct' => JsValue::numberString($line['discountPct']), 'label' => self::DISCOUNT_LABELS[$line['discountSource']] ?? 'groothandelskorting'] : null,
            'qty' => $line['qty'],
            'total' => $showExcl ? ($line['lineExcl'] ?? JsValue::round($line['unitExcl'] * $line['qty'] * 100) / 100) : $line['lineTotal'],
        ];
    }

    /**
     * The notices above the cart table, in the order of the old page (noticesOf).
     *
     * @param  array<int|string, mixed>  $query  The query of the address.
     * @param  list<string>  $missing  The codes that are no longer for sale.
     * @param  array<int|string, string>  $names  The name per code in the cart.
     * @return array<string, mixed>
     */
    private static function notices(array $query, array $missing, array $names): array
    {
        $listNotice = self::PROJECT_LIST_NOTICES[self::text($query['projectlijst'] ?? null)] ?? null;
        $quote = $query['offerte'] ?? null;
        // Only what is in the cart is named, so the codes need no filter (which would drop the @ of a packaging and the /).
        $short = array_values(array_intersect_key($names, array_flip(explode(',', self::text($query['tekort'] ?? null)))));

        return [
            'reordered' => array_key_exists('opnieuw', $query) ? ['added' => self::count($query['opnieuw']), 'notOrderable' => self::codes($query['niet'] ?? null)] : null,
            'projectList' => $listNotice === null ? null : ['kind' => $listNotice[0], 'text' => $listNotice[1]],
            'quoteSent' => $quote === 'ja',
            'quoteError' => is_string($quote) ? (self::QUOTE_ERRORS[$quote] ?? '') : '',
            'full' => ($query['vol'] ?? null) === '1' ? self::FULL : '',
            'missing' => $missing,
            // After "Alles in winkelwagen" with an article that cannot be delivered; not in the model of an ordinary visit.
            ...(array_key_exists('zonder', $query) ? ['leftOut' => self::codes($query['zonder'])] : []),
            // After a refused order (Melding: TAK-0420); not in the model of an ordinary visit.
            ...($short === [] ? [] : ['short' => $short]),
        ];
    }

    /**
     * What the cart can say about shipping beforehand (shippingHint in storefront-order-pages.js): the first delivery
     * method that is possible for the first delivery country, its cost, what is missing for free delivery, the lead time.
     *
     * @param  Priced  $priced
     * @param  Shipping  $shipping
     * @return array{label: string, price: float, free: bool, freeFrom: float, remaining: float, leadText: string, excl: bool, countryName: string}|null
     */
    private static function shippingHint(array $priced, array $shipping): ?array
    {
        $cart = CheckoutCarts::fromPriced($priced);
        $countries = ShippingQuote::countries($shipping);
        $first = $countries[0] ?? ['code' => 'NL', 'name' => 'Nederland'];
        $option = null;
        foreach (ShippingQuote::quote($cart, $shipping, $first['code'])['options'] as $candidate) {
            if ($candidate['available'] && $candidate['method'] !== 'ophalen') {
                $option = $candidate;
                break;
            }
        }
        if ($option === null) {
            return null;
        }
        $excl = $cart['prices_excl'];
        $price = $excl ? JsValue::round(($option['price'] / (1 + ShippingQuote::VAT_RATE / 100)) * 100) / 100 : $option['price'];
        $remaining = $option['free_from'] > 0 && ! $option['free'] ? max(0, JsValue::round(($option['free_from'] - $cart['total']) * 100) / 100) : 0;

        return ['label' => $option['label'], 'price' => $price, 'free' => $option['free'], 'freeFrom' => $option['free_from'], 'remaining' => (float) $remaining, 'leadText' => self::leadPhrase($option), 'excl' => $excl, 'countryName' => $first['name']];
    }

    /**
     * The lead time as a phrase (leadPhrase in storefront-order-pages.js).
     *
     * @param  Option  $option
     */
    private static function leadPhrase(array $option): string
    {
        if ($option['lead'] === null) {
            return 'levertijd op aanvraag';
        }

        return $option['lead']['max'] === 0 ? 'direct' : 'levertijd ca. '.$option['lead_text'];
    }

    /**
     * The shipping block (shippingOf in storefront-vue-cart-model.js).
     *
     * @param  array{label: string, price: float, free: bool, freeFrom: float, remaining: float, leadText: string, excl: bool, countryName: string}|null  $hint
     * @return array<string, mixed>|null
     */
    private static function shippingBlock(?array $hint): ?array
    {
        if ($hint === null) {
            return null;
        }
        if ($hint['remaining'] > 0 && $hint['freeFrom'] > 0) {
            $value = JsValue::round(max(0, min($hint['freeFrom'], $hint['freeFrom'] - $hint['remaining'])) * 100) / 100;
            $bar = ['kind' => 'remaining', 'remaining' => $hint['remaining'], 'max' => $hint['freeFrom'], 'value' => $value];
        } else {
            $bar = $hint['free'] && $hint['freeFrom'] > 0 ? ['kind' => 'free'] : ['kind' => 'none'];
        }

        return ['countryName' => $hint['countryName'], 'label' => $hint['label'], 'free' => $hint['free'], 'price' => $hint['price'], 'excl' => $hint['excl'], 'leadText' => $hint['leadText'], 'bar' => $bar];
    }

    /**
     * The sentence about the payment methods (paymentNote in storefront-order-pages.js).
     *
     * @param  list<string>  $options  'online' and/or 'rekening'.
     */
    private static function paymentNote(array $options): string
    {
        $online = in_array('online', $options, true);
        $invoice = in_array('rekening', $options, true);
        if ($online && $invoice) {
            return 'Betalen kan online (iDEAL en andere methodes) of op rekening.';
        }
        if ($online) {
            return 'Betalen kan online met iDEAL of een andere betaalmethode.';
        }

        return $invoice ? 'Betalen kan op rekening.' : '';
    }

    /**
     * Math.max(0, Math.floor(Number(value)) || 0) of a query value: a count from the address. Infinity is null, as
     * JSON.stringify wrote it.
     */
    private static function count(mixed $value): int|float|null
    {
        $number = $value instanceof \stdClass ? NAN : JsValue::number(self::string($value));
        $floored = floor($number);
        if (is_nan($floored) || $floored == 0 || $floored < 0) {
            return 0;
        }
        if (is_infinite($floored)) {
            return null;
        }

        return abs($floored) < 1e15 ? (int) $floored : $floored;
    }

    /**
     * The article codes in a query value (codesOf in cartHandler): only safe characters, at most 60 of 60 characters.
     *
     * @return list<string>
     */
    private static function codes(mixed $value): array
    {
        $codes = [];
        foreach (explode(',', self::text($value)) as $part) {
            $code = substr(trim((string) preg_replace('/[^A-Za-z0-9._\- ]/', '', $part), ' '), 0, 60);
            // .trim() after the filter removes only spaces; the filter left no other white space.
            if ($code !== '') {
                $codes[] = $code;
            }
        }

        return array_slice($codes, 0, 60);
    }

    /** String(value || '') of a query value: a string, a list joined with commas, an object as [object Object]. */
    private static function text(mixed $value): string
    {
        if ($value instanceof \stdClass) {
            return '[object Object]';
        }

        return JsValue::truthy($value) ? self::string($value) : '';
    }

    /** String(value) of a query value. */
    private static function string(mixed $value): string
    {
        if ($value instanceof \stdClass) {
            return '[object Object]';
        }
        if (is_array($value)) {
            return implode(',', array_map(self::string(...), $value));
        }

        return JsValue::string($value);
    }
}
