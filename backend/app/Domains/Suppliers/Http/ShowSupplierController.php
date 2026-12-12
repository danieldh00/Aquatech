<?php

namespace App\Domains\Suppliers\Http;

use App\Domains\Suppliers\Supplier;
use Illuminate\Http\JsonResponse;

/**
 * One supplier with all fields and its contact persons.
 */
final class ShowSupplierController
{
    public function __invoke(Supplier $supplier): JsonResponse
    {
        $supplier->load('contacts');

        return new JsonResponse(SupplierData::detail($supplier));
    }
}
