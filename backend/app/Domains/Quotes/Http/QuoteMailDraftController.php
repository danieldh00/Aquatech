<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use App\Domains\Quotes\QuoteSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The mail as it would go out: address, subject and text with the placeholders filled in.
 */
final class QuoteMailDraftController
{
    public function __invoke(Request $request, Quote $quote, QuoteBook $book, QuoteSender $sender): JsonResponse
    {
        QuoteAccess::check($request, $quote);

        return new JsonResponse($sender->draft($book->fresh($quote->id)));
    }
}
