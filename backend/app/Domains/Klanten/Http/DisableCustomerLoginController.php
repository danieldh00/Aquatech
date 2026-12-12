<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Customer;
use App\Domains\Team\UserAccess;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Switches off the sign-in of a customer: signing in is refused and every open session ends. The customer stays.
 */
final class DisableCustomerLoginController
{
    public function __invoke(Request $request, Customer $customer, UserAccess $access, AuditLog $audit): JsonResponse
    {
        AdminOnly::orForbidden($request);
        /** @var User $actor */
        $actor = $request->user();
        $account = CustomerLogin::accountOf($customer);

        if (! $account->isDisabled()) {
            $account->forceFill(['disabled_at' => now()])->save();
        }
        $sessions = $access->revoke($account);
        $audit->record('klanten.login_disabled', $actor->id, ['target' => $customer->id, 'sessions' => $sessions]);

        return new JsonResponse(CustomerCard::of($request, $customer));
    }
}
