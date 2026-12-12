<?php

namespace App\Domains\Auth;

use App\Models\User;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Mail;
use Laravel\Fortify\Events\PasswordUpdatedViaController;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;

/**
 * Mails the owner after each change to their sign-in details, so an attacker cannot change them unnoticed.
 */
final class NotifyOwnerOfSecurityChanges
{
    private const array CHANGES = [
        PasswordUpdatedViaController::class => 'wachtwoord gewijzigd',
        TwoFactorAuthenticationConfirmed::class => 'tweestapsverificatie ingeschakeld',
        TwoFactorAuthenticationDisabled::class => 'tweestapsverificatie uitgeschakeld',
        RecoveryCodesGenerated::class => 'nieuwe herstelcodes aangemaakt',
        RecoveryCodeReplaced::class => 'herstelcode gebruikt om in te loggen',
    ];

    public function subscribe(Dispatcher $events): void
    {
        foreach (self::CHANGES as $class => $change) {
            $events->listen($class, static function (object $event) use ($change): void {
                $user = property_exists($event, 'user') ? $event->user : null;
                if ($user instanceof User) {
                    Mail::to($user->email)->queue(new SecurityChangeMail($change));
                }
            });
        }
    }
}
