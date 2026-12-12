<?php

namespace App\Domains\Suppliers\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Changes a supplier; the contact persons are replaced by the list in the request.
 */
final class UpdateSupplierController
{
    public function __invoke(SupplierRequest $request, Supplier $supplier, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        DB::transaction(function () use ($request, $supplier): void {
            $supplier->fill($request->values())->save();
            $supplier->contacts()->delete();
            $supplier->contacts()->createMany($request->contacts());
        });

        $audit->record('suppliers.updated', $actor->id, ['supplier' => $supplier->id, 'name' => $supplier->name]);
        $supplier->load('contacts');

        return new JsonResponse(SupplierData::detail($supplier));
    }
}
