<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuotePriceUpdate;
use App\Domains\Quotes\QuoteRefused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Article prices that changed since they were put on a concept (Melding: TAK-0541): `show` counts them, `store` takes
 * today's prices over.
 */
final class QuotePricesController
{
    /**
     * @throws QuoteRefused
     */
    public function show(Request $request, Quote $quote, QuotePriceUpdate $prices): JsonResponse
    {
        QuoteAccess::check($request, $quote);

        return new JsonResponse($prices->difference($quote->load('lines')));
    }

    /**
     * @throws QuoteRefused
     */
    public function store(Request $request, Quote $quote, QuotePriceUpdate $prices, QuoteAccess $access): JsonResponse
    {
        $user = QuoteAccess::check($request, $quote);
        $prices->apply($quote->load('lines'), $user);

        return new JsonResponse($access->payload($quote->id, $user));
    }
}
