<?php

namespace App\Domains\Stock\Freight\Http;

use App\Domains\Stock\Files\StockFiles;
use App\Domains\Stock\Freight\FreightInvoices;
use Illuminate\Http\JsonResponse;

/**
 * The booked freight invoices, newest first, with the number of files of each.
 */
final class ListFreightInvoicesController
{
    public function __invoke(FreightInvoices $invoices, StockFiles $files): JsonResponse
    {
        $counts = $files->invoiceCounts();

        return new JsonResponse(['data' => array_map(static fn (array $invoice): array => [...$invoice, 'files' => $counts[$invoice['id']] ?? 0], $invoices->list())]);
    }
}
