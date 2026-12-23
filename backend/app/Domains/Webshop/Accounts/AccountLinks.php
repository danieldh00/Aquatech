<?php

namespace App\Domains\Webshop\Accounts;

use App\Domains\Klanten\ShopCustomers;
use App\Domains\Mail\MailAccount;
use App\Domains\Webshop\Orders\ShopAddress;
use App\Domains\Webshop\Storefront\Routes\ShopGate;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Timebox;
use RuntimeException;

/**
 * Links in the mails of shop accounts (ADR 0048), always on the web address of the shop from the settings, never from
 * the request. Confirming an address uses a signed link (HMAC with the app key over account, address and end time),
 * so changing the address makes an old link worthless; a new password uses Laravel's password broker.
 */
final class AccountLinks
{
    /** A confirmation link is valid this long. */
    public const int VERIFY_DAYS = 7;

    /** Opening a "nieuw wachtwoord" link is checked this often per visitor per quarter of an hour. */
    private const int RESET_VIEWS = 20;

    private const int RESET_WINDOW_SECONDS = 15 * 60;

    /**
     * How long that check always takes. Only an account with an open link costs a password hash check (about a quarter of a
     * second), so this stays well above that; else the time would tell which addresses have an account.
     */
    private const int RESET_MICROSECONDS = 700_000;

    public function __construct(private readonly ShopAddress $shop, private readonly MailAccount $mail, private readonly ShopCustomers $customers) {}

    /**
     * Confirming the address is required only when the shop can actually mail the link: mail is set up and the web
     * address of the shop is known (as in the old app: until then a new account can sign in straight away).
     */
    public function verificationRequired(): bool
    {
        return $this->canMail();
    }

    public function canMail(): bool
    {
        return $this->shop->base() !== null && $this->mail->source() !== 'none';
    }

    /** Queues the confirmation mail; false when the shop cannot mail now. */
    public function sendVerification(User $user): bool
    {
        $base = $this->shop->base();
        if ($base === null || ! $this->canMail()) {
            return false;
        }
        $expires = now()->addDays(self::VERIFY_DAYS)->getTimestamp();
        $url = $base.'e-mail-bevestigen/?'.http_build_query([
            'id' => $user->id,
            'exp' => $expires,
            'sig' => self::signature($user->id, $user->email, $expires),
        ]);
        Mail::to($user->email)->queue(new AccountMail(AccountMail::VERIFY, $user->name, $url));

        return true;
    }

    /** Queues the "nieuw wachtwoord" mail; false when the shop cannot mail now. */
    public function sendReset(User $user): bool
    {
        $base = $this->shop->base();
        if ($base === null || ! $this->canMail()) {
            return false;
        }
        $broker = Password::broker('users');
        if (! $broker instanceof PasswordBroker) {
            throw new RuntimeException('Password broker "users" is not configured.');
        }
        $token = $broker->createToken($user);
        $url = $base.'wachtwoord-herstellen/?'.http_build_query(['token' => $token, 'email' => $user->email]);
        Mail::to($user->email)->queue(new AccountMail(AccountMail::RESET, $user->name, $url));

        return true;
    }

    /**
     * Whether a "nieuw wachtwoord" link still works. No for every other reason alike (used, expired, no account, no
     * customer) and always equally slow, so the page never tells whether an account exists. Above the limit the answer
     * is yes: the page then shows the form, and saving the password checks the link itself.
     */
    public function resetWorks(Request $request, string $email, string $token): bool
    {
        if (ShopGate::limited($request, 'resetlink', self::RESET_VIEWS, self::RESET_WINDOW_SECONDS) !== null) {
            return true;
        }

        return (new Timebox)->call(function () use ($email, $token): bool {
            $user = User::query()->select(['id', 'role_id', 'email', 'disabled_at'])->where('email', mb_strtolower(trim($email)))->first();
            $broker = Password::broker('users');

            return $user !== null && ! $user->isDisabled() && $broker instanceof PasswordBroker
                && $this->customers->isCustomerAccount($user) && $broker->tokenExists($user, $token);
        }, self::RESET_MICROSECONDS);
    }

    /** Whether a confirmation link is genuine and not expired for this account and its current address. */
    public static function verifies(User $user, int $expires, string $signature): bool
    {
        return $expires >= now()->getTimestamp() && hash_equals(self::signature($user->id, $user->email, $expires), $signature);
    }

    private static function signature(string $userId, string $email, int $expires): string
    {
        return hash_hmac('sha256', 'shop-verify|'.$userId.'|'.strtolower($email).'|'.$expires, config()->string('app.key'));
    }
}
