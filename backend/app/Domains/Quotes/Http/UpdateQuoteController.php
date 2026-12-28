<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use Illuminate\Http\JsonResponse;

/**
 * Replaces the content of a quote that is not locked (409 `locked` after an acceptance, 409 `changed_elsewhere` when it changed
 * since the screen loaded it).
 */
final class UpdateQuoteController
{
    public function __invoke(SaveQuoteRequest $request, Quote $quote, QuoteBook $book, QuoteAccess $access): JsonResponse
    {
        $user = QuoteAccess::check($request, $quote);
        $book->update($quote, $request->draft(), $request->version());

        return new JsonResponse($access->payload($quote->id, $user));
    }
}
