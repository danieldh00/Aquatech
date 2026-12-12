<?php

namespace App\Domains\Suppliers\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Adds a supplier with its contact persons, in one transaction.
 */
final class StoreSupplierController
{
    public function __invoke(SupplierRequest $request, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $supplier = DB::transaction(function () use ($request): Supplier {
            $supplier = Supplier::query()->create($request->values());
            $supplier->contacts()->createMany($request->contacts());

            return $supplier;
        });

        $audit->record('suppliers.created', $actor->id, ['supplier' => $supplier->id, 'name' => $supplier->name]);
        $supplier->load('contacts');

        return new JsonResponse(SupplierData::detail($supplier), 201);
    }
}
