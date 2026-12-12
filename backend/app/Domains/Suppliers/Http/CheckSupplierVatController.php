<?php

namespace App\Domains\Suppliers\Http;

use App\Domains\Klanten\VatChecker;
use App\Domains\Klanten\VatNumber;
use App\Domains\Suppliers\Supplier;
use App\Domains\Suppliers\SupplierText;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Checks the stored VAT number of a supplier with VIES and keeps the result (geldig, ongeldig or onbereikbaar), the
 * moment and the name VIES knows. Nothing else of the supplier changes.
 */
final class CheckSupplierVatController
{
    public function __invoke(Supplier $supplier, VatChecker $vat): JsonResponse
    {
        $number = VatNumber::normalize($supplier->vat_no);
        if (! VatNumber::isValid($number)) {
            throw ValidationException::withMessages(['vat_no' => [SupplierText::get('vat_unusable')]]);
        }
        $result = $vat->check($number);
        $supplier->forceFill([
            'vat_status' => $result->status,
            'vat_checked_at' => $result->checkedAt,
            'vat_name' => $result->name === '' ? null : $result->name,
        ])->save();
        $supplier->load('contacts');

        return new JsonResponse(SupplierData::detail($supplier), 200, ['Cache-Control' => 'no-store']);
    }
}
