<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceBook;
use Illuminate\Http\JsonResponse;

/**
 * Saves a draft; a final invoice gives 409 `locked`.
 */
final class UpdateInvoiceController
{
    public function __invoke(InvoiceRequest $request, Invoice $invoice, InvoiceBook $book): JsonResponse
    {
        return new JsonResponse(ShowInvoiceController::payload($book->update($invoice, $request->draft())));
    }
}
