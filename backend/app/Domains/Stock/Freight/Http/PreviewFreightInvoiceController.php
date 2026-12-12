<?php

namespace App\Domains\Stock\Freight\Http;

use App\Domains\Stock\Freight\FreightInvoices;
use Illuminate\Http\JsonResponse;

/**
 * Shows how a freight invoice would be spread over the chosen receipts; writes nothing.
 */
final class PreviewFreightInvoiceController
{
    public function __invoke(FreightInvoiceRequest $request, FreightInvoices $invoices): JsonResponse
    {
        $input = $request->invoice();

        return new JsonResponse(['amount_cents' => $input['amount_cents'], ...$invoices->plan($input['layer_ids'], $input['amount_cents'])]);
    }
}
