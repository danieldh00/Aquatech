<?php

namespace App\Domains\Audit;

use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\PasswordUpdatedViaController;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;

/**
 * Writes sign-in and 2FA events from Laravel and Fortify to the audit log.
 */
final class RecordAuthEvents
{
    public function __construct(private readonly AuditLog $audit) {}

    public function subscribe(Dispatcher $events): void
    {
        // remember: true for a sign-in with "Ingelogd blijven" and for an automatic sign-in from its cookie (ADR 0013).
        $events->listen(Login::class, fn (Login $e) => $this->audit->record('auth.login', self::id($e->user), ['remember' => $e->remember]));
        $events->listen(Logout::class, fn (Logout $e) => $this->audit->record('auth.logout', self::id($e->user)));
        $events->listen(Failed::class, fn (Failed $e) => $this->audit->record('auth.failed', self::id($e->user)));

        $userEvents = [
            TwoFactorAuthenticationEnabled::class => '2fa.enabled',
            TwoFactorAuthenticationConfirmed::class => '2fa.confirmed',
            TwoFactorAuthenticationDisabled::class => '2fa.disabled',
            TwoFactorAuthenticationFailed::class => '2fa.failed',
            ValidTwoFactorAuthenticationCodeProvided::class => '2fa.passed',
            RecoveryCodesGenerated::class => '2fa.recovery_codes_generated',
            RecoveryCodeReplaced::class => '2fa.recovery_code_used',
            PasswordUpdatedViaController::class => 'auth.password_changed',
        ];
        foreach ($userEvents as $class => $name) {
            $events->listen($class, fn (object $e) => $this->audit->record($name, self::id(property_exists($e, 'user') ? $e->user : null)));
        }
    }

    private static function id(mixed $user): ?string
    {
        if ($user instanceof User) {
            return $user->id;
        }

        $id = $user instanceof Authenticatable ? $user->getAuthIdentifier() : null;

        return is_string($id) ? $id : null;
    }
}
