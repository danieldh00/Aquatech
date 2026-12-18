<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Webshop\Checkout\CheckoutCarts;
use App\Domains\Webshop\Checkout\CheckoutFields;
use App\Domains\Webshop\Checkout\CheckoutTotals;
use App\Domains\Webshop\Checkout\CheckoutView;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The view models of the checkout and order pages (Melding: TAK-0183): a port of storefront-vue-order-model.js
 * (checkoutModel, checkoutLoginModel, orderModel, guestNoAccessModel, guestLinkInvalidModel) and of the mapping of the
 * webshop API's answers in API mode (api-web-orders.js orderFromApi, api-returns.js returnFromApi and eligibility,
 * api-order-invoices.js invoiceFor, storefront-order-edit.js details). The money of the checkout form is CheckoutView's
 * (already the same as the old storefront), put over the rest of the page as the old checkoutModel drew it.
 *
 * These pages are personal: always noindex, never a canonical address.
 *
 * @phpstan-import-type Input from CmsPageModel
 * @phpstan-import-type CheckoutCart from CheckoutCarts
 * @phpstan-import-type Choice from CheckoutView
 *
 * @phpstan-type Viewer array{displayName: string, email: string, companyName: string, vatNumber: string}
 * @phpstan-type OrderOptions array{thanks: bool, invoice: array{number: string, status: string}|null, returns: array<string, mixed>|null, payError: string, autoPay: bool, guest: bool, accountOffer: array{error?: string}|null, accountCreated: bool, editNotice: string}
 */
final class OrderPageModel
{
    /** GA4: at most this many items in one event (MAX_EVENT_ITEMS in shop-analytics.js). */
    private const int MAX_EVENT_ITEMS = 50;

    /** The labels of the order statuses (STATUSES in web-orders.js). */
    public const array ORDER_STATUSES = ['nieuw' => 'Nieuw', 'verzonden' => 'Verzonden', 'afgerond' => 'Afgerond', 'geannuleerd' => 'Geannuleerd'];

    /** The notices of a refused change of the order (EDIT_ERRORS in storefront-order-pages.js). */
    private const array EDIT_ERRORS = [
        'customer_edit_locked' => 'Deze bestelling kan niet meer door jou worden gewijzigd. Neem contact met ons op.',
        'lines_locked' => 'We zijn al begonnen met picken: je kunt alleen nog artikelen toevoegen.',
        'order_paid' => 'Bij een betaalde bestelling kun je alleen artikelen toevoegen of het aantal verhogen.',
        'order_not_open' => 'Deze bestelling is niet meer open. Neem contact met ons op om hem te wijzigen.',
        'payment_open' => 'Er loopt nog een betaling voor deze bestelling. Rond die eerst af of wacht tot hij verlopen is.',
        'unknown_article' => 'Dit artikelnummer kennen we niet. Controleer het nummer.',
        'invalid_quantity' => 'Vul een geldig aantal in.',
    ];

    /** The return statuses (STATUSES in web-returns.js) and the label of a partly approved return. */
    private const array RETURN_STATUSES = ['aangevraagd' => 'Aangevraagd', 'goedgekeurd' => 'Goedgekeurd', 'afgewezen' => 'Afgewezen', 'ingetrokken' => 'Ingetrokken', 'afgerond' => 'Afgerond'];

    private const string PARTIAL_LABEL = 'Deels goedgekeurd';

    /** The return reasons the customer can choose (REASONS in web-returns.js). */
    private const array RETURN_REASONS = ['niet_nodig' => 'Niet meer nodig', 'verkeerd' => 'Verkeerd besteld', 'defect' => 'Defect of beschadigd', 'anders' => 'Anders'];

    /** Days after shipping to ask a return (RETURN_DAYS in web-returns.js). */
    private const int RETURN_DAYS = 14;

    /** The VAT rate of shipping (Shipping.SHIPPING_VAT_RATE). */
    private const int SHIPPING_VAT_RATE = 21;

    /**
     * The checkout form (checkoutModel): the visitor's details, the addresses, the note, dropshipping and the terms, with
     * the money of CheckoutView over it; on a form shown again the filled-in values and the error.
     *
     * @param  Input  $input  The page inputs.
     * @param  CheckoutCart  $cart  The priced cart.
     * @param  Choice  $choice  The country, method and totals.
     * @param  Viewer  $viewer  Who checks out (empty for a guest).
     * @param  list<string>  $paymentOptions  The payment methods this visitor may choose.
     * @param  bool  $guest  Whether a guest checks out.
     * @param  array{values: array<string, string>, error: string}|null  $form  A form shown again; null for the page itself.
     * @param  string  $orderKey  A fresh order key (crypto.randomUUID in the storefront).
     * @param  string  $opened  When the form was opened, in milliseconds (String(Date.now())).
     * @return array<string, mixed>
     */
    public static function checkout(array $input, array $cart, array $choice, array $viewer, array $paymentOptions, bool $guest, ?array $form, string $orderKey, string $opened): array
    {
        $business = $cart['prices_excl'];
        $total = $choice['summary'] !== null ? $choice['summary']['total'] : $cart['total'];
        $events = self::checkoutEvents($cart, $total, ! $guest, $guest);
        $countries = count($choice['quote']['countries']) > 1 ? array_map(static fn (array $entry): array => ['code' => $entry['code'], 'name' => $entry['name']], $choice['quote']['countries']) : null;
        $empty = ['postcode' => '', 'street' => '', 'city' => '', 'manual' => false];
        $model = [
            ...self::base($input, '../', "Afrekenen \u{2013} ".ShopLayout::SHOP_NAME, 'Reken je bestelling af bij '.ShopLayout::SHOP_NAME.'.', ['adres.js', 'afrekenen.js'], $events, ''),
            'page' => [
                'kind' => 'checkout',
                'error' => '',
                'expectedTotal' => '',
                'orderKey' => $orderKey,
                'guest' => $guest,
                'business' => $business,
                'name' => $viewer['displayName'],
                'company' => $viewer['companyName'],
                'vat' => ! $business && ! $guest ? 'private' : ($business ? 'business' : ''),
                'vatNumber' => $viewer['vatNumber'],
                'accountEmail' => $viewer['email'],
                'email' => $viewer['email'],
                'phone' => '',
                'shipping' => null,
                'deliverySame' => CheckoutFields::deliverySame([]),
                'billing' => [...$empty, 'countries' => $countries, 'country' => 'NL'],
                'delivery' => $empty,
                'note' => '',
                'dropship' => $guest || ! $business ? null : ['on' => false, 'proofEmail' => ''],
                'payment' => null,
                'terms' => false,
                'opened' => $opened,
                'submit' => '',
                'summary' => [],
            ],
        ];

        return self::finished(CheckoutView::apply($model, $cart, $choice, $paymentOptions, $form === null ? null : [...$form, 'analytics' => true]));
    }

    /**
     * The checkout login wall (checkoutLoginModel): log in, make an account or (when allowed) order as a guest.
     *
     * @param  Input  $input  The page inputs.
     * @param  CheckoutCart  $cart  The priced cart.
     * @param  bool  $guestAllowed  Whether ordering without account is possible.
     * @return array<string, mixed>
     */
    public static function checkoutLogin(array $input, array $cart, bool $guestAllowed): array
    {
        $events = self::checkoutEvents($cart, $cart['total'], false, false);

        return self::finished([
            ...self::base($input, '../', "Afrekenen \u{2013} ".ShopLayout::SHOP_NAME, 'Log in om af te rekenen bij '.ShopLayout::SHOP_NAME.'.', [], $events, ''),
            'page' => ['kind' => 'checkout-login', 'guestAllowed' => $guestAllowed],
        ]);
    }

    /**
     * The order page (orderModel): thank-you text, lines, totals, delivery, payment, delivery status, dropshipping, the
     * edit block, returns and the account offer of a guest.
     *
     * @param  Input  $input  The page inputs.
     * @param  array<string, mixed>  $order  The order in the storefront's shape (fromApi).
     * @param  OrderOptions  $options  What the handler decided for this request.
     * @return array<string, mixed>
     */
    public static function order(array $input, array $order, array $options): array
    {
        $business = $order['customerGroup'] === 'zakelijk';
        /** @var array{status: mixed, paidAt: mixed}|null $pay */
        $pay = $order['pay'] ?? null;
        $online = $order['payment'] === 'online' && $pay !== null;
        $paid = $online && $pay['status'] === 'betaald';
        $waiting = $online && ! $paid && $order['status'] === 'nieuw';
        /** @var array{number: string, shifted: bool}|null $vat */
        $vat = $order['vat'] ?? null;
        $shifted = $vat !== null && $vat['shifted'];
        /** @var array{total: float, byRate: list<array{rate: int, excl: float, vat: float, incl: float}>} $totals */
        $totals = $order['totals'];
        $byRate = $totals['byRate'];
        $subtotal = 0;
        $tax = 0;
        foreach ($byRate as $row) {
            $subtotal += $row['excl'];
            $tax += $row['vat'];
        }
        /** @var list<array<string, mixed>> $lines */
        $lines = $order['lines'];
        /** @var array{method: string, label: string, price: float, priceExcl: float, tracking: null, eta: array<string, mixed>|null} $shipping */
        $shipping = $order['shipping'];
        $events = [];
        if ($options['thanks'] && ! $waiting) {
            $events = [['name' => 'purchase', 'params' => [
                'transaction_id' => JsValue::slice(JsValue::string($order['number']), 60), 'currency' => 'EUR', 'value' => JsValue::money($totals['total']), 'tax' => JsValue::money($tax),
                'shipping' => JsValue::money($shipping['price']), 'payment_type' => $order['payment'] === 'online' ? 'online' : 'rekening', 'checkout_type' => $order['guest'] ? 'gast' : 'account',
                'items' => array_slice(self::analyticsItems($lines, $business), 0, self::MAX_EVENT_ITEMS),
            ]]];
        }
        $shippingShown = $business ? $shipping['priceExcl'] : $shipping['price'];
        $email = JsValue::string($order['email']);
        /** @var array{proofEmail: string, slip: array{name: string, pages: int|float}|null}|null $drop */
        $drop = $order['dropshipping'] ?? null;
        $slipOpen = $drop !== null && $order['status'] === 'nieuw' && $order['packingSlip'] === null;
        $invoice = $options['invoice'];
        /** @var array{hasBackorder: bool, lines: list<array<string, mixed>>, shipments: list<array{number: mixed, trackingCode: string, shippedAt: mixed}>}|null $fulfilment */
        $fulfilment = $order['fulfilment'] ?? null;
        $offer = $options['accountOffer'];
        $thanksText = match (true) {
            $paid => ' We hebben je betaling ontvangen en sturen een bevestiging'.($options['guest'] ? ' met de link naar deze bestelling' : '')." naar {$email}.",
            $waiting => ' Rond je betaling af, dan bevestigen we je bestelling per mail.',
            default => " We sturen een bevestiging naar {$email}. Je bestelling gaat op rekening: je ontvangt de factuur van ons.",
        };

        return self::finished([
            ...self::base($input, '../../', 'Bestelling '.JsValue::string($order['number'])." \u{2013} ".ShopLayout::SHOP_NAME, 'Je bestelling bij '.ShopLayout::SHOP_NAME.'.', $slipOpen ? ['pakbon.js'] : [], $events, $options['autoPay'] && $waiting && $options['payError'] === '' ? 'betalen/' : ''),
            'page' => [
                'kind' => 'order',
                'id' => JsValue::string($order['id']),
                'number' => $order['number'],
                'thanks' => $options['thanks'],
                'thanksText' => $thanksText,
                'placedText' => 'Geplaatst op '.self::formatDate($order['createdAt']).'. '.($online ? ($paid ? 'Je hebt online betaald.' : 'Je bestelling wordt online betaald.') : 'Je bestelling gaat op rekening.'),
                'business' => $business,
                'rows' => array_map(static fn (array $line): array => [
                    'name' => $line['name'], 'code' => $line['code'], 'unit' => ShopPrices::format($business ? $line['unitExcl'] : $line['unitIncl']), 'qty' => $line['qty'],
                    'total' => ShopPrices::format($business && array_key_exists('lineExcl', $line) ? $line['lineExcl'] : $line['lineTotal']),
                ], $lines),
                'shipping' => ['caption' => self::shippingCaption($shipping['label'], $shipping['price'] > 0, $business), 'price' => $shipping['price'] > 0 ? ShopPrices::format($shippingShown) : 'Gratis'],
                'totals' => [
                    'subtotal' => ShopPrices::format($subtotal),
                    'byRate' => array_map(static fn (array $row): array => ['rate' => $row['rate'], 'excl' => ShopPrices::format($row['excl']), 'vat' => ShopPrices::format($row['vat'])], $byRate),
                    'total' => ShopPrices::format($totals['total']),
                    'caption' => $shifted ? 'Totaal (btw verlegd)' : 'Totaal incl. btw',
                ],
                'vatNote' => $shifted ? 'Btw verlegd naar de afnemer'.($vat['number'] !== '' ? " (btw-nummer {$vat['number']})" : '').'.' : ($business && $vat !== null && $vat['number'] !== '' ? "Btw-nummer: {$vat['number']}" : ''),
                'delivery' => self::delivery($order),
                'payment' => $online ? self::payment($order, $pay, $options['payError'], $waiting) : null,
                'statusLabel' => $order['statusLabel'],
                'invoice' => $invoice !== null ? $invoice['number'] : '',
                'fulfilment' => self::fulfilment($fulfilment),
                'history' => '',
                'dropship' => $drop === null ? null : ['proofEmail' => $drop['proofEmail'], 'slip' => $drop['slip'], 'open' => $slipOpen],
                'thanksSlip' => $options['thanks'],
                'edit' => $options['guest'] ? null : self::edit($order, $options['editNotice']),
                'returns' => self::returns($options['returns']),
                'guest' => $options['guest'],
                'accountCreated' => $options['accountCreated'],
                'accountOffer' => $offer !== null ? ['email' => $order['email'], 'error' => $offer['error'] ?? ''] : null,
                'reorder' => $lines !== [],
            ],
        ]);
    }

    /**
     * What the order page shows for this request (the options of orderHandler in storefront.js): the thank-you text,
     * the invoice (never a concept), the payment error, automatic payment, the guest parts and the notice of a change.
     *
     * @param  array<int|string, mixed>  $query  The parsed query of the address.
     * @param  array<string, mixed>  $order  The order in the storefront's shape (fromApi).
     * @param  array{number: string, status: string}|null  $invoice  The invoice of the order, or null.
     * @param  bool  $guestAccess  Whether the visitor sees the order with a guest token.
     * @param  bool  $signedIn  Whether a shop account is signed in.
     * @param  array<string, mixed>|null  $returns  The returns view (returnsFromApi), or null without returns.
     * @return OrderOptions
     */
    public static function options(array $query, array $order, ?array $invoice, bool $guestAccess, bool $signedIn, ?array $returns): array
    {
        /** @var array{status: mixed, paidAt: mixed}|null $pay */
        $pay = $order['pay'] ?? null;
        $paid = $pay !== null && $pay['status'] === 'betaald';
        $owned = JsValue::truthy($order['userId'] ?? null);
        $error = ($query['betaalfout'] ?? null) === '1' ? 'De betaalpagina is nu niet bereikbaar. Probeer het zo opnieuw met de knop hieronder.'
            : (($query['betaalfout'] ?? null) === '2' ? 'Je bestelling stond te lang open en een of meer artikelen zijn intussen niet meer op voorraad. Betalen kan daarom nu niet. Plaats een nieuwe bestelling of neem contact met ons op.' : '');
        $notice = array_key_exists('wijziging', $query) && JsValue::truthy($query['wijziging']) ? JsValue::string($query['wijziging']) : '';

        return [
            'thanks' => ($query['bedankt'] ?? null) === '1' || (($query['betaald'] ?? null) === '1' && $pay !== null && $pay['status'] === 'betaald'),
            'invoice' => $invoice !== null && $invoice['status'] !== 'concept' ? $invoice : null,
            'returns' => $returns,
            'payError' => $error,
            'autoPay' => ($query['betalen'] ?? null) === '1',
            'guest' => $guestAccess && ! $owned,
            'accountOffer' => $guestAccess && ! $signedIn && ! $owned && $order['status'] !== 'geannuleerd' && $paid ? [] : null,
            'accountCreated' => ($query['account'] ?? null) === '1',
            'editNotice' => mb_substr((string) preg_replace('/[^a-z_]/', '', $notice), 0, 40),
        ];
    }

    /**
     * The page for a guest without access to the order (guestNoAccessModel).
     *
     * @param  Input  $input  The page inputs.
     * @return array<string, mixed>
     */
    public static function guestNoAccess(array $input): array
    {
        return self::finished([...self::base($input, '../../', "Je bestelling \u{2013} ".ShopLayout::SHOP_NAME, 'Je bestelling bij '.ShopLayout::SHOP_NAME.'.', [], [], ''), 'page' => ['kind' => 'guest-no-access']]);
    }

    /**
     * The page for a personal link that no longer works (guestLinkInvalidModel).
     *
     * @param  Input  $input  The page inputs.
     * @return array<string, mixed>
     */
    public static function guestLinkInvalid(array $input): array
    {
        return self::finished([...self::base($input, '../../', "Link werkt niet \u{2013} ".ShopLayout::SHOP_NAME, 'De link naar je bestelling werkt niet meer.', [], [], ''), 'page' => ['kind' => 'guest-link-invalid']]);
    }

    /**
     * An order from the webshop API (OrderData::full with fulfilment and edit) in the storefront's shape (orderFromApi in
     * api-web-orders.js, with the line ids and edit block of storefront-order-edit.js details when $withEdit).
     *
     * @param  array<string, mixed>  $order  The API's order.
     * @param  bool  $withEdit  Whether the edit block is read (a signed-in customer, not a guest).
     * @return array<string, mixed>
     */
    public static function fromApi(array $order, bool $withEdit): array
    {
        $business = ($order['customer_group'] ?? null) === 'zakelijk';
        $lines = [];
        foreach (is_array($order['lines'] ?? null) ? $order['lines'] : [] as $line) {
            $line = is_array($line) ? $line : [];
            $mapped = [
                'itemId' => $line['article_id'] ?? null, 'code' => $line['code'] ?? null, 'name' => $line['name'] ?? null, 'unit' => $line['unit'] ?? null,
                'qty' => JsValue::number(JsValue::string($line['qty'] ?? null)), 'vatRate' => (int) JsValue::number(JsValue::string($line['vat_rate'] ?? null)),
                'unitExcl' => self::euros($line['unit_excl_cents'] ?? null), 'unitIncl' => self::euros($line['unit_incl_cents'] ?? null), 'lineTotal' => self::euros($line['line_incl_cents'] ?? null),
            ];
            if ($business) {
                $mapped['lineExcl'] = self::euros($line['line_excl_cents'] ?? null);
            }
            $lines[] = $mapped;
        }
        $shippingExcl = self::euros($order['shipping_excl_cents'] ?? null);
        $shippingVat = self::euros($order['shipping_vat_cents'] ?? null);
        $shifted = JsValue::truthy($order['vat_shifted'] ?? null);
        $rows = array_map(static fn (array $line): array => ['rate' => $line['vatRate'], 'total' => $line['lineTotal'], 'excl' => $line['lineExcl'] ?? null], $lines);
        if ($shippingExcl > 0) {
            $rows[] = ['rate' => $shifted ? 0 : self::SHIPPING_VAT_RATE, 'total' => round(($shippingExcl + $shippingVat) * 100) / 100, 'excl' => $business ? $shippingExcl : null];
        }
        $totals = CheckoutTotals::totalsOf($rows);
        $pickup = ($order['shipping_method'] ?? null) === 'ophalen';
        $address = $pickup ? ['street' => '', 'postcode' => '', 'city' => '', 'country' => ''] : self::address($order['address'] ?? null);
        $billing = is_array($order['billing_address'] ?? null) && $order['billing_address'] !== [] ? self::address($order['billing_address']) : null;
        $online = ($order['payment_method'] ?? null) === 'online';
        $status = JsValue::string($order['status'] ?? null);
        $drop = is_array($order['dropshipping'] ?? null) ? $order['dropshipping'] : null;
        $slip = $drop !== null && is_array($drop['slip'] ?? null) ? $drop['slip'] : null;
        $companyOf = is_array($order['address'] ?? null) ? ($order['address']['company'] ?? null) : null;
        $mapped = [
            'id' => $order['id'] ?? null, 'number' => $order['number'] ?? null, 'userId' => JsValue::truthy($order['customer_id'] ?? null) ? $order['customer_id'] : null,
            'status' => $order['status'] ?? null, 'statusLabel' => self::ORDER_STATUSES[$status] ?? ($order['status'] ?? null),
            'email' => $order['email'] ?? null, 'createdAt' => $order['created_at'] ?? null, 'lines' => $lines,
            'customer' => ['name' => $order['name'] ?? null, 'company' => JsValue::truthy($companyOf) ? JsValue::string($companyOf) : ''],
            'address' => $address, 'billingAddress' => $pickup ? null : ($billing ?? $address), 'deliverySame' => $pickup || $billing === null || $billing === $address,
            'totals' => ['total' => self::euros($order['total_incl_cents'] ?? null), 'byRate' => array_map(static fn (array $row): array => ['rate' => $row['rate'], 'excl' => $row['excl'], 'vat' => $row['vat'], 'incl' => $row['incl']], $totals['by_rate'])],
            'shipping' => ['method' => $order['shipping_method'] ?? null, 'label' => '', 'price' => round(($shippingExcl + $shippingVat) * 100) / 100, 'priceExcl' => $shippingExcl, 'tracking' => null, 'eta' => self::eta($order['eta'] ?? null)],
            'customerGroup' => JsValue::truthy($order['customer_group'] ?? null) ? JsValue::string($order['customer_group']) : '',
            'vat' => $business ? ['number' => JsValue::truthy($order['vat_number'] ?? null) ? JsValue::string($order['vat_number']) : '', 'shifted' => $shifted] : null,
            'payment' => $online ? 'online' : 'op rekening',
            'pay' => $online ? ['status' => JsValue::truthy($order['pay_status'] ?? null) ? $order['pay_status'] : 'open', 'paidAt' => JsValue::truthy($order['paid_at'] ?? null) ? $order['paid_at'] : null] : null,
            'guest' => JsValue::truthy($order['guest'] ?? null),
            'dropshipping' => $drop === null ? null : ['proofEmail' => JsValue::truthy($drop['proof_email'] ?? null) ? JsValue::string($drop['proof_email']) : '', 'slip' => $slip === null ? null : ['name' => JsValue::truthy($slip['name'] ?? null) ? JsValue::string($slip['name']) : '', 'pages' => self::pages($slip['pages'] ?? null)]],
            'packingSlip' => $slip !== null && JsValue::truthy($slip['printed_at'] ?? null) ? ['printedAt' => JsValue::string($slip['printed_at'])] : null,
            'fulfilment' => self::fulfilmentFromApi($order['fulfilment'] ?? null),
        ];
        $edit = is_array($order['edit'] ?? null) ? $order['edit'] : null;
        if ($withEdit && $edit !== null) {
            $mapped['edit'] = ['allowed' => JsValue::truthy($edit['allowed'] ?? null), 'paid' => JsValue::truthy($edit['paid'] ?? null), 'full' => JsValue::truthy($edit['full'] ?? null)];
            foreach (is_array($order['lines'] ?? null) ? array_values($order['lines']) : [] as $index => $line) {
                if (isset($mapped['lines'][$index])) {
                    $mapped['lines'][$index]['lineId'] = is_array($line) && JsValue::truthy($line['id'] ?? null) ? JsValue::string($line['id']) : '';
                }
            }
        }

        return $mapped;
    }

    /**
     * The block Retourneren's data from the API's returns overview (api-returns.js listForOrder and eligibility).
     *
     * @param  array<string, mixed>  $overview  The API's answer: eligibility and returns.
     * @return array{items: list<array<string, mixed>>, eligibility: array{shipped: bool, open: bool, until: mixed, lines: list<array<string, mixed>>}}
     */
    public static function returnsFromApi(array $overview): array
    {
        $found = is_array($overview['eligibility'] ?? null) ? $overview['eligibility'] : [];
        $lines = [];
        foreach (is_array($found['lines'] ?? null) && array_is_list($found['lines']) ? $found['lines'] : [] as $line) {
            $line = is_array($line) ? $line : [];
            $lines[] = ['lineId' => $line['line_id'] ?? null, 'code' => self::text($line['code'] ?? null), 'name' => self::text($line['name'] ?? null), 'unit' => self::text($line['unit'] ?? null), 'qty' => self::numberOr($line['returnable'] ?? null)];
        }
        $items = [];
        foreach (is_array($overview['returns'] ?? null) && array_is_list($overview['returns']) ? $overview['returns'] : [] as $record) {
            $items[] = self::returnFromApi(is_array($record) ? $record : []);
        }

        return ['items' => $items, 'eligibility' => ['shipped' => JsValue::truthy($found['shipped'] ?? null), 'open' => JsValue::truthy($found['open'] ?? null), 'until' => JsValue::truthy($found['until'] ?? null) ? $found['until'] : null, 'lines' => $lines]];
    }

    /**
     * One return from the API in the shape of web-returns.js (returnFromApi in api-returns.js).
     *
     * @param  array<mixed>  $record  The API's return.
     * @return array<string, mixed>
     */
    private static function returnFromApi(array $record): array
    {
        $apiLines = is_array($record['lines'] ?? null) && array_is_list($record['lines']) ? $record['lines'] : [];
        $asked = [];
        $approved = [];
        foreach ($apiLines as $line) {
            $line = is_array($line) ? $line : [];
            $base = ['code' => self::text($line['code'] ?? null), 'name' => self::text($line['name'] ?? null), 'unit' => self::text($line['unit'] ?? null)];
            $requested = self::numberOr($line['requested_qty'] ?? null);
            $asked[] = [...$base, 'qty' => $requested];
            $approved[] = [...$base, 'qty' => ($line['qty'] ?? null) === null ? $requested : JsValue::number(JsValue::string($line['qty']))];
        }
        $partial = false;
        foreach ($approved as $index => $line) {
            if ($line['qty'] < $asked[$index]['qty']) {
                $partial = true;
            }
        }
        $declined = [];
        if ($partial) {
            foreach ($asked as $index => $line) {
                $left = $line['qty'] - $approved[$index]['qty'];
                if ($left > 0) {
                    $declined[] = [...$line, 'qty' => $left];
                }
            }
        }
        $status = JsValue::string($record['status'] ?? null);

        return [
            'id' => $record['id'] ?? null, 'number' => $record['number'] ?? null, 'status' => $record['status'] ?? null,
            'statusLabel' => $partial && $status === 'goedgekeurd' ? self::PARTIAL_LABEL : (self::RETURN_STATUSES[$status] ?? ($record['status'] ?? null)),
            'createdAt' => $record['created_at'] ?? null,
            'lines' => $partial ? array_values(array_filter($approved, static fn (array $line): bool => $line['qty'] > 0)) : $approved,
            'requested' => $partial ? $asked : null, 'declined' => $declined,
            'decisionNote' => JsValue::truthy($record['decision_note'] ?? null) ? $record['decision_note'] : '',
        ];
    }

    /**
     * The invoice of an order from the API (invoiceFor in api-order-invoices.js), or null without one.
     *
     * @param  array<string, mixed>|null  $invoice  The API's invoice.
     * @return array{number: string, status: string}|null
     */
    public static function invoiceFromApi(?array $invoice): ?array
    {
        return $invoice === null ? null : ['number' => JsValue::string($invoice['number'] ?? null), 'status' => JsValue::string($invoice['status'] ?? null)];
    }

    /**
     * The common part of every model (baseOf): layout, head (always noindex) with the analytics events, root, page
     * scripts and the address of an automatic redirect.
     *
     * @param  Input  $input  The page inputs.
     * @param  list<string>  $scripts  The page scripts.
     * @param  list<array<string, mixed>>  $events  The analytics events.
     * @return array<string, mixed>
     */
    private static function base(array $input, string $root, string $title, string $description, array $scripts, array $events, string $refresh): array
    {
        $shop = $input['shop'];

        return [
            'layout' => ShopLayout::layout($input['content'], $shop, $input['groups'], $input['plannerOn'], $input['version'], $input['today']),
            'head' => [...ShopLayout::head($shop, ['title' => $title, 'description' => $description, 'canonicalPath' => null, 'ogImage' => '', 'ogType' => 'website', 'jsonLd' => []], $input['version']), 'events' => $shop['analytics'] !== '' && $events !== [] ? JsValue::stringify($events) : ''],
            'canonical' => false,
            'root' => $root,
            'scripts' => $scripts,
            'refresh' => $refresh,
        ];
    }

    /**
     * The checkout events (checkoutEvents in shop-analytics.js, without an error: CheckoutView puts checkout_error in).
     *
     * @param  CheckoutCart  $cart
     * @return list<array<string, mixed>>
     */
    private static function checkoutEvents(array $cart, float $value, bool $loggedIn, bool $guestForm): array
    {
        if ($guestForm) {
            return [['name' => 'checkout_guest', 'params' => ['currency' => 'EUR', 'value' => JsValue::money($value)]]];
        }
        $items = array_map(static fn (array $line): array => ShopCards::analyticsItem(['code' => $line['code'], 'name' => $line['name']], $cart['prices_excl'] ? $line['unit_excl'] : $line['unit_incl'], ['quantity' => $line['qty']]), $cart['lines']);
        $events = [['name' => 'begin_checkout', 'params' => ['currency' => 'EUR', 'value' => JsValue::money($value), 'login_status' => $loggedIn ? 'ingelogd' : 'gast', 'items' => array_slice($items, 0, self::MAX_EVENT_ITEMS)]]];
        if (! $loggedIn) {
            $events[] = ['name' => 'checkout_login_wall', 'params' => (object) []];
        }

        return $events;
    }

    /**
     * The GA4 items of order lines (analyticsItems in storefront-order-pages.js).
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private static function analyticsItems(array $lines, bool $excl): array
    {
        return array_map(static fn (array $line): array => ShopCards::analyticsItem(['code' => $line['code'], 'name' => $line['name']], $excl ? $line['unitExcl'] : $line['unitIncl'], ['quantity' => $line['qty']]), $lines);
    }

    /** The caption of a shipping cost (shippingCaption in storefront-order-pages.js). */
    private static function shippingCaption(string $label, bool $charged, bool $excl): string
    {
        return $charged ? $label.' ('.($excl ? 'excl.' : 'incl.').' btw)' : $label;
    }

    /**
     * The delivery block (deliveryOf).
     *
     * @param  array<string, mixed>  $order
     * @return array<string, mixed>
     */
    private static function delivery(array $order): array
    {
        /** @var array{method: mixed, eta: array{text: string, min: mixed, max: mixed}|null} $shipping */
        $shipping = $order['shipping'];
        if ($shipping['method'] === 'ophalen') {
            return ['pickup' => true];
        }
        /** @var array{name: mixed, company: string} $customer */
        $customer = $order['customer'];
        /** @var array{street: string, postcode: string, city: string} $address */
        $address = $order['address'];
        /** @var array{street: string, postcode: string, city: string}|null $billing */
        $billing = $order['billingAddress'] ?? null;
        $eta = self::etaPhrase($shipping['eta']);

        return [
            'pickup' => false,
            'address' => self::addressLines($customer, $address),
            'billing' => $order['deliverySame'] === false && $billing !== null && $billing['street'] !== '' ? self::addressLines($customer, $billing) : null,
            'eta' => $eta !== '' && $order['status'] === 'nieuw' ? mb_strtoupper(mb_substr($eta, 0, 1)).mb_substr($eta, 1) : '',
            'tracking' => null,
        ];
    }

    /**
     * The lines of an address block: company, name, street, postcode and city, without empty ones.
     *
     * @param  array{name: mixed, company: string}  $customer
     * @param  array{street: string, postcode: string, city: string}  $address
     * @return list<string>
     */
    private static function addressLines(array $customer, array $address): array
    {
        return array_values(array_map(static fn (mixed $part): string => JsValue::string($part), array_filter(
            [$customer['company'], $customer['name'], $address['street'], $address['postcode'].' '.$address['city']],
            static fn (mixed $part): bool => JsValue::truthy($part),
        )));
    }

    /**
     * The payment block of an online order (paymentOf).
     *
     * @param  array<string, mixed>  $order
     * @param  array{status: mixed, paidAt: mixed}  $pay
     * @return array<string, mixed>
     */
    private static function payment(array $order, array $pay, string $payError, bool $waiting): array
    {
        if ($pay['status'] === 'betaald') {
            return ['state' => 'paid', 'paidOn' => self::formatDate($pay['paidAt']), 'method' => ''];
        }
        if (! $waiting) {
            return ['state' => 'closed', 'cancelled' => $order['status'] === 'geannuleerd'];
        }

        return ['state' => $pay['status'] === 'mislukt' ? 'failed' : 'open', 'error' => $payError];
    }

    /**
     * The delivery status block (fulfilmentOf), or null when there is nothing to show.
     *
     * @param  array{hasBackorder: bool, lines: list<array<string, mixed>>, shipments: list<array{number: mixed, trackingCode: string, shippedAt: mixed}>}|null  $fulfilment
     * @return array<string, mixed>|null
     */
    private static function fulfilment(?array $fulfilment): ?array
    {
        if ($fulfilment === null || (! $fulfilment['hasBackorder'] && $fulfilment['shipments'] === [])) {
            return null;
        }
        $label = static fn (array $line): string => $line['status'] === 'geleverd' ? 'Geleverd' : ($line['backorder'] > 0 && $line['delivered'] > 0 ? 'Deels in backorder' : ($line['backorder'] > 0 ? 'In backorder' : 'In behandeling'));

        return [
            'lines' => array_map(static fn (array $line): array => [
                'name' => $line['name'], 'code' => $line['code'], 'ordered' => $line['ordered'], 'delivered' => $line['delivered'], 'backorder' => $line['backorder'], 'label' => $label($line),
                'expected' => $line['backorder'] > 0 ? (JsValue::truthy($line['expectedOn']) ? 'Verwacht '.self::formatDate($line['expectedOn']) : 'Levertijd volgt') : '',
            ], $fulfilment['lines']),
            'shipments' => implode(" \u{00b7} ", array_map(static fn (array $shipment): string => JsValue::string($shipment['number'])
                .(JsValue::truthy($shipment['shippedAt']) ? ' ('.self::formatDate($shipment['shippedAt']).')' : '')
                .($shipment['trackingCode'] !== '' ? ', volgcode '.$shipment['trackingCode'] : ''), $fulfilment['shipments'])),
        ];
    }

    /**
     * The delivery status from the API (fulfilmentFromApi in api-web-orders.js).
     *
     * @return array{hasBackorder: bool, lines: list<array<string, mixed>>, shipments: list<array{number: mixed, trackingCode: string, shippedAt: mixed}>}|null
     */
    private static function fulfilmentFromApi(mixed $fulfilment): ?array
    {
        if (! is_array($fulfilment)) {
            return null;
        }
        $lines = [];
        foreach (is_array($fulfilment['lines'] ?? null) ? $fulfilment['lines'] : [] as $line) {
            $line = is_array($line) ? $line : [];
            $lines[] = [
                'code' => self::text($line['code'] ?? null), 'name' => self::text($line['name'] ?? null), 'unit' => self::text($line['unit'] ?? null), 'ordered' => self::numberOr($line['ordered'] ?? null),
                'delivered' => self::numberOr($line['delivered'] ?? null), 'backorder' => self::numberOr($line['backorder'] ?? null), 'status' => self::text($line['status'] ?? null), 'expectedOn' => JsValue::truthy($line['expected_on'] ?? null) ? $line['expected_on'] : null,
            ];
        }
        $shipments = [];
        foreach (is_array($fulfilment['shipments'] ?? null) ? $fulfilment['shipments'] : [] as $shipment) {
            $shipment = is_array($shipment) ? $shipment : [];
            $shipments[] = ['number' => $shipment['number'] ?? null, 'trackingCode' => self::text($shipment['tracking_code'] ?? null), 'shippedAt' => JsValue::truthy($shipment['shipped_at'] ?? null) ? $shipment['shipped_at'] : null];
        }

        return ['hasBackorder' => JsValue::truthy($fulfilment['has_backorder'] ?? null), 'lines' => $lines, 'shipments' => $shipments];
    }

    /**
     * The edit block (editOf), or null when the order cannot be changed.
     *
     * @param  array<string, mixed>  $order
     * @return array<string, mixed>|null
     */
    private static function edit(array $order, string $notice): ?array
    {
        $edit = is_array($order['edit'] ?? null) ? $order['edit'] : null;
        if ($edit === null || $order['status'] !== 'nieuw') {
            return null;
        }
        $message = $notice === 'ok' ? ['kind' => 'info', 'text' => 'Je bestelling is gewijzigd. We hebben je een nieuwe bevestiging gestuurd.']
            : (array_key_exists($notice, self::EDIT_ERRORS) ? ['kind' => 'error', 'text' => self::EDIT_ERRORS[$notice]] : null);
        if (! $edit['allowed']) {
            return ['allowed' => false, 'message' => $message];
        }
        $onlyMore = $edit['paid'] || ! $edit['full'];
        $hint = $edit['paid'] ? 'Je bestelling is al betaald: je kunt artikelen toevoegen of een aantal verhogen. Het extra bedrag krijg je op een aparte factuur.'
            : ($edit['full'] ? 'Zet een aantal op 0 om een regel te verwijderen.' : 'We zijn al begonnen met picken: je kunt alleen nog artikelen toevoegen of een aantal verhogen.');
        /** @var list<array<string, mixed>> $lines */
        $lines = $order['lines'];

        return ['allowed' => true, 'message' => $message, 'hint' => $hint, 'lines' => array_values(array_map(
            static fn (array $line): array => ['lineId' => $line['lineId'], 'name' => $line['name'], 'code' => $line['code'], 'qty' => $line['qty'], 'min' => $onlyMore ? $line['qty'] : 0],
            array_filter($lines, static fn (array $line): bool => JsValue::truthy($line['lineId'] ?? null)),
        ))];
    }

    /**
     * The returns block (returnsOf), or null when there is nothing to show.
     *
     * @param  array<string, mixed>|null  $view  The returns, what can go back and, on an error, the values and message.
     * @return array<string, mixed>|null
     */
    private static function returns(?array $view): ?array
    {
        if ($view === null) {
            return null;
        }
        /** @var list<array<string, mixed>> $items */
        $items = $view['items'];
        /** @var array{shipped: bool, open: bool, until: mixed, lines: list<array{code: string, name: string, qty: int|float}>} $eligibility */
        $eligibility = $view['eligibility'];
        $error = is_string($view['error'] ?? null) ? $view['error'] : '';
        /** @var array<string, mixed> $values */
        $values = is_array($view['values'] ?? null) ? $view['values'] : [];
        if ($items === [] && ! $eligibility['shipped'] && $error === '') {
            return null;
        }
        $earlier = [];
        foreach ($items as $record) {
            /** @var list<array{code: string, name: string, qty: int|float}> $recordLines */
            $recordLines = $record['lines'];
            /** @var list<array{code: string, name: string, qty: int|float}> $declined */
            $declined = $record['declined'];
            $partial = $declined !== [];
            /** @var list<array{code: string, name: string, qty: int|float}>|null $requested */
            $requested = $record['requested'];
            $lines = [];
            foreach ($recordLines as $line) {
                $note = '';
                if ($partial && $requested !== null) {
                    $asked = $line['qty'];
                    foreach ($requested as $candidate) {
                        if ($candidate['code'] === $line['code']) {
                            $asked = $candidate['qty'];
                            break;
                        }
                    }
                    $note = ' (je vroeg er '.JsValue::numberString($asked).')';
                }
                $lines[] = ['kind' => $partial ? 'ok' : '', 'text' => JsValue::numberString($line['qty'])." \u{00d7} ".$line['name'].$note];
            }
            if ($partial) {
                foreach ($declined as $line) {
                    $lines[] = ['kind' => 'no', 'text' => JsValue::numberString($line['qty'])." \u{00d7} ".$line['name']];
                }
            }
            $earlier[] = [
                'id' => $record['id'], 'number' => $record['number'], 'status' => $record['status'], 'statusLabel' => $record['statusLabel'], 'date' => self::formatDate($record['createdAt']),
                'lines' => $lines, 'decisionNote' => JsValue::truthy($record['decisionNote']) ? $record['decisionNote'] : '', 'credit' => '', 'rejected' => $record['status'] === 'afgewezen', 'withdraw' => $record['status'] === 'aangevraagd',
            ];
        }
        $form = null;
        if ($eligibility['lines'] !== []) {
            $reasons = [];
            foreach (self::RETURN_REASONS as $key => $label) {
                $reasons[] = ['key' => $key, 'label' => $label, 'selected' => ($values['reason'] ?? null) === $key];
            }
            $form = [
                'lines' => array_map(static fn (array $line): array => ['code' => $line['code'], 'name' => $line['name'], 'qty' => $line['qty'], 'value' => self::textOf($values['qty:'.$line['code']] ?? null)], $eligibility['lines']),
                'reasons' => $reasons,
                'note' => self::textOf($values['note'] ?? null),
                'until' => self::formatDateTime($eligibility['until']),
            ];
        }

        return [
            'error' => $error, 'earlier' => $earlier, 'form' => $form,
            'closedNote' => $form !== null ? '' : (! $eligibility['open'] ? 'De termijn van '.self::RETURN_DAYS.' dagen om een retour aan te vragen is verstreken.' : 'Er is niets meer om terug te sturen.'),
        ];
    }

    /**
     * An address from the API (addressFromApi in api-web-orders.js): street with house number.
     *
     * @return array{street: string, postcode: string, city: string, country: string}
     */
    private static function address(mixed $address): array
    {
        $address = is_array($address) ? $address : [];
        $street = implode(' ', array_map(static fn (mixed $part): string => JsValue::string($part), array_values(array_filter([$address['street'] ?? null, $address['house_number'] ?? null], static fn (mixed $part): bool => JsValue::truthy($part)))));

        return ['street' => $street, 'postcode' => self::text($address['postcode'] ?? null), 'city' => self::text($address['city'] ?? null), 'country' => self::text($address['country'] ?? null)];
    }

    /**
     * The lead time snapshot of an order (etaFromApi in api-web-orders.js).
     *
     * @return array{text: string, min: mixed, max: mixed}|null
     */
    private static function eta(mixed $eta): ?array
    {
        if (! is_array($eta)) {
            return null;
        }

        return ['text' => self::text($eta['text'] ?? null), 'min' => $eta['min'] ?? null, 'max' => $eta['max'] ?? null];
    }

    /**
     * The lead time phrase (etaPhrase in delivery-times.js).
     *
     * @param  array{text: string, min: mixed, max: mixed}|null  $eta
     */
    private static function etaPhrase(?array $eta): string
    {
        if ($eta === null) {
            return '';
        }
        if ($eta['min'] === null || $eta['max'] === null) {
            return 'op aanvraag';
        }

        return $eta['max'] === 0 ? 'direct' : JsValue::trim('ca. '.JsValue::trim($eta['text']));
    }

    /** A moment as dd-mm-yyyy in Dutch time, empty when it is no date (formatDate in storefront-order-pages.js). */
    public static function formatDate(mixed $iso): string
    {
        return AccountPageModel::date(is_string($iso) ? $iso : null);
    }

    /** A moment as "dd-mm-yyyy, hh:mm" in Dutch time, or "Invalid Date" (formatDateTime in storefront-return-pages.js). */
    private static function formatDateTime(mixed $iso): string
    {
        try {
            $moment = new DateTimeImmutable(is_string($iso) ? $iso : '@0', new DateTimeZone('UTC'));
        } catch (\Exception) {
            return 'Invalid Date';
        }

        return $moment->setTimezone(new DateTimeZone('Europe/Amsterdam'))->format('d-m-Y, H:i');
    }

    /** Math.round(Number(cents) || 0) / 100 (euros in api-web-orders.js). */
    private static function euros(mixed $cents): float
    {
        $number = is_int($cents) || is_float($cents) ? (float) $cents : JsValue::number(JsValue::string($cents ?? ''));

        return is_nan($number) ? 0.0 : floor($number + 0.5) / 100;
    }

    /** Number(value) || 0. */
    private static function numberOr(mixed $value): int|float
    {
        $number = is_int($value) || is_float($value) ? $value : JsValue::number(JsValue::string($value ?? ''));

        return is_float($number) && is_nan($number) ? 0 : $number;
    }

    /** Number(pages) || 1. */
    private static function pages(mixed $value): int|float
    {
        $number = self::numberOr($value);

        return $number == 0 ? 1 : $number;
    }

    /** String(value || ''). */
    private static function text(mixed $value): string
    {
        return JsValue::truthy($value) ? JsValue::string($value) : '';
    }

    /** A form value as text (textOf in the view model). */
    private static function textOf(mixed $value): string
    {
        return $value === null ? '' : JsValue::string($value);
    }

    /**
     * Whole floats as ints in the finished model.
     *
     * @param  array<mixed>  $model
     * @return array<string, mixed>
     */
    private static function finished(array $model): array
    {
        /** @var array<string, mixed> */
        return JsValue::whole($model);
    }
}
