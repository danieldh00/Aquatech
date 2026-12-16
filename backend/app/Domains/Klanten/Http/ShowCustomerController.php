<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Klanten\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The customer card with the quotes, work orders and invoices of the customer, each part only with its own right.
 */
final class ShowCustomerController
{
    public function __invoke(Request $request, Customer $customer): JsonResponse
    {
        $customer->load('account');

        return new JsonResponse([...CustomerCard::of($request, $customer), ...CustomerCard::documents($request, $customer)]);
    }
}
