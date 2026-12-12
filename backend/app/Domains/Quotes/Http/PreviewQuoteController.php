<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\QuoteBook;
use Illuminate\Http\JsonResponse;

/**
 * The totals of the editor content without saving (the SPA computes nothing, ADR 0016).
 */
final class PreviewQuoteController
{
    public function __invoke(QuoteRequest $request, QuoteBook $book): JsonResponse
    {
        return new JsonResponse($book->preview($request->draft()));
    }
}
