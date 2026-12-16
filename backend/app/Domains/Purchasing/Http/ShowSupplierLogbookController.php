<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Suppliers\Supplier;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/purchasing/suppliers/{supplier}/logbook: the logbook of a supplier (Melding: TAK-0036): conversations,
 * status buttons, date changes and photos of all its orders and the conversations on the supplier itself. Read only,
 * right voorraad (the pc supplier screen and the mobile app). A supplier of another organisation is a 404.
 */
final class ShowSupplierLogbookController
{
    public function __invoke(Supplier $supplier, TimelineData $data): JsonResponse
    {
        return new JsonResponse($data->ofSupplier($supplier), 200, ['Cache-Control' => 'no-store']);
    }
}
