<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Quote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One quote with its lines, link, answer and invoices.
 */
final class ShowQuoteController
{
    public function __invoke(Request $request, Quote $quote, QuoteAccess $access): JsonResponse
    {
        $user = QuoteAccess::check($request, $quote);

        return new JsonResponse($access->payload($quote->id, $user));
    }
}
