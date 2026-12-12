<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\PersonData\PersonDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What stops a customer from being erased now (open orders and the like). Reads only. Administrators only.
 */
final class AnonymizePreviewController
{
    public function __invoke(Request $request, Customer $customer, PersonDataService $personData): JsonResponse
    {
        AdminOnly::orForbidden($request);

        return (new JsonResponse([
            'anonymized' => $customer->isAnonymized(),
            'blockers' => $personData->blockers($customer),
        ]))->header('Cache-Control', 'no-store');
    }
}
