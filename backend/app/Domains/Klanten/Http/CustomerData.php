<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Klanten\Customer;

/**
 * The fields of a customer the API returns. Never the whole model and never data of the linked account beyond its
 * status. Expects the relation `account` to be loaded.
 */
final class CustomerData
{
    /** The customer has no sign-in account. */
    public const string LOGIN_NONE = 'geen';

    /** Invited: the customer has not chosen a password yet. */
    public const string LOGIN_INVITED = 'uitgenodigd';

    public const string LOGIN_ACTIVE = 'actief';

    public const string LOGIN_DISABLED = 'uitgeschakeld';

    /**
     * @return array{id: string, name: string, company_name: string|null, email: string|null, phone: string|null, address: string|null, customer_group: string, kvk_number: string|null, vat_number: string|null, vat_check: array{status: string, checked_at: string|null, name: string|null}|null, business_requested: bool, wholesale: bool, wholesale_discount_bp: int, quote_kind: string, payment_days: int|null, document_language: string, reminders_off: bool, auto_invoice: bool, login: string, archived: bool, anonymized: bool, archived_at: string|null, created_at: string|null}
     */
    public static function from(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'company_name' => $customer->company_name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'address' => $customer->address,
            'customer_group' => $customer->customer_group,
            'kvk_number' => $customer->kvk_number,
            'vat_number' => $customer->vat_number,
            'vat_check' => $customer->vat_status === null ? null : [
                'status' => $customer->vat_status,
                'checked_at' => $customer->vat_checked_at?->toIso8601ZuluString(),
                'name' => $customer->vat_name,
            ],
            'business_requested' => $customer->business_requested_at !== null,
            'wholesale' => $customer->wholesale,
            'wholesale_discount_bp' => $customer->wholesale_discount_bp,
            'quote_kind' => $customer->quote_kind,
            'payment_days' => $customer->payment_days,
            'document_language' => $customer->document_language,
            'reminders_off' => $customer->reminders_off,
            'auto_invoice' => $customer->auto_invoice,
            'login' => self::loginOf($customer),
            'archived' => $customer->isArchived(),
            'anonymized' => $customer->isAnonymized(),
            'archived_at' => $customer->archived_at?->toIso8601ZuluString(),
            'created_at' => $customer->created_at?->toIso8601ZuluString(),
        ];
    }

    public static function loginOf(Customer $customer): string
    {
        $account = $customer->user_id === null ? null : $customer->account;
        if ($account === null) {
            return self::LOGIN_NONE;
        }
        if ($account->isDisabled()) {
            return self::LOGIN_DISABLED;
        }

        return $account->must_change_password ? self::LOGIN_INVITED : self::LOGIN_ACTIVE;
    }
}
