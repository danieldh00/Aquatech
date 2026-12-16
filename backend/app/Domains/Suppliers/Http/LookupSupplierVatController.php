<?php

namespace App\Domains\Suppliers\Http;

use App\Domains\Klanten\Http\LookupVatRequest;
use App\Domains\Klanten\VatChecker;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/suppliers/vat-lookup: looks up a VAT number with VIES for the supplier form, also for a supplier that is not
 * saved yet: the outcome with the name and address VIES knows, so the form can fill empty fields. Writes nothing.
 */
final class LookupSupplierVatController
{
    public function __invoke(LookupVatRequest $request, VatChecker $vat): JsonResponse
    {
        $result = $vat->check($request->vatNumber());

        return new JsonResponse([
            'vat_number' => $request->vatNumber(),
            'status' => $result->status,
            'checked_at' => $result->checkedAt->toIso8601ZuluString(),
            'name' => $result->name === '' ? null : $result->name,
            'address' => $result->address === '' ? null : $result->address,
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
