<?php

namespace App\Domains\Auth;

use Illuminate\Support\Facades\DB;

/**
 * The open "choose a password" links of an address: the recovery link (broker `users`, one hour) and the invitation
 * (broker `invitations`, seven days). Each broker has its own table, so a link only works on its own route and only as
 * long as its mail promises. Once a password is chosen, every open link of that address stops working.
 */
final class PasswordTokens
{
    /** The brokers in config/auth.php that hand out links. */
    private const array BROKERS = ['users', 'invitations'];

    /** Withdraws every open link of the address. The framework's token tables have no tenant_id; the address is unique. */
    public static function forget(string $email): void
    {
        foreach (self::BROKERS as $broker) {
            DB::table(config()->string("auth.passwords.{$broker}.table"))->where('email', $email)->delete();
        }
    }
}
