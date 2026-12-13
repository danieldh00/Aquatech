<?php

namespace App\Domains\Account;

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
     * @return array{name: string, email: string, phone: string, start_page: string, mail_copy: bool}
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
        ];
    }
}
