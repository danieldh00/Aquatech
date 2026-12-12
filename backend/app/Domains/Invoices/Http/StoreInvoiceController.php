<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\InvoiceBook;
use Illuminate\Http\JsonResponse;

/**
 * Creates a draft invoice (a loose sale or a manual invoice).
 */
final class StoreInvoiceController
{
    public function __invoke(InvoiceRequest $request, InvoiceBook $book): JsonResponse
    {
        $user = $request->user();
        $invoice = $book->create($request->draft(), ['source' => 'handmatig'], is_object($user) && is_string($user->id ?? null) ? $user->id : null);

        return new JsonResponse(ShowInvoiceController::payload($invoice), 201);
    }
}
