<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Klanten\KlantenText;
use App\Domains\Team\Rights;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Price-sensitive customer data (group, wholesale) and the sign-in of a customer are for administrators only: the
 * right `klanten` alone may maintain the address book, not give business prices or accounts (as in the old app).
 */
final class AdminOnly
{
    public static function may(Request $request): bool
    {
        $user = $request->user();

        return $user instanceof User && $user->hasRight(Rights::MANAGE);
    }

    public static function orForbidden(Request $request): void
    {
        abort_unless(self::may($request), 403, KlantenText::get('admin_only'));
    }
}
