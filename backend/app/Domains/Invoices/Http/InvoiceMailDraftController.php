<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceSender;
use Illuminate\Http\JsonResponse;

/**
 * The mail as it would go out: address, subject and text with the placeholders filled in.
 */
final class InvoiceMailDraftController
{
    public function __invoke(Invoice $invoice, InvoiceSender $sender): JsonResponse
    {
        return new JsonResponse($sender->draft($invoice));
    }
}
