<?php

namespace App\Domains\Webshop\Accounts;

use App\Domains\Audit\AuditLog;
use App\Domains\Auth\PasswordRehash;
use App\Domains\Auth\PasswordTokens;
use App\Domains\Klanten\ShopCustomers;
use App\Domains\Webshop\Orders\ShopAddress;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * "Mijn profiel" of a webshop customer (Melding: TAK-0172): name and phone, a new e-mail address (confirmed through a
 * signed link to the new address, the old address gets a notice) and a new password (the current one is required;
 * every other shop session ends). Only for customer accounts: staff keep their profile in the app.
 *
 * The page reads the shop session from the browser's own httpOnly cookie, the same one the old storefront sets
 * (hub/backend/src/webshop/api-shop-accounts.js); over https only the `__Host-` variant counts.
 */
final class ShopProfile
{
    /** The cookie with the shop session (sps_…), over https with the prefix `__Host-`. */
    public const string COOKIE = 'aquatech_shopsessie';

    /** A link to confirm a new e-mail address is valid this long. */
    public const int EMAIL_CHANGE_HOURS = 24;

    public function __construct(
        private readonly ShopSessions $sessions,
        private readonly ShopCustomers $customers,
        private readonly AccountLinks $links,
        private readonly ShopAddress $shop,
        private readonly AuditLog $audit,
    ) {}

    /**
     * The shop session token from the cookie of this request.
     *
     * @param  Request  $request  The visitor's request.
     * @return string|null The token, or null without a valid-looking cookie.
     */
    public static function tokenOf(Request $request): ?string
    {
        $name = $request->isSecure() ? '__Host-'.self::COOKIE : self::COOKIE;
        // Read from the raw header: Laravel's cookie bag would try to decrypt it (the cookie is the storefront's, not ours).
        $value = null;
        foreach (explode(';', (string) $request->headers->get('cookie', '')) as $part) {
            [$key, $content] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === $name) {
                $value = $content;
            }
        }

        return is_string($value) && preg_match('/^'.preg_quote(ShopSession::PREFIX, '/').'[A-Za-z0-9]{20,100}$/', $value) === 1 ? $value : null;
    }

    /**
     * The signed-in account of this request (from the cookie), or null.
     *
     * @param  Request  $request  The visitor's request.
     * @return User|null The account, or null when nobody is signed in in the shop.
     */
    public function userOf(Request $request): ?User
    {
        // Only the cookie counts: a header X-Shop-Session sent by the browser itself is never trusted here.
        $request->headers->remove(ShopSessions::HEADER);
        $token = self::tokenOf($request);
        if ($token === null) {
            return null;
        }
        $request->headers->set(ShopSessions::HEADER, $token);
        $user = $this->sessions->userOf($request);
        $request->headers->remove(ShopSessions::HEADER);

        return $user;
    }

    /**
     * Whether this account may use the profile in the shop: a customer account (staff use the app).
     *
     * @param  User  $user  The signed-in account.
     * @return bool True for a customer account.
     */
    public function isCustomer(User $user): bool
    {
        return $this->customers->isCustomerAccount($user);
    }

    /**
     * Saves name and phone, also on the customer card.
     *
     * @param  User  $user  The signed-in customer.
     * @param  string  $name  The new name.
     * @param  string|null  $phone  The new phone number, null to clear.
     */
    public function saveDetails(User $user, string $name, ?string $phone): void
    {
        $changed = array_keys(array_filter(['name' => $user->name !== $name, 'phone' => $user->phone !== $phone]));
        if ($changed === []) {
            return;
        }
        $card = DB::transaction(function () use ($user, $name, $phone, $changed): ?string {
            User::query()->whereKey($user->id)->update(['name' => $name, 'phone' => $phone, 'updated_at' => now()]);

            // Only what the customer changed: staff may have put another phone number on the card.
            return $this->customers->followAccount($user->id, array_intersect_key(['name' => $name, 'phone' => $phone], array_flip($changed)));
        });
        $user->name = $name;
        $user->phone = $phone;
        $this->audit->record('webshop.profile_updated', $user->id, ['fields' => implode(',', $changed), 'customer' => $card]);
    }

    /**
     * Whether a password is the account's current password. A password taken over from the old app gets a new hash.
     *
     * @param  User  $user  The signed-in customer.
     * @param  string  $password  The password the customer typed.
     * @return bool True when it matches.
     */
    public function checkPassword(User $user, string $password): bool
    {
        $hash = User::query()->whereKey($user->id)->value('password');
        if (! is_string($hash) || $password === '' || ! Hash::check($password, $hash)) {
            return false;
        }
        $full = User::query()->select(['id', 'password'])->whereKey($user->id)->first();
        if ($full !== null) {
            PasswordRehash::ifNeeded($full, $password);
        }

        return true;
    }

    /**
     * Sets a new password and ends every other shop session of the account (and "Ingelogd blijven" of the app); the
     * session of this request stays, so the customer stays signed in here.
     *
     * @param  User  $user  The signed-in customer.
     * @param  string  $password  The new password.
     * @param  Request  $request  The request, for its own session.
     * @return int The number of other sessions that ended.
     */
    public function changePassword(User $user, string $password, Request $request): int
    {
        $token = self::tokenOf($request);
        $ended = DB::transaction(function () use ($user, $password, $token): int {
            $full = User::query()->select(['id', 'email', 'password', 'remember_token', 'must_change_password'])->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $full->forceFill(['password' => $password, 'must_change_password' => false, 'remember_token' => Str::random(60)])->save();
            PasswordTokens::forget($full->email);

            $others = ShopSession::query()->where('user_id', $user->id);
            if ($token !== null) {
                $others->where('token_hash', '!=', hash('sha256', $token));
            }

            $count = $others->delete();

            return is_int($count) ? $count : 0;
        });
        $this->audit->record('webshop.password_changed', $user->id, ['ended_sessions' => $ended]);

        return $ended;
    }

    /**
     * Whether another account already uses this address, or it is on the card of another customer.
     *
     * @param  User  $user  The signed-in customer.
     * @param  string  $email  The new address, lower case.
     * @return bool True when taken.
     */
    public function emailTaken(User $user, string $email): bool
    {
        return User::query()->whereRaw('lower(email) = ?', [$email])->whereKeyNot($user->id)->exists() || $this->customers->emailOnOtherCard($user->id, $email);
    }

    /**
     * Starts an e-mail change: a link to the new address, a notice to the old one. Without mail (or without the web
     * address of the shop) the address changes straight away and counts as not confirmed, as with registering then.
     *
     * @param  User  $user  The signed-in customer.
     * @param  string  $email  The new address, lower case.
     * @return bool|null True when a confirmation link was sent; false when the address was changed directly; null when
     *                   someone else just took it.
     */
    public function requestEmailChange(User $user, string $email): ?bool
    {
        $base = $this->shop->base();
        if ($base === null || ! $this->links->canMail()) {
            try {
                $this->changeEmail($user, $email, confirmed: false);
            } catch (UniqueConstraintViolationException) {
                return null;
            }
            $user->email = $email;

            return false;
        }
        $expires = now()->addHours(self::EMAIL_CHANGE_HOURS)->getTimestamp();
        $url = $base.'account/profiel/e-mail/?'.http_build_query([
            'id' => $user->id,
            'email' => $email,
            'exp' => $expires,
            'sig' => self::signature($user->id, $user->email, $email, $expires),
        ]);
        Mail::to($email)->queue(new AccountMail(AccountMail::EMAIL_CHANGE, $user->name, $url));
        Mail::to($user->email)->queue(new AccountMail(AccountMail::EMAIL_CHANGE_NOTICE, $user->name, $base.'account/profiel/'));
        $this->audit->record('webshop.email_change_requested', $user->id, ['domain' => self::domainOf($email)]);

        return true;
    }

    /**
     * Checks a link from the mail: genuine, not expired, for the current address of the account.
     *
     * @param  string  $userId  The account in the link.
     * @param  string  $email  The new address in the link.
     * @param  int  $expires  The end time in the link.
     * @param  string  $signature  The signature in the link.
     * @return User|null The account, or null when the link is not valid (anymore).
     */
    public function linkUser(string $userId, string $email, int $expires, string $signature): ?User
    {
        if (preg_match('/^[0-9a-f-]{36}$/i', $userId) !== 1 || $expires < now()->getTimestamp() || strlen($email) > 254) {
            return null;
        }
        $user = User::query()->select(['id', 'name', 'email', 'role_id', 'disabled_at'])->whereKey($userId)->first();
        if ($user === null || $user->isDisabled() || ! $this->customers->isCustomerAccount($user)) {
            return null;
        }

        return hash_equals(self::signature($user->id, $user->email, $email, $expires), $signature) ? $user : null;
    }

    /**
     * Applies a confirmed e-mail change. The old link stops working, because the signature covers the old address.
     *
     * @param  User  $user  The account of the link.
     * @param  string  $email  The new address, lower case.
     * @return bool False when another account or customer card took the address in the meantime.
     */
    public function confirmEmailChange(User $user, string $email): bool
    {
        if ($this->emailTaken($user, $email)) {
            return false;
        }
        try {
            $this->changeEmail($user, $email, confirmed: true);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /**
     * Changes the address of the account and of its customer card in one go: orders go to the first, quotes, invoices and
     * reminders to the second.
     */
    private function changeEmail(User $user, string $email, bool $confirmed): void
    {
        $card = DB::transaction(function () use ($user, $email, $confirmed): ?string {
            User::query()->whereKey($user->id)->update(['email' => $email, 'email_verified_at' => $confirmed ? now() : null, 'updated_at' => now()]);

            return $this->customers->followAccount($user->id, ['email' => $email]);
        });
        $this->audit->record('webshop.email_changed', $user->id, ['confirmed' => $confirmed, 'previous_domain' => self::domainOf($user->email), 'customer' => $card]);
    }

    /**
     * The signature of an e-mail change link: HMAC with the app key over account, old address, new address and end time.
     */
    private static function signature(string $userId, string $currentEmail, string $newEmail, int $expires): string
    {
        return hash_hmac('sha256', 'shop-email-change|'.$userId.'|'.strtolower($currentEmail).'|'.strtolower($newEmail).'|'.$expires, config()->string('app.key'));
    }

    /** Only the domain of an address goes into the audit log, never the address itself. */
    private static function domainOf(string $email): string
    {
        return Str::after($email, '@');
    }
}
