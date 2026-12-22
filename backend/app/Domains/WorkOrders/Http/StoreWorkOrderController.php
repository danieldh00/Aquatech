<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\WorkOrders\QuoteSource;
use App\Domains\WorkOrders\WorkLog;
use App\Domains\WorkOrders\WorkOrderBook;
use App\Domains\WorkOrders\WorkOrderInvoicer;
use App\Domains\WorkOrders\WorkOrderRefused;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/workorders: a work order from an accepted quote (`quote_id`), or on its own (a repair, maintenance).
 * Planning fields only with the right `planning`.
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
        $quoteId = $request->quoteId();
        if ($quoteId !== null) {
            $quote = $quotes->forWorkOrder($quoteId);
            if ($quote === null) {
                throw WorkOrderRefused::because('quote_not_found');
            }
            $workOrder = $book->fromQuote($quote, $input, $user);
        } else {
            $workOrder = $book->standalone($input, $user);
        }
        $audit->record('werkorder_aangemaakt', $user->id, ['werkorder' => $workOrder->number, 'offerte' => $workOrder->quote_number]);

        return new JsonResponse(ShowWorkOrderController::payload($request, $workOrder, $log, $invoicer), 201);
    }
}
