<?php

namespace App\Domains\Webshop\Http\OnAccount;

use App\Domains\Klanten\Http\AdminOnly;
use App\Domains\Webshop\OnAccount\OnAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/customers/{customer}/on-account: may this customer order on account, up to which amount, and what is open now.
 */
final class ShowOnAccountController
{
    public function __invoke(Request $request, string $customer, OnAccount $onAccount): JsonResponse
    {
        AdminOnly::orForbidden($request);
        $terms = $onAccount->terms($customer);
        abort_if($terms === null, 404);

        return new JsonResponse(['on_account' => [...$terms, ...$onAccount->position($customer)]], 200, ['Cache-Control' => 'no-store']);
    }
}
