<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\KlantenText;
use App\Domains\Settings\CompanyProfile;
use App\Domains\Team\Invitation;
use App\Domains\Team\RoleLookup;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Gives a customer a sign-in (ADR 0022): the first time an account with the role klant is made and linked, then the
 * customer gets the "wachtwoord instellen" mail (ADR 0020). Sending again works as "wachtwoord kwijt". Administrators only.
 */
final class InviteCustomerController
{
    /** The default role of the kind klant (migration 0020). */
    private const string CUSTOMER_ROLE = 'klant';

    public function __invoke(Request $request, Customer $customer, RoleLookup $roles, Invitation $invitation, AuditLog $audit, CompanyProfile $company): JsonResponse
    {
        AdminOnly::orForbidden($request);
        /** @var User $actor */
        $actor = $request->user();
        $customer->load('account');

        if ($customer->isArchived()) {
            throw ValidationException::withMessages(['customer' => [KlantenText::get('archived_locked')]]);
        }
        $email = $customer->email;
        if ($email === null) {
            throw ValidationException::withMessages(['email' => [KlantenText::get('invite_needs_email')]]);
        }

        $account = $customer->account;
        if ($account !== null && $account->isDisabled()) {
            throw ValidationException::withMessages(['customer' => [KlantenText::get('invite_disabled')]]);
        }

        if ($account === null) {
            $roleId = $roles->idByKey(self::CUSTOMER_ROLE);
            if ($roleId === null) {
                throw ValidationException::withMessages(['customer' => [KlantenText::get('invite_no_role')]]);
            }
            if (User::query()->where('email', $email)->exists()) {
                throw ValidationException::withMessages(['email' => [KlantenText::get('email_account_taken')]]);
            }
            $account = DB::transaction(function () use ($customer, $email, $roleId): User {
                $user = new User;
                $user->forceFill([
                    'name' => $customer->name,
                    'email' => $email,
                    'phone' => $customer->phone,
                    'role_id' => $roleId,
                    // Nobody knows this value: the account is unusable until the customer sets a password with the link.
                    'password' => Str::random(64),
                    'must_change_password' => true,
                ])->save();
                $customer->forceFill(['user_id' => $user->id])->save();

                return $user;
            });
            $customer->setRelation('account', $account);
        }

        $invitation->sendCustomer($account, $company->get()['name']);
        $audit->record('klanten.customer_invited', $actor->id, ['target' => $customer->id]);

        return new JsonResponse([...CustomerCard::of($request, $customer), 'message' => KlantenText::get('invite_sent')]);
    }
}
