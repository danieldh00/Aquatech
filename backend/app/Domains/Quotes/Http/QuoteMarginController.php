<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\QuoteBook;
use App\Domains\Quotes\QuoteMargin;
use Illuminate\Http\JsonResponse;

/**
 * The margin of the editor content (ADR 0112): per line and in total, after the discount. Internal: only with the
 * rights `offertes` and `nacalculatie` and while the module Nacalculatie is on (the route has `module:nacalculatie`);
 * never part of a quote, a PDF, a mail or the public link, and never cached.
 */
final class QuoteMarginController
{
    public function __invoke(QuoteRequest $request, QuoteBook $book, QuoteMargin $margin): JsonResponse
    {
        $draft = $request->draft();
        $totals = $book->preview($draft);

        return new JsonResponse($margin->of($draft['lines'] ?? [], $totals['subtotal_cents'], $totals['excl_cents']), 200, ['Cache-Control' => 'no-store']);
    }
}
