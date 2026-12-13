<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteOrderConverter;
use App\Domains\Webshop\Orders\QuoteOrderPlacer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Offerte omzetten naar bestelling (ADR 0129). GET /api/quotes/{quote}/order: the order made from the quote, or null.
 * POST: an accepted quote becomes a webshop order; only for an administrator (right `beheer`), as in the old app.
 * Answers with the order and the articles that wait for stock.
 */
final class QuoteOrderController
{
    public function show(Request $request, Quote $quote, QuoteOrderPlacer $orders): JsonResponse
    {
        QuoteAccess::check($request, $quote);
        $order = $orders->orderOf($quote->id);

        return new JsonResponse(['order' => $order === null ? null : ['id' => $order->id, 'number' => $order->number, 'status' => $order->status]]);
    }

    public function store(Request $request, Quote $quote, QuoteOrderConverter $converter): JsonResponse
    {
        $user = QuoteAccess::check($request, $quote);
        if (! $user->hasRight('beheer')) {
            throw new AccessDeniedHttpException;
        }
        $result = $converter->convert($quote, $user);
        $order = $result['order'];

        return new JsonResponse([
            'order' => ['id' => $order->id, 'number' => $order->number, 'status' => $order->status, 'total_incl_cents' => $order->total_incl_cents],
            'shortages' => $result['shortages'],
        ], 201);
    }
}
