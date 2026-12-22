<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use App\Domains\Quotes\QuoteInvoicer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * A draft invoice from an accepted quote (POST …/invoice), or its deposit invoice (POST …/deposit-invoice). Needs the
 * right `facturen` as well.
 */
final class InvoiceQuoteController
{
    public function __invoke(Request $request, Quote $quote, QuoteBook $book, QuoteInvoicer $invoicer, AuditLog $audit): JsonResponse
    {
        $user = QuoteAccess::check($request, $quote);
        if (! $user->hasRight('facturen.bewerken')) {
            throw new AccessDeniedHttpException;
        }
        $deposit = str_ends_with($request->path(), 'deposit-invoice');
        $full = $book->fresh($quote->id);
        $invoiceId = $deposit ? $invoicer->depositInvoice($full, $user->id) : $invoicer->invoice($full, $user->id);
        $audit->record($deposit ? 'offerte_aanbetalingsfactuur' : 'offerte_gefactureerd', $user->id, ['quote' => $quote->id, 'number' => $quote->number, 'invoice' => $invoiceId]);

        return new JsonResponse(['invoice_id' => $invoiceId], 201);
    }
}
