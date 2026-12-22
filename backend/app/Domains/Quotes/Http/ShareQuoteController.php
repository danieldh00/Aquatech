<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteFlow;
use App\Domains\Quotes\QuoteLink;
use App\Domains\Quotes\QuoteRefused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Makes the public link (POST) or withdraws it (DELETE). Making it turns a concept into "verzonden".
 */
final class ShareQuoteController
{
    public function __invoke(Request $request, Quote $quote, QuoteFlow $flow, QuoteLink $link, QuoteAccess $access, AuditLog $audit): JsonResponse
    {
        $user = QuoteAccess::check($request, $quote);
        if ($request->isMethod('DELETE')) {
            $flow->unshare($quote);
            $audit->record('offerte_link_ingetrokken', $user->id, ['quote' => $quote->id, 'number' => $quote->number]);

            return new JsonResponse($access->payload($quote->id, $user));
        }
        if ($link->base() === '') {
            throw QuoteRefused::text('no_public_url');
        }
        if ($quote->status === Quote::REJECTED) {
            throw QuoteRefused::text('status_refused', ['status' => Quote::STATUSES[$quote->status]]);
        }
        $flow->share($quote);
        $audit->record('offerte_link_gemaakt', $user->id, ['quote' => $quote->id, 'number' => $quote->number]);

        return new JsonResponse($access->payload($quote->id, $user));
    }
}
