<?php

namespace App\Domains\Stock\Freight\Http;

use App\Domains\Stock\Freight\FreightInvoices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The receipts a freight invoice can belong to (`q` searches, `all=1` also those with an invoice).
 */
final class ListFreightLayersController
{
    public function __invoke(Request $request, FreightInvoices $invoices): JsonResponse
    {
        $search = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 80);

        return new JsonResponse(['data' => $invoices->candidates($search, $request->query('all') === '1')]);
    }
}
