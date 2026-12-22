<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Installation\InstallationCalculator;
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
        ['quote' => $quote, 'lines' => $lines] = $book->work($request->draft());

        return new JsonResponse($margin->of($lines, $quote->subtotal_cents, $quote->excl_cents, InstallationCalculator::travelOf($quote->installation)), 200, ['Cache-Control' => 'no-store']);
    }
}
