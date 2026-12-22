<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteFlow;
use Illuminate\Http\JsonResponse;

/**
 * Archives a quote or takes it back from the archive.
 */
final class ArchiveQuoteController
{
    public function __invoke(ArchiveQuoteRequest $request, Quote $quote, QuoteFlow $flow, QuoteAccess $access): JsonResponse
    {
        $user = QuoteAccess::check($request, $quote);
        $flow->archive($quote, $request->boolean('archived'), $user);

        return new JsonResponse($access->payload($quote->id, $user));
    }
}
