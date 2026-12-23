<?php

namespace App\Domains\Webshop\Checkout;

/**
 * What the checkout page shows of money (Melding: TAK-0181): the chosen country and shipping method, the price and
 * lead time of every option, the totals per option for the browser to switch between, and the summary with the total
 * the visitor confirms. Worked out here (ShippingQuote, CheckoutTotals) and put over the page's view model, so the
 * amount on the page is the amount the order check compares with. The texts and formatting are those of the old
 * storefront (storefront-vue-order-model.js checkoutModel and shippingOf, storefront-order-pages.js summaryAttributes,
 * shippingCaption, totalCaption, vatNoteText, leadPhrase; storefront.js checkoutChoice). A re-render after a form
 * also gets the filled-in values, the error and the order key back.
 *
 * @phpstan-import-type CheckoutCart from CheckoutCarts
 * @phpstan-import-type Quote from ShippingQuote
 * @phpstan-import-type Option from ShippingQuote
 * @phpstan-import-type Summary from CheckoutTotals
 * @phpstan-import-type Shipping from \App\Domains\Webshop\ShippingSettings
 *
 * @phpstan-type Choice array{quote: Quote, country: string, method: string, summary: Summary|null, summaries: array<string, Summary>}
 */
final class CheckoutView
{
    /** An order key as the form carries it (a uuid). */
    public const string ORDER_KEY = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    /**
     * The delivery country a checkout is drawn for: the asked one when the shop delivers there, else the first one.
     *
     * @param  Shipping  $config  The shipping settings.
     * @param  array<string, string>  $input  The form or query: country (or land).
     */
    public static function country(array $config, array $input): string
    {
        $asked = strtoupper(($input['country'] ?? '') !== '' ? $input['country'] : ($input['land'] ?? ''));
        $codes = array_column(ShippingQuote::countries($config), 'code');

        return in_array($asked, $codes, true) ? $asked : ($codes[0] ?? 'NL');
    }

    /**
     * The country, method and totals of a checkout.
     *
     * @param  CheckoutCart  $cart  The priced cart.
     * @param  Shipping  $config  The shipping settings.
     * @param  array<string, string>  $input  The form or query: country (or land), shippingMethod, vatNumber.
     * @param  string  $approvedVatNumber  The approved VAT number of a business account, else ''.
     * @return Choice
     */
    public static function choice(array $cart, array $config, array $input, string $approvedVatNumber): array
    {
        $country = self::country($config, $input);
        $quote = ShippingQuote::quote($cart, $config, $country);
        $method = ShippingQuote::defaultMethod($quote['options'], $input['shippingMethod'] ?? '');
        $vatNumber = CheckoutTotals::normalizeVat($input['vatNumber'] ?? '');
        $summaries = [];
        foreach ($quote['options'] as $option) {
            if ($option['available']) {
                $summaries[$option['method']] = CheckoutTotals::of($cart, $option, $cart['prices_excl'], $country, $vatNumber, $approvedVatNumber);
            }
        }

        return ['quote' => $quote, 'country' => $country, 'method' => $method, 'summary' => $summaries[$method] ?? null, 'summaries' => $summaries];
    }

    /**
     * Puts the money of this checkout over the page's view model. Only a checkout form is changed (not the login wall).
     *
     * @param  array<mixed>  $model  The view model.
     * @param  CheckoutCart  $cart  The priced cart.
     * @param  Choice  $choice  The country, method and totals.
     * @param  list<string>  $paymentOptions  The payment methods this visitor may choose.
     * @param  array{values: array<string, string>, error: string, analytics: bool}|null  $form  On a re-render: the filled-in values, the error and whether the page measures.
     * @param  string  $paymentNote  Why ordering on account or paying is not possible now, else ''.
     * @return array<mixed> The view model.
     */
    public static function apply(array $model, array $cart, array $choice, array $paymentOptions, ?array $form = null, string $paymentNote = ''): array
    {
        $page = is_array($model['page'] ?? null) ? $model['page'] : [];
        if (($page['kind'] ?? null) !== 'checkout') {
            return $model;
        }
        $business = $cart['prices_excl'];
        $summary = $choice['summary'];
        $chosen = null;
        foreach ($choice['quote']['options'] as $option) {
            if ($option['method'] === $choice['method'] && $option['available']) {
                $chosen = $option;
            }
        }
        $total = $summary !== null ? $summary['total'] : $cart['total'];
        $shown = $summary !== null ? ($business ? $summary['shipping']['price_excl'] : $summary['shipping']['price']) : 0.0;
        $countries = count($choice['quote']['countries']) > 1 ? array_map(static fn (array $entry): array => ['code' => $entry['code'], 'name' => $entry['name']], $choice['quote']['countries']) : null;
        $online = in_array('online', $paymentOptions, true);

        $page['expectedTotal'] = self::jsNumber($total);
        $page['shipping'] = [
            'countries' => $countries,
            'country' => $choice['country'],
            'options' => array_map(static fn (array $option): array => self::optionOf($option, $choice, $business), $choice['quote']['options']),
            'chosenNote' => $chosen !== null && $chosen['note'] !== '' ? $chosen['note'] : '',
        ];
        $summaryModel = is_array($page['summary'] ?? null) ? $page['summary'] : [];
        $trust = is_array($summaryModel['trust'] ?? null) ? $summaryModel['trust'] : [];
        $page['summary'] = [
            ...$summaryModel,
            'items' => array_map(static fn (array $line): array => ['text' => "{$line['qty']} × {$line['name']}", 'price' => ShippingQuote::formatPrice($business ? (float) $line['line_excl'] : $line['line_total'])], $summary !== null ? $summary['lines'] : $cart['lines']),
            'ship' => $chosen === null ? null : ['label' => self::shippingCaption($chosen['label'], $chosen['price'] > 0, $business), 'price' => $chosen['price'] > 0 ? ShippingQuote::formatPrice($shown) : 'Gratis'],
            'totalCaption' => self::totalCaption($business, $summary !== null && $summary['shifted']),
            'total' => ShippingQuote::formatPrice($total),
            'vatNote' => self::vatNote($business, $summary !== null && $summary['shifted'], $summary !== null && $summary['other_number']),
            'trust' => [...$trust, 'leadText' => $chosen !== null ? self::leadOf($chosen) : '', 'freeFrom' => 0, 'business' => $business, 'online' => $online],
        ];
        $page['payment'] = ['options' => $paymentOptions, 'selected' => $paymentOptions[0] ?? ''];
        if ($paymentNote !== '') {
            $page['payment']['note'] = $paymentNote;
        }
        $page['submit'] = count($paymentOptions) === 1 && $paymentOptions[0] === 'online' ? 'Bestellen en betalen' : 'Bestelling plaatsen';
        if ($form !== null) {
            $page = self::withValues($page, $form['values'], $paymentOptions, $countries);
            $page['error'] = $form['error'];
            if ($form['error'] !== '' && is_array($model['head'] ?? null) && ($model['head']['events'] ?? '') !== '' && $form['analytics']) {
                // After an error the form is shown again: no new start of the checkout, only the kind of error (never its text).
                $model['head']['events'] = (string) json_encode([['name' => 'checkout_error', 'params' => ['type' => self::errorType($form['error'])]]], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
        }
        $model['page'] = $page;

        return $model;
    }

    /**
     * The filled-in values on the form again, as the visitor sent them.
     *
     * @param  array<mixed>  $page
     * @param  array<string, string>  $values
     * @param  list<string>  $paymentOptions
     * @param  list<array{code: string, name: string}>|null  $countries
     * @return array<mixed>
     */
    private static function withValues(array $page, array $values, array $paymentOptions, ?array $countries): array
    {
        $text = static fn (string $key, mixed $fallback = ''): string => array_key_exists($key, $values) ? $values[$key] : (is_string($fallback) ? $fallback : '');
        foreach (['name', 'company', 'vatNumber', 'email', 'phone', 'note'] as $key) {
            $page[$key] = $text($key, $page[$key] ?? '');
        }
        $address = static fn (bool $delivery): array => [
            'postcode' => $text($delivery ? 'deliveryPostcode' : 'postcode'),
            'street' => $text($delivery ? 'deliveryStreet' : 'street'),
            'city' => $text($delivery ? 'deliveryCity' : 'city'),
            'manual' => ($values[$delivery ? 'deliveryAddressManual' : 'addressManual'] ?? '') === 'ja',
        ];
        $page['deliverySame'] = CheckoutFields::deliverySame($values);
        $page['billing'] = [...$address(false), 'countries' => $countries, 'country' => ($values['billingCountry'] ?? '') !== '' ? $values['billingCountry'] : 'NL'];
        $page['delivery'] = $address(true);
        if (is_array($page['dropship'] ?? null)) {
            $page['dropship'] = ['on' => ($values['dropshipping'] ?? '') === 'ja', 'proofEmail' => $text('dropshipProofEmail')];
        }
        $asked = $values['paymentMethod'] ?? '';
        $page['payment'] = [...(is_array($page['payment'] ?? null) ? $page['payment'] : []), 'options' => $paymentOptions, 'selected' => in_array($asked, $paymentOptions, true) ? $asked : ($paymentOptions[0] ?? '')];
        $page['terms'] = ($values['terms'] ?? '') === 'ja';
        if (($values['businessOrder'] ?? '') === 'ja') {
            $page['businessOrder'] = true;
        }
        if (preg_match(self::ORDER_KEY, $values['orderKey'] ?? '') === 1) {
            $page['orderKey'] = $values['orderKey'];
        }

        return $page;
    }

    /**
     * One shipping option of the form.
     *
     * @param  Option  $option
     * @param  Choice  $choice
     * @return array<string, mixed>
     */
    private static function optionOf(array $option, array $choice, bool $business): array
    {
        $summary = $choice['summaries'][$option['method']] ?? null;
        $display = $option['available'] && $business && $summary !== null ? $summary['shipping']['price_excl'] : $option['price'];
        $price = $option['free'] && $option['method'] !== 'ophalen' ? 'Gratis' : ($display > 0 ? ShippingQuote::formatPrice($display) : 'Gratis');

        return [
            'method' => $option['method'],
            'label' => $option['label'],
            'available' => $option['available'],
            'checked' => $option['method'] === $choice['method'],
            'price' => $option['available'] ? $price : 'Niet beschikbaar',
            'lead' => $option['available'] ? self::leadOf($option) : '',
            'reason' => ! $option['available'] ? $option['reason'] : '',
            'note' => $option['available'] ? $option['note'] : '',
            'data' => $summary === null ? (object) [] : [
                'data-ship-label' => self::shippingCaption($option['label'], $option['price'] > 0, $business),
                'data-ship-price' => $option['price'] > 0 ? ShippingQuote::formatPrice($business ? $summary['shipping']['price_excl'] : $summary['shipping']['price']) : 'Gratis',
                'data-total' => self::jsNumber($summary['total']),
                'data-total-text' => ShippingQuote::formatPrice($summary['total']),
                'data-total-caption' => self::totalCaption($business, $summary['shifted']),
                'data-note' => self::vatNote($business, $summary['shifted'], $summary['other_number']),
            ],
        ];
    }

    /**
     * The lead time of an option with a capital: "Levertijd ca. 1-2 dagen", "Direct" or "Levertijd op aanvraag".
     *
     * @param  Option  $option
     */
    private static function leadOf(array $option): string
    {
        $phrase = $option['lead'] === null ? 'levertijd op aanvraag' : ($option['lead']['max'] === 0 ? 'direct' : 'levertijd ca. '.$option['lead_text']);

        return mb_strtoupper(mb_substr($phrase, 0, 1)).mb_substr($phrase, 1);
    }

    /** The caption of a shipping cost: the label, with "(excl./incl. btw)" when something is charged. */
    private static function shippingCaption(string $label, bool $charged, bool $excl): string
    {
        return $charged ? $label.' ('.($excl ? 'excl.' : 'incl.').' btw)' : $label;
    }

    /** The caption of the total. */
    private static function totalCaption(bool $business, bool $shifted): string
    {
        return $business && $shifted ? 'Totaal (btw verlegd)' : 'Totaal incl. btw';
    }

    /** The VAT note under the total. */
    private static function vatNote(bool $business, bool $shifted, bool $otherNumber): string
    {
        if ($shifted) {
            return 'Btw verlegd: je bestelling wordt zonder btw gefactureerd (intracommunautaire levering).';
        }
        if ($business && $otherNumber) {
            return 'Dit btw-nummer is niet het goedgekeurde btw-nummer van je zakelijke account, dus de btw wordt niet verlegd. Neem contact met ons op om het btw-nummer van je account te laten wijzigen.';
        }

        return $business ? 'Prijzen excl. btw; de btw komt er bij het afrekenen bovenop. Bij levering buiten Nederland wordt de btw verlegd met het btw-nummer van je zakelijke account.' : '';
    }

    /** The kind of a checkout error for the measurement, without its text (it can hold an address or a name). */
    private static function errorType(string $message): string
    {
        $text = mb_strtolower($message);

        return match (true) {
            preg_match('/voorraad|beschikbaar/u', $text) === 1 => 'stock',
            preg_match('/totaal|prijs.*gewijzigd|bedrag/u', $text) === 1 => 'total_changed',
            preg_match('/adres|postcode|huisnummer/u', $text) === 1 => 'address_not_found',
            str_contains($text, 'btw') => 'vat_invalid',
            str_contains($text, 'voorwaarden') => 'terms',
            default => 'other',
        };
    }

    /**
     * A number as JavaScript's String(number) writes it (12.5, 100, 0.1), the format the form's expectedTotal carries.
     */
    public static function jsNumber(float $value): string
    {
        if ($value === floor($value) && abs($value) < 1e15) {
            return (string) (int) $value;
        }

        return (string) json_encode($value);
    }
}
