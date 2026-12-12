<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Customer;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Switches the sign-in of a customer on again.
 */
final class EnableCustomerLoginController
{
    public function __invoke(Request $request, Customer $customer, AuditLog $audit): JsonResponse
    {
        AdminOnly::orForbidden($request);
        /** @var User $actor */
        $actor = $request->user();
        $account = CustomerLogin::accountOf($customer);

        if ($account->isDisabled()) {
            $account->forceFill(['disabled_at' => null])->save();
            $audit->record('klanten.login_enabled', $actor->id, ['target' => $customer->id]);
        }

        return new JsonResponse(CustomerCard::of($request, $customer));
    }
}
