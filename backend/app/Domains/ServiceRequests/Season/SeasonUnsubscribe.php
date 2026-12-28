<?php

namespace App\Domains\ServiceRequests\Season;

use App\Domains\Audit\AuditLog;
use App\Models\User;

/**
 * The link "Afmelden" in a seizoensherinnering (Melding: TAK-0531). A customer cannot sign in to the app, so the link itself
 * proves who asks: an HMAC over the account with the app key. It only stops these mails and keeps working, as an unsubscribe
 * link should.
 */
final class SeasonUnsubscribe
{
    /** The page of the webshop, below its public address. */
    public const string PATH = 'account/seizoensherinneringen/';

    public function __construct(private readonly SeasonReminders $reminders, private readonly AuditLog $audit) {}

    /** The link for this account, on the public address of the webshop (with trailing slash). */
    public static function url(string $shopBase, string $userId): string
    {
        return $shopBase.self::PATH.'?'.http_build_query(['id' => $userId, 'sig' => self::signature($userId)]);
    }

    /** The account of a genuine link, or null. */
    public function account(string $userId, string $signature): ?User
    {
        if (preg_match('/^[0-9a-f-]{36}$/', $userId) !== 1 || ! hash_equals(self::signature($userId), $signature)) {
            return null;
        }

        return User::query()->select(['id', 'preferences'])->whereKey($userId)->first();
    }

    public function stop(User $user): void
    {
        $this->reminders->subscribe($user, false);
        $this->audit->record('season_reminders.unsubscribed', $user->id, []);
    }

    private static function signature(string $userId): string
    {
        return hash_hmac('sha256', 'season-unsubscribe|'.$userId, config()->string('app.key'));
    }
}
