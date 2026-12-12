<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceBook;
use App\Domains\Invoices\Pdf\InvoicePdf;
use Illuminate\Http\Response;

/**
 * The PDF of an invoice (also of a draft, marked "concept").
 */
final class InvoicePdfController
{
    public function __invoke(Invoice $invoice, InvoiceBook $book, InvoicePdf $pdf): Response
    {
        $full = $book->fresh($invoice->id);

        return new Response($pdf->render($full), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.InvoicePdf::fileName($full).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
