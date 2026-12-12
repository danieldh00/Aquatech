<?php

namespace App\Domains\Webshop\Accounts;

use App\Domains\Klanten\ShopCustomers;
use App\Models\User;

/**
 * What the shop gets to know about the signed-in account (ADR 0048): name, address, whether it is staff (button "Naar
 * het beheer") and the linked customer for prices and orders. Never rights, roles or security details.
 */
final class AccountData
{
    /**
     * @return array<string, mixed>
     */
    public static function of(User $user, ShopCustomers $customers): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'email_verified' => $user->email_verified_at !== null,
            'staff' => ! $customers->isCustomerAccount($user),
            'customer' => $customers->ofUser($user->id),
        ];
    }
}
