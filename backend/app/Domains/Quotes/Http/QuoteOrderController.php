<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteOrderConverter;
use App\Domains\Webshop\Orders\OrderConfirmations;
use App\Domains\Webshop\Orders\QuoteOrderPlacer;
use App\Domains\WorkOrders\Listeners\WorkOrderOnAcceptance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Throwable;

/**
 * Offerte omzetten naar bestelling (ADR 0129, TAK-0144). GET /api/quotes/{quote}/order: the orders made from the quote
 * and, per line, what is still open. POST: an accepted quote, or the chosen lines and quantities of it, becomes a sales
 * order; only for an administrator (right `beheer`), as in the old app. The labour goes to a work order (made when there
 * is none) and the customer gets the order confirmation with the thanks for the acceptance, unless `mail` is off.
 * Answers with the order and the articles that wait for stock.
 */
final class QuoteOrderController
{
    public function show(Request $request, Quote $quote, QuoteOrderPlacer $orders, QuoteOrderConverter $converter): JsonResponse
    {
        $user = QuoteAccess::check($request, $quote);
        $list = $orders->ordersOf($quote->id);
        $open = $user->hasRight('verkooporders.inzien') && $quote->status === Quote::ACCEPTED ? $converter->openLines($quote) : null;

        return new JsonResponse([
            'order' => $list === [] ? null : ['id' => $list[0]['id'], 'number' => $list[0]['number'], 'status' => $list[0]['status']],
            'orders' => $list,
            'open' => $open,
        ]);
    }

    public function store(ConvertQuoteRequest $request, Quote $quote, QuoteOrderConverter $converter, WorkOrderOnAcceptance $workOrders, OrderConfirmations $confirmations, AuditLog $audit): JsonResponse
    {
        $user = QuoteAccess::check($request, $quote);
        if (! $user->hasRight('verkooporders.bewerken')) {
            throw new AccessDeniedHttpException;
        }
        $result = $converter->convert($quote, $user, $request->selection());
        $order = $result['order'];
        if ($result['labour']) {
            // The labour of the quote on a work order; an existing work order of the quote stays as it is.
            try {
                $workOrders->create($quote->id, $user->id, true);
            } catch (Throwable $exception) {
                report($exception);
                $audit->record('werkorder_automatisch_mislukt', $user->id, ['quote' => $quote->id, 'fout' => $exception::class]);
            }
        }
        if ($request->mails()) {
            $confirmations->sendForQuote($order->id, $quote->number, online: false);
        }

        return new JsonResponse([
            'order' => ['id' => $order->id, 'number' => $order->number, 'status' => $order->status, 'total_incl_cents' => $order->total_incl_cents],
            'shortages' => $result['shortages'],
        ], 201);
    }
}
