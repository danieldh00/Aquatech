<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteFlow;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Deletes a quote (the number stays taken). An accepted quote needs its number as `?confirm=`; a quote with an invoice
 * cannot go (archive it).
 */
final class DeleteQuoteController
{
    public function __invoke(Request $request, Quote $quote, QuoteFlow $flow, QuoteAccess $access): Response
    {
        $user = QuoteAccess::check($request, $quote);
        $confirm = $request->query('confirm');
        $flow->delete($quote, is_string($confirm) ? $confirm : null, $access->hasInvoice($quote), $user);

        return new Response(null, 204);
    }
}
