<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\KlantenText;
use App\Domains\Klanten\PersonData\PersonDataService;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Erases a customer on request (AVG): the record becomes an empty, archived shell, the sign-in account is closed and
 * every other domain anonymises what it holds, except what the retention duty protects. Cannot be undone, so: only
 * an administrator, with the password again and the customer's name typed, never while something is still open.
 */
final class AnonymizeCustomerController
{
    public function __invoke(AnonymizeCustomerRequest $request, Customer $customer, PersonDataService $personData, AuditLog $audit): JsonResponse
    {
        AdminOnly::orForbidden($request);
        /** @var User $actor */
        $actor = $request->user();

        if (! Hash::check($request->string('password')->toString(), $actor->password)) {
            $audit->record('klanten.customer_erase_refused', $actor->id, ['target' => $customer->id, 'reason' => 'password']);
            throw ValidationException::withMessages(['password' => [KlantenText::get('erase_password_wrong')]]);
        }
        if ($customer->isAnonymized()) {
            throw ValidationException::withMessages(['customer' => [KlantenText::get('already_erased')]]);
        }
        $blockers = $personData->blockers($customer);
        if ($blockers !== []) {
            throw ValidationException::withMessages(['customer' => $blockers]);
        }

        $counts = $personData->anonymize($customer);
        $audit->record('klanten.customer_erased', $actor->id, ['target' => $customer->id, ...$counts]);

        $customer->refresh()->load('account');

        return new JsonResponse([...CustomerCard::of($request, $customer), 'counts' => $counts]);
    }
}
