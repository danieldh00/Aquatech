<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\InvoiceBook;
use Illuminate\Http\JsonResponse;

/**
 * The totals of a draft without saving it: the screen shows them while typing (ADR 0016: the SPA computes nothing).
 */
final class PreviewInvoiceController
{
    public function __invoke(InvoiceRequest $request, InvoiceBook $book): JsonResponse
    {
        return new JsonResponse($book->preview($request->draft()));
    }
}
