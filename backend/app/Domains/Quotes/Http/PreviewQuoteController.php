<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Installation\InstallationCalculator;
use App\Domains\Quotes\QuoteBook;
use App\Domains\Quotes\QuoteMargin;
use App\Domains\Settings\Modules;
use App\Domains\Team\SensitiveData;
use Illuminate\Http\JsonResponse;

/**
 * The totals of the editor content without saving (the SPA computes nothing, ADR 0016). With the right to margins and the
 * module Nacalculatie the same answer carries `margin` (ADR 0112): internal, never part of a quote, a PDF, a mail or the
 * public link, and never cached.
 */
final class PreviewQuoteController
{
    public function __invoke(QuoteRequest $request, QuoteBook $book, QuoteMargin $margin, Modules $modules): JsonResponse
    {
        $draft = $request->draft();
        $worked = $book->work($draft);
        ['quote' => $quote, 'lines' => $lines] = $worked;
        $data = QuoteBook::preview($worked, $draft);
        if (QuoteAccess::user($request)->hasRight(SensitiveData::MARGIN) && $modules->isOn('nacalculatie')) {
            $data['margin'] = $margin->of($lines, $quote->subtotal_cents, $quote->excl_cents, InstallationCalculator::travelOf($quote->installation));
        }

        return new JsonResponse($data, 200, ['Cache-Control' => 'no-store']);
    }
}
