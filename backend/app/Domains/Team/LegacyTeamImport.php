<?php

namespace App\Domains\Team;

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
 * Takes the roles and the staff accounts of the old app over (ADR 0085). Roles: the old app stored only own roles and
 * changes to the default roles; a default role that was not changed here gets the old name and rights, an own role
 * is created. The role beheerder is fixed and never changed. Staff: every active or disabled account with a staff
 * role becomes a user with "uitnodiging open": no password (ADR 0013, the old hashes do not come along) and no
 * mail. A confirmed 2FA secret of the old app comes along (decrypted with the old master key), so the authenticator app
 * keeps working; the old recovery codes were stored only as hashes, so the user gets new ones (shown in Mijn profiel). The owner sends the "wachtwoord instellen" mails after the test mail
 * (docs/omzetting/cutover.md). An account whose e-mail address is already here is left alone.
 */
final class LegacyTeamImport
{
    private const string KEY_PATTERN = '/^[a-z][a-z0-9-]{1,29}$/';

    /**
     * @return array{roles_updated: int, roles_created: int, roles_kept: int, roles_skipped: int, staff_created: int, staff_existing: int, staff_without_email: int, staff_unknown_role: int, two_factor_taken: int, two_factor_unreadable: int, preferences_taken: int}
     */
    public function run(LegacySchema $legacy, string $tenantId, bool $dryRun, ?string $masterKey = null): array
    {
        $counts = ['roles_updated' => 0, 'roles_created' => 0, 'roles_kept' => 0, 'roles_skipped' => 0,
            'staff_created' => 0, 'staff_existing' => 0, 'staff_without_email' => 0, 'staff_unknown_role' => 0,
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
     * @param  array<string, int>  $counts
     */
    private function staff(LegacySchema $legacy, string $tenantId, bool $dryRun, ?string $masterKey, array &$counts): void
    {
        // Staff roles as they are here now (after the roles above), plus the old ones in a dry run.
        $roleIds = [];
        foreach (Role::query()->where('kind', Rights::KIND_STAFF)->get(['id', 'key']) as $role) {
            $roleIds[$role->key] = $role->id;
        }
        $staffKeys = array_keys($roleIds);
        if ($legacy->has('roles')) {
            foreach ($legacy->table('roles')->where('tenant_id', $tenantId)->where('kind', Rights::KIND_STAFF)->pluck('role_key') as $key) {
                $staffKeys[] = LegacyValue::text($key, 30);
            }
        }
        $customerKeys = Role::query()->where('kind', Rights::KIND_CUSTOMER)->get(['key'])->map(static fn (Role $role): string => $role->key)->all();
        $staffKeys = array_values(array_diff(array_unique($staffKeys), $customerKeys));

        $emails = array_flip(array_map(static fn (mixed $email): string => Str::lower(is_string($email) ? $email : ''), User::query()->pluck('email')->all()));
        $hasDisabled = $legacy->hasColumn('users', 'disabled');
        $hasTotp = $legacy->hasColumn('users', 'totp_secret') && $legacy->hasColumn('users', 'totp_enabled_at');
        $columns = ['id', 'username', 'display_name', 'email', 'phone', 'role', ...($hasDisabled ? ['disabled'] : []), ...($hasTotp ? ['totp_secret', 'totp_enabled_at'] : [])];
        $rows = $legacy->table('users')->where('tenant_id', $tenantId)->where('kind', 'account')->whereIn('role', $staffKeys)
            ->orderBy('created_at')->get($columns);

        foreach ($rows as $row) {
            $email = Str::lower(LegacyValue::text($row->email ?? null, 255));
            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $counts['staff_without_email']++;

                continue;
            }
            if (isset($emails[$email])) {
                $counts['staff_existing']++;
                // A later start with the master key still brings the 2FA of an account this import created without it:
                // only that account (same id as in the old app), never another account that has the same address.
                $existing = $dryRun ? null : User::query()->whereKey(LegacyValue::id($row->id))->where('email', $email)
                    ->whereNull('two_factor_secret')->first();
                if ($existing !== null) {
                    $this->twoFactor($existing, $row, $tenantId, $masterKey, $counts);
                }

                continue;
            }
            $roleKey = LegacyValue::text($row->role, 30);
            $roleId = $roleIds[$roleKey] ?? null;
            if ($roleId === null && ! $dryRun) {
                $counts['staff_unknown_role']++;

                continue;
            }
            $emails[$email] = true;
            $counts['staff_created']++;
            if ($dryRun) {
                continue;
            }
            $name = LegacyValue::text($row->display_name, 255);
            $id = LegacyValue::id($row->id);
            $user = new User;
            $user->forceFill([
                ...(Str::isUuid($id) && ! User::query()->whereKey($id)->exists() ? ['id' => $id] : []),
                'name' => $name !== '' ? $name : LegacyValue::text($row->username, 255),
                'email' => $email,
                'phone' => LegacyValue::text($row->phone ?? null, 40) ?: null,
                'role_id' => $roleId,
                'disabled_at' => $hasDisabled && LegacyValue::flag($row->disabled ?? null) ? now() : null,
                // Nobody knows this value: the account is unusable until the user sets a password with the link.
                'password' => Str::random(64),
                'must_change_password' => true,
            ])->save();
            $this->twoFactor($user, $row, $tenantId, $masterKey, $counts);
        }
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
