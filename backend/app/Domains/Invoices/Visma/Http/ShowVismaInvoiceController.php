<?php

namespace App\Domains\Invoices\Visma\Http;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\Visma\VismaInvoice;
use Illuminate\Http\JsonResponse;

/**
 * Where one invoice stands in Visma.
 */
final class ShowVismaInvoiceController
{
    public function __invoke(Invoice $invoice): JsonResponse
    {
        $record = VismaInvoice::query()->select(VismaInvoice::COLUMNS)->where('invoice_id', $invoice->id)->first();

        return new JsonResponse(VismaInvoiceData::of($record));
    }
}
