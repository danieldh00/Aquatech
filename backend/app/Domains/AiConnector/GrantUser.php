<?php

namespace App\Domains\AiConnector;

use App\Domains\Auth\RequireConfirmedTwoFactor;
use App\Domains\Team\Rights;
use App\Models\User;

/**
 * The user behind a consent, checked again on every use: the account still exists and is active, its invitation is
 * done, mandatory 2FA is set up, the password is the one from the moment of consent, the connection is switched on
 * and the role is a staff role (the AI connection is internal only).
 */
final class GrantUser
{
    /** The user columns the checks and the tools after them need (no SELECT *). */
    private const array USER_COLUMNS = ['id', 'tenant_id', 'name', 'email', 'phone', 'role_id', 'right_changes', 'password', 'disabled_at', 'must_change_password', 'two_factor_confirmed_at'];

    public function __construct(private readonly ConnectorSwitch $switch) {}

    public function resolve(OAuthGrant $grant): ?User
    {
        $user = User::query()->select(self::USER_COLUMNS)->with('role')->find($grant->user_id);
        if (! $user instanceof User || ! self::mayConnect($user)) {
            return null;
        }
        if (! $this->switch->isOn()) {
            return null;
        }
        if ($grant->awaitsPassword()) {
            // Taken over from the old application (ADR 0065): bound to the password the user set after the switch-over,
            // on first use, so a later new password ends it like any other consent. mayConnect above already refuses a
            // user whose invitation is open (no own password yet), so the binding never lands on a temporary password.
            $fingerprint = self::fingerprint($user);
            $bound = OAuthGrant::query()->whereKey($grant->id)->where('fingerprint', '')->update(['fingerprint' => $fingerprint]) > 0;
            // Another request bound it first: it must have bound the same password.
            $stored = $bound ? $fingerprint : OAuthGrant::query()->whereKey($grant->id)->value('fingerprint');
            if (! is_string($stored) || ! hash_equals($stored, $fingerprint)) {
                return null;
            }
            $grant->fingerprint = $fingerprint;

            return $user;
        }
        if (! hash_equals($grant->fingerprint, self::fingerprint($user))) {
            return null;
        }

        return $user;
    }

    /** An own, active staff account that has finished its invitation and, when mandatory, set up 2FA. */
    public static function mayConnect(User $user): bool
    {
        return ! $user->isDisabled() && ! $user->must_change_password && $user->role !== null
            && $user->role->kind === Rights::KIND_STAFF && ! RequireConfirmedTwoFactor::isMissingFor($user);
    }

    /** Fingerprint of the password hash: changes with every new password, reveals nothing about it. */
    public static function fingerprint(User $user): string
    {
        $password = $user->getAuthPassword();

        return hash_hmac('sha256', 'oauth-fingerprint:'.$password, config()->string('app.key'));
    }
}
