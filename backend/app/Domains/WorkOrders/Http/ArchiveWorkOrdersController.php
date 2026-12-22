<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/workorders/archive: puts work orders in the archive or brings them back (right `systeem.volledig`, at most 500 at a time).
 * Archiving does not change a work order, it only hides it from the list; an open one is skipped (finish or cancel it first).
 */
final class ArchiveWorkOrdersController
{
    public function __construct(private readonly AuditLog $audit) {}

    public function __invoke(ArchiveWorkOrdersRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();
        /** @var list<string> $ids */
        $ids = $request->collect('ids')->map(static fn (mixed $id): string => is_string($id) ? $id : '')->unique()->values()->all();
        $restore = (bool) ($data['restore'] ?? false);
        $query = WorkOrder::query()->whereIn('id', $ids)->whereNull('deleted_at');
        if ($restore) {
            $changed = $query->whereNotNull('archived_at')->update(['archived_at' => null]);
        } else {
            $changed = $query->whereNull('archived_at')->whereIn('status', [WorkOrder::DONE, WorkOrder::CANCELLED])->update(['archived_at' => now()]);
        }
        if ($changed > 0) {
            $this->audit->record($restore ? 'werkorders_archief_terug' : 'werkorders_gearchiveerd', $user->id, ['aantal' => $changed]);
        }

        return new JsonResponse(['changed' => $changed, 'skipped' => count($ids) - $changed]);
    }
}
