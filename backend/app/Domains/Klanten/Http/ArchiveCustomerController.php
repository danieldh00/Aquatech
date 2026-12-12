<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\KlantenText;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Moves a customer to the archive: out of the list and the pickers, nothing is deleted (retention duty). A customer
 * who can still sign in is refused; the sign-in is switched off first.
 */
final class ArchiveCustomerController
{
    public function __invoke(Request $request, Customer $customer, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $customer->load('account');

        $login = CustomerData::loginOf($customer);
        if ($login === CustomerData::LOGIN_ACTIVE || $login === CustomerData::LOGIN_INVITED) {
            throw ValidationException::withMessages(['customer' => [KlantenText::get('archive_has_login')]]);
        }
        if (! $customer->isArchived()) {
            $customer->forceFill(['archived_at' => now()])->save();
            $audit->record('klanten.customer_archived', $actor->id, ['target' => $customer->id]);
        }

        return new JsonResponse(CustomerCard::of($request, $customer));
    }
}
