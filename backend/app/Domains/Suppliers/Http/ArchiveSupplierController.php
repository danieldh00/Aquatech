<?php

namespace App\Domains\Suppliers\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Archives a supplier. Its links to articles stay.
 */
final class ArchiveSupplierController
{
    public function __invoke(Request $request, Supplier $supplier, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $supplier->forceFill(['archived_at' => now()])->save();
        $audit->record('suppliers.archived', $actor->id, ['supplier' => $supplier->id]);
        $supplier->load('contacts');

        return new JsonResponse(SupplierData::detail($supplier));
    }
}
