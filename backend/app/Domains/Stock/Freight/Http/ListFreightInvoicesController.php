<?php

namespace App\Domains\Stock\Freight\Http;

use App\Domains\Stock\Freight\FreightInvoices;
use Illuminate\Http\JsonResponse;

/**
 * The booked freight invoices, newest first.
 */
final class ListFreightInvoicesController
{
    public function __invoke(FreightInvoices $invoices): JsonResponse
    {
        return new JsonResponse(['data' => $invoices->list()]);
    }
}
