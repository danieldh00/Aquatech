<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Webshop\Orders\ManualOrders;
use App\Domains\Webshop\Returns\ReturnOptions;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Maps the webshop API answers (order, returns, invoice, fulfilment) to the order page model, with the value formatting they need.
 */
trait OrderApiMapping
{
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
        $cents = static fn (mixed $value): int => is_numeric($value) ? (int) $value : 0;
        $amounts = [];
        foreach (is_array($order['lines'] ?? null) ? $order['lines'] : [] as $line) {
            $line = is_array($line) ? $line : [];
            $amounts[] = ['vat_rate' => $cents($line['vat_rate'] ?? null), 'line_excl_cents' => $cents($line['line_excl_cents'] ?? null), 'line_incl_cents' => $cents($line['line_incl_cents'] ?? null)];
        }
        // The same VAT rows as the confirmation mail and the invoice (Melding: TAK-0546), not worked out again here.
        $vatRows = ManualOrders::vatRowsOf($amounts, [
            'prices_excl' => JsValue::truthy($order['prices_excl'] ?? $business), 'shipping_excl_cents' => $cents($order['shipping_excl_cents'] ?? null), 'shipping_vat_cents' => $cents($order['shipping_vat_cents'] ?? null),
            'vat_shifted' => $shifted, 'excl_cents' => $cents($order['excl_cents'] ?? null), 'vat_cents' => $cents($order['vat_cents'] ?? null),
        ]);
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
            'totals' => ['total' => self::euros($order['total_incl_cents'] ?? null), 'byRate' => array_map(static fn (array $row): array => ['rate' => $row['rate'], 'excl' => $row['excl_cents'] / 100, 'vat' => $row['vat_cents'] / 100, 'incl' => ($row['excl_cents'] + $row['vat_cents']) / 100], $vatRows)],
            'shipping' => ['method' => $order['shipping_method'] ?? null, 'label' => $pickup ? 'Ophalen' : 'Verzending', 'price' => round(($shippingExcl + $shippingVat) * 100) / 100, 'priceExcl' => $shippingExcl, 'tracking' => null, 'eta' => self::eta($order['eta'] ?? null)],
            'customerGroup' => JsValue::truthy($order['customer_group'] ?? null) ? JsValue::string($order['customer_group']) : '',
            'vat' => $business ? ['number' => JsValue::truthy($order['vat_number'] ?? null) ? JsValue::string($order['vat_number']) : '', 'shifted' => $shifted] : null,
            'payment' => $online ? 'online' : 'op rekening',
            'pay' => $online ? ['status' => JsValue::truthy($order['pay_status'] ?? null) ? $order['pay_status'] : 'open', 'paidAt' => JsValue::truthy($order['paid_at'] ?? null) ? $order['paid_at'] : null] : null,
            'guest' => JsValue::truthy($order['guest'] ?? null),
            'dropshipping' => $drop === null ? null : ['proofEmail' => JsValue::truthy($drop['proof_email'] ?? null) ? JsValue::string($drop['proof_email']) : '', 'slip' => $slip === null ? null : ['name' => JsValue::truthy($slip['name'] ?? null) ? JsValue::string($slip['name']) : '', 'pages' => self::pages($slip['pages'] ?? null)]],
            'packingSlip' => $slip !== null && JsValue::truthy($slip['printed_at'] ?? null) ? ['printedAt' => JsValue::string($slip['printed_at'])] : null,
            'fulfilment' => self::fulfilmentFromApi($order['fulfilment'] ?? null),
            'deliveries' => is_array($order['deliveries'] ?? null) ? array_values($order['deliveries']) : [],
        ];
        $prepayment = is_array($order['prepayment'] ?? null) ? $order['prepayment'] : null;
        if ($prepayment !== null) {
            $mapped['prepayment'] = ['transfer' => JsValue::text($prepayment['transfer'] ?? null), 'online' => JsValue::truthy($prepayment['online'] ?? null)];
            if (is_array($prepayment['qr'] ?? null)) {
                $mapped['prepayment']['qr'] = $prepayment['qr'];
            }
        }
        if (JsValue::truthy($order['bank_transfer'] ?? null)) {
            $mapped['bankTransfer'] = true;
        }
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
     * @return array{items: list<array<string, mixed>>, eligibility: array{shipped: bool, open: bool, until: mixed, days: int, lines: list<array<string, mixed>>}}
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

        return ['items' => $items, 'eligibility' => ['shipped' => JsValue::truthy($found['shipped'] ?? null), 'open' => JsValue::truthy($found['open'] ?? null), 'until' => JsValue::truthy($found['until'] ?? null) ? $found['until'] : null, 'days' => is_int($found['days'] ?? null) ? $found['days'] : ReturnOptions::MIN_COOLING_OFF_DAYS, 'lines' => $lines]];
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
            'canWithdraw' => ($record['can_withdraw'] ?? true) === true,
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
                'leadText' => self::text($line['lead_text'] ?? null),
            ];
        }
        $shipments = [];
        foreach (is_array($fulfilment['shipments'] ?? null) ? $fulfilment['shipments'] : [] as $shipment) {
            $shipment = is_array($shipment) ? $shipment : [];
            $shipments[] = ['number' => $shipment['number'] ?? null, 'trackingCode' => self::text($shipment['tracking_code'] ?? null), 'shippedAt' => JsValue::truthy($shipment['shipped_at'] ?? null) ? $shipment['shipped_at'] : null];
        }

        return ['hasBackorder' => JsValue::truthy($fulfilment['has_backorder'] ?? null), 'lines' => $lines, 'shipments' => $shipments];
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
}
