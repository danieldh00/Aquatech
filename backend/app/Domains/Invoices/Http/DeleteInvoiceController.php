<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceBook;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Deletes a draft; a final invoice gives 409 (bewaarplicht).
 */
final class DeleteInvoiceController
{
    public function __invoke(Request $request, Invoice $invoice, InvoiceBook $book, AuditLog $audit): Response
    {
        $book->delete($invoice);
        $user = $request->user();
        $audit->record('factuur_concept_verwijderd', is_object($user) && is_string($user->id ?? null) ? $user->id : null, ['invoice' => $invoice->id]);

        return response()->noContent();
    }
}
