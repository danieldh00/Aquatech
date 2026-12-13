<?php

namespace App\Domains\Team;

use App\Domains\Auth\LegacyPassword;
use App\Domains\Mail\LegacyMailImport;
use App\Models\User;
use App\Support\Legacy\LegacySchema;
use App\Support\Legacy\LegacyValue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\RecoveryCode;

/**
 * Takes the roles and the accounts of the old app over (ADR 0085), so everybody signs in as before. Roles: the old app
 * stored only own roles and changes to the default roles; a default role that was not changed here gets the old name
 * and rights, an own role is created. The role beheerder is fixed and never changed. Accounts: staff, and customer
 * accounts with a password, keep their id (when free), e-mail address, user name, confirmed address and the old
 * scrypt hash (checked by LegacyAwareHashManager, replaced at the first sign-in). A confirmed 2FA secret comes along
 * (decrypted with the old master key), so the authenticator app keeps working; the old recovery codes were stored only
 * as hashes, so the user gets new ones. Only an account without a usable old hash is invited ("wachtwoord instellen",
 * ADR 0013, no mail from here). An account whose e-mail address is already here keeps what it has. Preferences follow
 * per e-mail address.
 */
final class LegacyTeamImport
{
    /** The default role of the kind klant (migration 0020), for a customer account whose old role is not here. */
    private const string CUSTOMER_ROLE = 'klant';

    private const string KEY_PATTERN = '/^[a-z][a-z0-9-]{1,29}$/';

    /**
     * @return array{roles_updated: int, roles_created: int, roles_kept: int, roles_skipped: int, staff_created: int, staff_existing: int, staff_without_email: int, staff_unknown_role: int, customers_created: int, customers_existing: int, customers_without_email: int, customers_unknown_role: int, passwords_taken: int, two_factor_taken: int, two_factor_unreadable: int, preferences_taken: int}
     */
    public function run(LegacySchema $legacy, string $tenantId, bool $dryRun, ?string $masterKey = null): array
    {
        $counts = ['roles_updated' => 0, 'roles_created' => 0, 'roles_kept' => 0, 'roles_skipped' => 0,
            'staff_created' => 0, 'staff_existing' => 0, 'staff_without_email' => 0, 'staff_unknown_role' => 0,
            'customers_created' => 0, 'customers_existing' => 0, 'customers_without_email' => 0, 'customers_unknown_role' => 0, 'passwords_taken' => 0,
            'two_factor_taken' => 0, 'two_factor_unreadable' => 0, 'preferences_taken' => 0];

        DB::transaction(function () use ($legacy, $tenantId, $dryRun, $masterKey, &$counts): void {
            if ($legacy->has('roles')) {
                $this->roles($legacy, $tenantId, $dryRun, $counts);
            }
            $this->staff($legacy, $tenantId, $dryRun, $masterKey, $counts);
            if (! $dryRun && $legacy->hasColumn('users', 'preferences')) {
                $this->preferences($legacy, $tenantId, $counts);
            }
        });

        return [
            'roles_updated' => $counts['roles_updated'], 'roles_created' => $counts['roles_created'], 'roles_kept' => $counts['roles_kept'],
            'roles_skipped' => $counts['roles_skipped'], 'staff_created' => $counts['staff_created'], 'staff_existing' => $counts['staff_existing'],
            'staff_without_email' => $counts['staff_without_email'], 'staff_unknown_role' => $counts['staff_unknown_role'],
            'customers_created' => $counts['customers_created'], 'customers_existing' => $counts['customers_existing'],
            'customers_without_email' => $counts['customers_without_email'], 'customers_unknown_role' => $counts['customers_unknown_role'],
            'passwords_taken' => $counts['passwords_taken'],
            'two_factor_taken' => $counts['two_factor_taken'], 'two_factor_unreadable' => $counts['two_factor_unreadable'],
            'preferences_taken' => $counts['preferences_taken'],
        ];
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function roles(LegacySchema $legacy, string $tenantId, bool $dryRun, array &$counts): void
    {
        $rows = $legacy->table('roles')->where('tenant_id', $tenantId)->orderBy('created_at')->get(['role_key', 'label', 'description', 'kind', 'rights']);
        foreach ($rows as $row) {
            $key = LegacyValue::text($row->role_key, 30);
            $kind = in_array($row->kind, array_keys(Rights::KINDS), true) ? (string) $row->kind : null;
            $name = LegacyValue::text($row->label, 40);
            if ($kind === null || $name === '' || preg_match(self::KEY_PATTERN, $key) !== 1) {
                $counts['roles_skipped']++;

                continue;
            }
            $decoded = is_string($row->rights) ? json_decode($row->rights, true) : null;
            $allowed = Rights::forKind($kind);
            $rights = Rights::withNeeds(array_values(array_filter(is_array($decoded) ? $decoded : [], static fn (mixed $right): bool => is_string($right) && in_array($right, $allowed, true))));
            $description = LegacyValue::text($row->description, 500);

            $role = Role::query()->where('key', $key)->first(['id', 'key', 'kind', 'locked', 'is_default', 'created_at', 'updated_at']);
            if ($role !== null) {
                // The role beheerder is fixed; a role changed here, or of another kind, keeps what it has.
                $changedHere = $role->updated_at !== null && $role->created_at !== null && ! $role->updated_at->equalTo($role->created_at);
                if ($role->locked || $role->kind !== $kind || $changedHere) {
                    $counts['roles_kept']++;

                    continue;
                }
                if (! $dryRun) {
                    $role->forceFill(['name' => $name, 'description' => $description === '' ? null : $description, 'rights' => $rights])->save();
                }
                $counts['roles_updated']++;

                continue;
            }
            if (Role::query()->whereRaw('lower(name) = ?', [Str::lower($name)])->exists()) {
                $counts['roles_skipped']++;

                continue;
            }
            if (! $dryRun) {
                $new = new Role;
                $new->forceFill([
                    'key' => $key, 'name' => $name, 'description' => $description === '' ? null : $description, 'kind' => $kind,
                    'rights' => $rights, 'locked' => false, 'is_default' => false,
                ])->save();
            }
            $counts['roles_created']++;
        }
    }

    /**
     * Staff accounts, and customer accounts that can sign in (a password in the old app). Each keeps its old id when
     * that is free, its user name and its password hash, so it signs in as before (ADR 0085); the hash is replaced at
     * the first sign-in. An account without a usable old hash is invited ("wachtwoord instellen", ADR 0013).
     *
     * @param  array<string, int>  $counts
     */
    private function staff(LegacySchema $legacy, string $tenantId, bool $dryRun, ?string $masterKey, array &$counts): void
    {
        // Roles as they are here now (after the roles above), plus the old ones in a dry run.
        $roleIds = [];
        $customerRoleIds = [];
        foreach (Role::query()->get(['id', 'key', 'kind']) as $role) {
            if ($role->kind === Rights::KIND_STAFF) {
                $roleIds[$role->key] = $role->id;
            } else {
                $customerRoleIds[$role->key] = $role->id;
            }
        }
        $staffKeys = array_keys($roleIds);
        if ($legacy->has('roles')) {
            foreach ($legacy->table('roles')->where('tenant_id', $tenantId)->where('kind', Rights::KIND_STAFF)->pluck('role_key') as $key) {
                $staffKeys[] = LegacyValue::text($key, 30);
            }
        }
        $staffKeys = array_values(array_diff(array_unique($staffKeys), array_keys($customerRoleIds)));
        $defaultCustomerRole = $customerRoleIds[self::CUSTOMER_ROLE] ?? null;

        $emails = array_flip(array_map(static fn (mixed $email): string => Str::lower(is_string($email) ? $email : ''), User::query()->pluck('email')->all()));
        $usernames = array_flip(array_map(static fn (mixed $name): string => is_string($name) ? $name : '', User::query()->whereNotNull('username')->pluck('username')->all()));
        $optional = static fn (string $column): array => $legacy->hasColumn('users', $column) ? [$column] : [];
        $columns = ['id', 'username', 'display_name', 'email', 'phone', 'role', ...$optional('disabled'), ...$optional('password_hash'),
            ...$optional('email_verified_at'), ...$optional('totp_secret'), ...$optional('totp_enabled_at')];
        $rows = $legacy->table('users')->where('tenant_id', $tenantId)->where('kind', 'account')->orderBy('created_at')->get($columns);

        foreach ($rows as $row) {
            $roleKey = LegacyValue::text($row->role, 30);
            $hash = property_exists($row, 'password_hash') && is_string($row->password_hash) ? $row->password_hash : '';
            $isStaff = in_array($roleKey, $staffKeys, true);
            // Every other account is a customer (an own customer role, else the role klant), but only when it can sign
            // in: customers without a login come with the customer import.
            if (! $isStaff && $hash === '') {
                continue;
            }
            $kind = $isStaff ? 'staff' : 'customers';
            $email = Str::lower(LegacyValue::text($row->email ?? null, 255));
            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $counts[$kind.'_without_email']++;

                continue;
            }
            $oldId = LegacyValue::id($row->id);
            $usableHash = LegacyPassword::isValidHash($hash);
            if (isset($emails[$email])) {
                $counts[$kind.'_existing']++;
                // Only the account this import made (same id as in the old app), never another one with the address.
                $existing = $dryRun ? null : User::query()->whereKey($oldId)->where('email', $email)->first();
                // The password came along when the account was made, so it is never set again: a password or invitation
                // set here afterwards must keep counting. The 2FA secret can still follow (the first run may have had no
                // master key), but only while nobody changed the account since the import made it.
                if ($existing !== null && $existing->two_factor_secret === null && $this->untouchedSinceImport($existing)) {
                    $this->twoFactor($existing, $row, $tenantId, $masterKey, $counts);
                }

                continue;
            }
            $roleId = $isStaff ? ($roleIds[$roleKey] ?? null) : ($customerRoleIds[$roleKey] ?? $defaultCustomerRole);
            if ($roleId === null && ! $dryRun) {
                $counts[$kind.'_unknown_role']++;

                continue;
            }
            $emails[$email] = true;
            $counts[$kind.'_created']++;
            if ($dryRun) {
                continue;
            }
            $name = LegacyValue::text($row->display_name, 255);
            $username = Str::lower(LegacyValue::text($row->username, 60));
            $keepUsername = $username !== '' && ! str_contains($username, '@') && ! isset($usernames[$username]);
            if ($keepUsername) {
                $usernames[$username] = true;
            }
            $verifiedAt = property_exists($row, 'email_verified_at') ? LegacyValue::moment($row->email_verified_at) : null;
            $user = new User;
            $user->forceFill([
                ...(Str::isUuid($oldId) && ! User::query()->whereKey($oldId)->exists() ? ['id' => $oldId] : []),
                'name' => $name !== '' ? $name : LegacyValue::text($row->username, 255),
                'email' => $email,
                'username' => $keepUsername ? $username : null,
                'phone' => LegacyValue::text($row->phone ?? null, 40) ?: null,
                'role_id' => $roleId,
                'disabled_at' => property_exists($row, 'disabled') && LegacyValue::flag($row->disabled) ? now() : null,
                'email_verified_at' => $verifiedAt,
                // Replaced by the old hash below; without one nobody knows this value and the user is invited.
                'password' => Str::random(64),
                'must_change_password' => true,
            ])->save();
            if ($usableHash) {
                $this->setHash($user, $hash, $counts);
            }
            $this->twoFactor($user, $row, $tenantId, $masterKey, $counts);
        }
    }

    /**
     * Stores the old scrypt hash as it is (the `hashed` cast would hash it again) and ends the invitation: the user
     * signs in with the old password, which is hashed again at that sign-in (PasswordRehash).
     *
     * @param  array<string, int>  $counts
     */
    private function setHash(User $user, string $hash, array &$counts): void
    {
        // updated_at stays as it is: untouchedSinceImport() reads it.
        DB::table('users')->where('id', $user->id)->update(['password' => $hash, 'must_change_password' => false]);
        $counts['passwords_taken']++;
    }

    /**
     * Whether nobody changed the account since this import made it: any change through the app (password, invitation,
     * 2FA reset) moves updated_at away from created_at.
     */
    private function untouchedSinceImport(User $user): bool
    {
        return $user->created_at !== null && $user->updated_at !== null && $user->created_at->equalTo($user->updated_at);
    }

    /**
     * Copies a confirmed 2FA secret of the old account (vault context `<tenant>:totp:<old user>`) to the Fortify columns,
     * with new recovery codes. Same algorithm on both sides: HMAC-SHA1, 30 seconds, 6 digits, base32 secret.
     *
     * @param  array<string, int>  $counts
     */
    private function twoFactor(User $user, \stdClass $row, string $tenantId, ?string $masterKey, array &$counts): void
    {
        $sealed = property_exists($row, 'totp_secret') && is_string($row->totp_secret) ? $row->totp_secret : '';
        $enabledAt = property_exists($row, 'totp_enabled_at') ? $row->totp_enabled_at : null;
        if ($sealed === '' || $enabledAt === null || $enabledAt === '') {
            return;
        }
        $secret = $masterKey === null ? null : LegacyMailImport::open($sealed, $masterKey, $tenantId.':totp:'.LegacyValue::id($row->id));
        if ($secret === null || preg_match('/^[A-Z2-7]{16,128}$/', $secret) !== 1) {
            $counts['two_factor_unreadable']++;

            return;
        }
        $codes = Collection::times(8, static fn (): string => RecoveryCode::generate())->all();
        $user->forceFill([
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode($codes, JSON_THROW_ON_ERROR)),
            'two_factor_confirmed_at' => now(),
        ])->save();
        $counts['two_factor_taken']++;
    }

    /**
     * Copies the personal preferences of every old account (staff and customers) to the account here with the same
     * e-mail address, once (only while `preferences` is still empty). Only the known keys, cleaned like the old app
     * did; `newsSeenAt` already came along with the news import (ADR 0021).
     *
     * @param  array<string, int>  $counts
     */
    private function preferences(LegacySchema $legacy, string $tenantId, array &$counts): void
    {
        $rows = $legacy->table('users')->where('tenant_id', $tenantId)->whereNotNull('preferences')->whereNotNull('email')
            ->get(['email', 'preferences']);
        $byEmail = [];
        foreach ($rows as $row) {
            $decoded = is_string($row->preferences) ? json_decode($row->preferences, true) : null;
            $clean = is_array($decoded) ? self::cleanPreferences($decoded) : [];
            $email = Str::lower(LegacyValue::text($row->email, 255));
            if ($clean !== [] && $email !== '') {
                $byEmail[$email] = $clean;
            }
        }
        if ($byEmail === []) {
            return;
        }
        foreach (User::query()->whereNull('preferences')->whereIn(DB::raw('lower(email)'), array_keys($byEmail))->get(['id', 'email']) as $user) {
            // Part of the import itself, so updated_at stays: untouchedSinceImport() must still let a later run take the
            // 2FA secret, also when this save falls in the next second.
            $user->timestamps = false;
            $user->forceFill(['preferences' => $byEmail[Str::lower($user->email)]])->save();
            $counts['preferences_taken']++;
        }
    }

    /**
     * The old preference keys with the checks of hub/backend/src/platform/user-preferences.js; unknown keys are dropped.
     *
     * @param  array<mixed>  $input
     * @return array<string, string|bool>
     */
    public static function cleanPreferences(array $input): array
    {
        $out = [];
        if (isset($input['startPage']) && is_string($input['startPage']) && preg_match('/^[a-z0-9-]{1,40}$/', $input['startPage']) === 1) {
            $out['startPage'] = $input['startPage'];
        }
        if (array_key_exists('mailCopy', $input)) {
            $out['mailCopy'] = $input['mailCopy'] === true;
        }
        if (array_key_exists('seasonReminders', $input)) {
            $out['seasonReminders'] = $input['seasonReminders'] !== false;
        }
        if (isset($input['seenRelease']) && is_string($input['seenRelease']) && preg_match('/^\d{1,4}\.\d{1,4}\.\d{1,4}$/', $input['seenRelease']) === 1) {
            $out['seenRelease'] = $input['seenRelease'];
        }

        return $out;
    }
}
