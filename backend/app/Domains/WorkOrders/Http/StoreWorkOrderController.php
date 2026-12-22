<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\WorkOrders\QuoteSource;
use App\Domains\WorkOrders\WorkLog;
use App\Domains\WorkOrders\WorkOrderBook;
use App\Domains\WorkOrders\WorkOrderData;
use App\Domains\WorkOrders\WorkOrderInvoicer;
use App\Domains\WorkOrders\WorkOrderRefused;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * POST /api/workorders: a work order from an accepted quote (`quote_id`), from a sales order (`order_id`), or on its own (a
 * repair, maintenance). An order that has a work order already answers 200 with that one. Planning fields only with
 * the right `planning`, prices only with the right to see project amounts.
 */
final class StoreWorkOrderController
{
    public function __invoke(WorkOrderRequest $request, WorkOrderBook $book, QuoteSource $quotes, AuditLog $audit, WorkLog $log, WorkOrderInvoicer $invoicer): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $input = $request->workOrderInput();
        if (! $user->hasRight('planning.bewerken')) {
            unset($input['planned_date'], $input['start_time'], $input['end_time'], $input['days'], $input['assignee_id']);
        }
        unset($input['status'], $input['revision']);
        if (! $user->hasRight(WorkOrderRequest::PRICES) && isset($input['data'])) {
            $input['data'] = WorkOrderData::withoutPrices($input['data']);
        }
        $quoteId = $request->quoteId();
        $orderId = $request->orderId();
        $status = 201;
        if ($orderId !== null) {
            if (! $user->hasRight('verkooporders.inzien')) {
                throw new AccessDeniedHttpException;
            }
            ['work_order' => $workOrder, 'existing' => $existing] = $book->fromOrder($orderId, $input, $user);
            $status = $existing ? 200 : 201;
        } elseif ($quoteId !== null) {
            if (! $user->hasRight('offertes.inzien')) {
                throw new AccessDeniedHttpException;
            }
            $quote = $quotes->forWorkOrder($quoteId);
            if ($quote === null || ($quote['owner_id'] !== $user->id && ! $user->hasRight('offertes.alle'))) {
                throw WorkOrderRefused::because('quote_not_found');
            }
            $workOrder = $book->fromQuote($quote, $input, $user);
        } else {
            $workOrder = $book->standalone($input, $user);
        }
        if ($status === 201) {
            $audit->record('werkorder_aangemaakt', $user->id, ['werkorder' => $workOrder->number, 'offerte' => $workOrder->quote_number, 'bestelling' => $workOrder->web_order_number]);
        }

        return new JsonResponse(ShowWorkOrderController::payload($request, $workOrder, $log, $invoicer), $status);
    }
}
