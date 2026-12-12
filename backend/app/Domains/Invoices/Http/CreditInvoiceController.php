<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceLifecycle;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A draft credit note for what is not credited yet; an open draft credit is returned again.
 */
final class CreditInvoiceController
{
    public function __invoke(Request $request, Invoice $invoice, InvoiceLifecycle $lifecycle): JsonResponse
    {
        $user = $request->user();

        return new JsonResponse(ShowInvoiceController::payload($lifecycle->credit($invoice, $user instanceof User ? $user : null)), 201);
    }
}
