<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\WorkOrders\WorkOrderBook;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * DELETE /api/admin/workorders/{id}: wipes a work order for good, with photos, hours and material (right `systeem.volledig`).
 * Also works on an already deleted work order. The number stays reserved.
 */
final class PurgeWorkOrderController
{
    public function __invoke(Request $request, string $workOrderId, WorkOrderBook $book, AuditLog $audit): Response
    {
        /** @var User $user */
        $user = $request->user();
        $wiped = $book->purge($workOrderId, $user);
        $audit->record('werkorder_gewist', $user->id, ['werkorder' => $wiped->number]);

        return new Response(status: 204);
    }
}
