<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteFlow;
use App\Domains\Quotes\QuoteRefused;
use App\Domains\WorkOrders\QuoteWorkOrders;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Deletes a quote (the number stays taken). An accepted quote needs its number as `?confirm=`; a quote with an invoice
 * cannot go (archive it), nor an Installatie quote with a work order: that one needs the amount per post (ADR 0172).
 */
final class DeleteQuoteController
{
    public function __invoke(Request $request, Quote $quote, QuoteFlow $flow, QuoteAccess $access, QuoteWorkOrders $workOrders): Response
    {
        $user = QuoteAccess::check($request, $quote);
        $hasInvoice = $access->hasInvoice($quote);
        if (! $hasInvoice && $quote->kind === Quote::INSTALLATION && $workOrders->exists($quote->id)) {
            throw QuoteRefused::text('has_work_order');
        }
        $confirm = $request->query('confirm');
        $flow->delete($quote, is_string($confirm) ? $confirm : null, $hasInvoice, $user);

        return new Response(null, 204);
    }
}
