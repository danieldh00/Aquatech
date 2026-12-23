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
        $draft = $request->draft();
        // A deposit is only settled by the invoice made from its quote or order, never by a line typed here.
        $draft['lines'] = array_map(static fn (array $line): array => [...$line, 'is_deposit' => false], $draft['lines'] ?? []);
        $invoice = $book->create($draft, ['source' => 'handmatig'], is_object($user) && is_string($user->id ?? null) ? $user->id : null);

        return new JsonResponse(ShowInvoiceController::payload($invoice), 201);
    }
}
