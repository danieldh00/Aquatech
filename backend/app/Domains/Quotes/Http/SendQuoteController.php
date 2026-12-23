<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use App\Domains\Quotes\QuoteSender;
use Illuminate\Http\JsonResponse;

/**
 * Mails the quote with the link and the PDF (queued); makes the link when there is none.
 */
final class SendQuoteController
{
    public function __invoke(SendQuoteRequest $request, Quote $quote, QuoteBook $book, QuoteSender $sender, QuoteAccess $access): JsonResponse
    {
        $user = QuoteAccess::check($request, $quote);
        $subject = $request->filled('subject') ? $request->string('subject')->toString() : null;
        $text = $request->filled('text') ? $request->string('text')->toString() : null;
        $sender->send($book->fresh($quote->id), $request->string('to')->toString(), $subject, $text, $user);

        return new JsonResponse($access->payload($quote->id, $user));
    }
}
