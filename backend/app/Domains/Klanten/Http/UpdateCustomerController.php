<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\KlantenText;
use App\Domains\Klanten\VatChecker;
use App\Domains\Webshop\Accounts\BusinessDecisionNotice;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes a customer. Group and wholesale settings only by an administrator. The e-mail address of a customer who
 * can sign in is also the sign-in name: only an administrator changes it, and the account changes with it.
 */
final class UpdateCustomerController
{
    public function __invoke(UpdateCustomerRequest $request, Customer $customer, VatChecker $vat, AuditLog $audit, BusinessDecisionNotice $notice): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $customer->load('account');
        if ($customer->isArchived()) {
            throw ValidationException::withMessages(['customer' => [KlantenText::get('archived_locked')]]);
        }

        $fields = $request->customerFields();
        $wasRequested = $customer->business_requested_at !== null;
        $decision = $request->businessDecision();
        if ($decision !== null) {
            // The answer to a business request is a price change: only for beheer, and it decides the group.
            AdminOnly::orForbidden($request);
            $fields['customer_group'] = $decision === 'approve' ? Customer::BUSINESS : Customer::PRIVATE;
        }
        if ($wasRequested && $decision === null && $fields['customer_group'] === Customer::PRIVATE) {
            // The form does not show or send these for a private customer; they belong to the open request (Melding: TAK-0531).
            $fields = [...$fields, 'company_name' => $customer->company_name, 'kvk_number' => $customer->kvk_number, 'vat_number' => $customer->vat_number];
        }
        $pricing = [
            'customer_group' => $fields['customer_group'],
            'wholesale' => $request->wholesale(),
            'wholesale_discount_bp' => $request->wholesaleDiscount(),
        ];
        $pricingChanged = $pricing['customer_group'] !== $customer->customer_group
            || $pricing['wholesale'] !== $customer->wholesale
            || $pricing['wholesale_discount_bp'] !== $customer->wholesale_discount_bp;
        if ($pricingChanged) {
            AdminOnly::orForbidden($request);
        }

        $account = $customer->account;
        $emailChanged = $fields['email'] !== $customer->email;
        if ($account !== null && $emailChanged) {
            AdminOnly::orForbidden($request);
            $this->checkAccountEmail($fields['email'], $account);
        }
        $vatChanged = $fields['vat_number'] !== $customer->vat_number;

        DB::transaction(function () use ($customer, $fields, $pricing, $pricingChanged, $decision, $request, $account, $emailChanged): void {
            $customer->forceFill([
                ...$fields,
                ...$pricing,
                'reminders_off' => $request->remindersOff(),
                'auto_invoice' => $request->autoInvoice($customer->auto_invoice),
                // A decided group answers an open business request from the webshop.
                'business_requested_at' => $pricingChanged || $decision !== null ? null : $customer->business_requested_at,
            ])->save();
            if ($account !== null && $emailChanged) {
                $account->forceFill(['email' => $fields['email'], 'email_verified_at' => null])->save();
            }
        });
        if ($vatChanged) {
            $vat->recordOn($customer);
        }

        if ($decision !== null && $wasRequested) {
            // The customer hears the answer to the open request (not when the group was set without a request).
            $notice->send($customer->email, $customer->name, $decision === 'approve');
        }

        $audit->record('klanten.customer_updated', $actor->id, [
            'target' => $customer->id,
            'group' => $customer->customer_group,
            'wholesale' => $customer->wholesale,
            'email_changed' => $emailChanged,
        ]);

        return new JsonResponse(CustomerCard::of($request, $customer));
    }

    /**
     * The sign-in name may not be emptied and must be free among all accounts.
     */
    private function checkAccountEmail(?string $email, User $account): void
    {
        if ($email === null) {
            throw ValidationException::withMessages(['email' => [KlantenText::get('email_needed_for_login')]]);
        }
        if (User::query()->where('email', $email)->whereKeyNot($account->id)->exists()) {
            throw ValidationException::withMessages(['email' => [KlantenText::get('email_account_taken')]]);
        }
    }
}
