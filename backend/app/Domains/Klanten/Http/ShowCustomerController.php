<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Klanten\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The customer card. The quotes, work orders and invoices of the customer join here when those domains move.
 */
final class ShowCustomerController
{
    public function __invoke(Request $request, Customer $customer): JsonResponse
    {
        $customer->load('account');

        return new JsonResponse(CustomerCard::of($request, $customer));
    }
}
