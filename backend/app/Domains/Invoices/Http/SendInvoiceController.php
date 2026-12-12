<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceBook;
use App\Domains\Invoices\InvoiceSender;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Mails a final invoice with the PDF attached (queued).
 */
final class SendInvoiceController
{
    public function __invoke(SendInvoiceRequest $request, Invoice $invoice, InvoiceSender $sender, InvoiceBook $book): JsonResponse
    {
        $user = $request->user();
        $subject = $request->filled('subject') ? $request->string('subject')->toString() : null;
        $text = $request->filled('text') ? $request->string('text')->toString() : null;
        $sender->send($invoice, $request->string('to')->toString(), $subject, $text, $user instanceof User ? $user : null);

        return new JsonResponse(ShowInvoiceController::payload($book->fresh($invoice->id)));
    }
}
