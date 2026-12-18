<?php

namespace App\Domains\Team;

use App\Domains\Settings\CompanyProfile;
use App\Domains\Webshop\Accounts\AccountMail;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use RuntimeException;

/**
 * Invites a user: a "wachtwoord instellen" mail with a one-time link to the SPA (ADR 0020). There are no
 * temporary passwords; an administrator never knows a user's password.
 */
final class Invitation
{
    /** Password broker with the longer validity for invitations (config/auth.php). */
    public const string BROKER = 'invitations';

    /** Path of the set-password screen in the SPA. */
    private const string PATH = '/app/wachtwoord-instellen';

    /** @param  User|null  $inviter  who sets the account up; named in the mail so the recipient knows the sender */
    public function send(User $user, ?User $inviter = null): void
    {
        $company = app(CompanyProfile::class)->get()['name'];
        Mail::to($user->email)->queue(new SetPasswordMail($user->name, $this->link($user), self::validDays(), $company, $inviter === null ? '' : $inviter->name));
    }

    /**
     * The invitation of a customer whose sign-in an employee set up: the same link, with the text the old app sent
     * customers (`account_uitnodiging`, AccountMailText) instead of the staff text.
     */
    public function sendCustomer(User $user, string $company): void
    {
        Mail::to($user->email)->queue(new AccountMail(AccountMail::INVITE, $user->name, $this->link($user), $company));
    }

    /**
     * A new one-time "wachtwoord instellen" link (an earlier link of this user stops working). Always from the
     * configured address of the application, never from the Host header of a request.
     */
    public function link(User $user): string
    {
        $token = self::broker()->createToken($user);

        return rtrim(config()->string('app.url'), '/').self::PATH.'?'.http_build_query(['token' => $token, 'email' => $user->email]);
    }

    public static function broker(): PasswordBroker
    {
        $broker = Password::broker(self::BROKER);
        if (! $broker instanceof PasswordBroker) {
            throw new RuntimeException('Password broker "invitations" is not configured.');
        }

        return $broker;
    }

    public static function validDays(): int
    {
        return max(1, intdiv(config()->integer('auth.passwords.'.self::BROKER.'.expire'), 60 * 24));
    }
}
