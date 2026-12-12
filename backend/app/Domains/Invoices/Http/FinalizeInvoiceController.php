<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceLifecycle;
use App\Domains\Invoices\InvoiceSender;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Makes a draft final (number, debtor, stock); with "automatisch versturen" on it is mailed right away.
 */
final class FinalizeInvoiceController
{
    public function __invoke(Request $request, Invoice $invoice, InvoiceLifecycle $lifecycle, InvoiceSender $sender): JsonResponse
    {
        $user = $request->user();
        $actor = $user instanceof User ? $user : null;
        $final = $lifecycle->finalize($invoice, $actor);
        $sender->autoSend($final, $actor);

        return new JsonResponse(ShowInvoiceController::payload($final->refresh()->load('lines')));
    }
}
