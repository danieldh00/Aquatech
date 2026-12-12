<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderBook;
use App\Domains\WorkOrders\WorkOrderInvoicer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * DELETE /api/workorders/{workOrder}: deletes (soft, can be restored). With registrations, an invoice or Gereed only
 * with the right `planning`. The reservation of the material is released.
 */
final class DeleteWorkOrderController
{
    public function __invoke(Request $request, WorkOrder $workOrder, WorkOrderBook $book, WorkOrderInvoicer $invoicer, AuditLog $audit): Response
    {
        /** @var User $user */
        $user = $request->user();
        $book->delete($workOrder, $user, $user->hasRight('planning'), $invoicer->hasInvoice($workOrder->id));
        $audit->record('werkorder_verwijderd', $user->id, ['werkorder' => $workOrder->number]);

        return new Response(status: 204);
    }
}
