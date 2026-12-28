<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteFlow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/quotes/{quoteId}/restore: brings a deleted quote back. The route binding of a quote never finds a deleted
 * one, so this route takes the id.
 */
final class RestoreQuoteController
{
    public function __invoke(Request $request, string $quoteId, QuoteFlow $flow, QuoteAccess $access): JsonResponse
    {
        $quote = Quote::query()->select(Quote::COLUMNS)->whereKey($quoteId)->whereNotNull('deleted_at')->firstOrFail();
        $user = QuoteAccess::check($request, $quote);
        $flow->restore($quote, $user);

        return new JsonResponse($access->payload($quote->id, $user));
    }
}
