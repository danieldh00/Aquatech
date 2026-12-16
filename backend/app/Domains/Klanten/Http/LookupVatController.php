<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Klanten\VatChecker;
use Illuminate\Http\JsonResponse;

/**
 * Looks up a VAT number with VIES for the customer form: the outcome and the company name VIES knows, so the form can
 * fill an empty field. Writes nothing.
 */
final class LookupVatController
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
