<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Bulk\BulkSupplier;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/** Links a supplier to a selection of articles, or with `preview` only shows what would change (Melding: TAK-0673). */
final class BulkSupplierController
{
    public function __invoke(BulkSupplierRequest $request, BulkSupplier $suppliers, AuditLog $audit): JsonResponse
    {
        $mode = $request->string('mode')->toString();
        if ($request->boolean('preview')) {
            return new JsonResponse($suppliers->preview($request->ids(), $request->supplierId(), $mode));
        }
        /** @var User $actor */
        $actor = $request->user();
        $done = $suppliers->apply($request->ids(), $request->supplierId(), $mode);
        $audit->record('articles.bulk_supplier', $actor->id, ['supplier' => $request->supplierId(), 'mode' => $mode, 'done' => $done]);

        return new JsonResponse(['done' => $done]);
    }
}
