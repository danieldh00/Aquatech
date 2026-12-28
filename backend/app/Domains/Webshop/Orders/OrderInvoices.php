<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Invoices\WebOrderInvoiceDocuments;
use Illuminate\Container\Attributes\Bind;

/**
 * The invoice of a webshop order as the shop shows it to its customer (ADR 0091): read-only, only a final or paid
 * invoice, never a draft or a credit. The domain Facturen implements this interface (WebOrderInvoiceDocuments).
 */
#[Bind(WebOrderInvoiceDocuments::class)]
interface OrderInvoices
{
    /**
     * Number, date and status of the final invoice of the order, or null when there is none (yet).
     *
     * @return array{number: string, date: string, status: string, total_cents: int}|null
     */
    public function finalFor(string $orderId): ?array;

    /**
     * The PDF of the final invoice of the order, or null when there is none (yet).
     *
     * @return array{name: string, body: string}|null
     */
    public function pdfFor(string $orderId): ?array;

    /**
     * Whether the order has an additional invoice (for a change of a paid order, TAK-0041) that is not paid yet: a
     * draft or an open final invoice. Picking of a prepaid order waits for it (TAK-0042).
     */
    public function hasOpenSupplement(string $orderId): bool;

    /**
     * The changes of the order that have their own additional invoice (final or not): what those added was not in the first payment.
     *
     * @return list<string>
     */
    public function supplementedChanges(string $orderId): array;
}
