<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteFlow;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/quotes/{quote}/follow-up: "Geen herinnering voor deze offerte" on or off (Melding: TAK-0541).
 */
final class QuoteReminderController
{
    public function __invoke(QuoteReminderRequest $request, Quote $quote, QuoteFlow $flow, QuoteAccess $access): JsonResponse
    {
        $user = QuoteAccess::check($request, $quote);
        $flow->muteFollowUp($quote, $request->boolean('off'), $user);

        return new JsonResponse($access->payload($quote->id, $user));
    }
}
