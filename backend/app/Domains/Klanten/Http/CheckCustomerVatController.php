<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\KlantenText;
use App\Domains\Klanten\VatChecker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Checks the stored VAT number of a customer with VIES again and keeps the result (geldig, ongeldig or onbereikbaar).
 */
final class CheckCustomerVatController
{
    public function __invoke(Request $request, Customer $customer, VatChecker $vat): JsonResponse
    {
        if ($customer->vat_number === null) {
            throw ValidationException::withMessages(['vat_number' => [KlantenText::get('vat_missing')]]);
        }
        $vat->recordOn($customer);
        $customer->load('account');

        return new JsonResponse(CustomerCard::of($request, $customer));
    }
}
