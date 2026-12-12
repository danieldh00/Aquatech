<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\KlantenText;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * The sign-in account of a customer, for the routes that switch it off and on.
 */
final class CustomerLogin
{
    public static function accountOf(Customer $customer): User
    {
        $customer->load('account');
        $account = $customer->account;
        if ($account === null) {
            throw ValidationException::withMessages(['customer' => [KlantenText::get('login_missing')]]);
        }

        return $account;
    }
}
