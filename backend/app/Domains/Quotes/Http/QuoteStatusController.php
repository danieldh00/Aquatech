<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteFlow;
use Illuminate\Http\JsonResponse;

/**
 * A status change by a staff member (for example an acceptance by phone, which then locks the quote).
 */
final class QuoteStatusController
{
    public function __invoke(QuoteStatusRequest $request, Quote $quote, QuoteFlow $flow, QuoteAccess $access): JsonResponse
    {
        $user = QuoteAccess::check($request, $quote);
        $reason = $request->filled('reason') ? $request->string('reason')->toString() : null;
        $flow->setStatus($quote, $request->string('status')->toString(), $reason, $user);

        return new JsonResponse($access->payload($quote->id, $user));
    }
}
