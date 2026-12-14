<?php

namespace App\Domains\Account;

use App\Domains\News\ReleaseNotes;
use App\Models\User;

/**
 * The fields of "Mijn profiel" as the SPA gets them: own data and the two personal preferences of the old profile page
 * (start page and a copy of sent mail). Other keys in `users.preferences` (such as the news marker) are never returned.
 */
final class ProfileData
{
    /**
     * Whether the user wants a blind copy (bcc) of the quotes and appointment mails they send.
     */
    public static function wantsCopy(User $user): bool
    {
        return (($user->preferences ?? [])['mailCopy'] ?? false) === true;
    }

    /**
     * The last five fields are read-only information for the profile page (never changed through the form); the app version only for users with the right `beheer`.
     *
     * @return array{name: string, email: string, phone: string, start_page: string, mail_copy: bool, username: string, role: string, created_at: string|null, version: string, recovery_codes_left: int|null}
     */
    public static function of(User $user): array
    {
        $preferences = $user->preferences ?? [];
        $startPage = $preferences['startPage'] ?? '';

        return [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone ?? '',
            'start_page' => is_string($startPage) ? $startPage : '',
            'mail_copy' => ($preferences['mailCopy'] ?? false) === true,
            'username' => $user->email,
            'role' => $user->role->name ?? '',
            'created_at' => $user->created_at?->toIso8601String(),
            'version' => $user->hasRight('beheer') ? app(ReleaseNotes::class)->displayVersion(config()->string('app.version')) : '',
            'recovery_codes_left' => self::recoveryCodesLeft($user),
        ];
    }

    /**
     * How many recovery codes are still unused; null while two-factor authentication is not confirmed.
     */
    public static function recoveryCodesLeft(User $user): ?int
    {
        if ($user->two_factor_confirmed_at === null || $user->two_factor_recovery_codes === null) {
            return null;
        }
        try {
            $raw = decrypt($user->two_factor_recovery_codes);
            $codes = is_string($raw) ? json_decode($raw, true, 4, JSON_THROW_ON_ERROR) : null;
        } catch (\Throwable) {
            return null;
        }

        return is_array($codes) ? count($codes) : null;
    }
}
