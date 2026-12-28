<?php

namespace App\Domains\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Mail;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Laravel\Fortify\Fortify;

/**
 * Feeds the rising sign-in delay (LoginDelay): a failed password or code counts, a correct one clears the account's count. After
 * several wrong codes in a row the owner hears that somebody has the password (Melding: TAK-0531).
 */
final class RecordLoginDelay
{
    public function __construct(private readonly LoginDelay $delay) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Failed::class, function (Failed $event): void {
            $account = $event->credentials[Fortify::username()] ?? request()->input(Fortify::username());
            $this->delay->failed(is_string($account) ? $account : '', request()->ip());
        });
        $events->listen(Login::class, function (): void {
            // Only the password step: an automatic sign-in (remember cookie) or the 2FA step carries no address.
            if (! request()->routeIs('login.store')) {
                return;
            }
            $account = request()->input(Fortify::username());
            $this->delay->passed(is_string($account) ? $account : '', request()->ip());
        });
        $events->listen(TwoFactorAuthenticationFailed::class, function (TwoFactorAuthenticationFailed $event): void {
            if ($this->delay->codeFailed($event->user->id) === LoginDelay::FREE_CODES) {
                Mail::to($event->user->email)->queue(new WrongCodesMail);
            }
        });
        $events->listen([ValidTwoFactorAuthenticationCodeProvided::class, RecoveryCodeReplaced::class], function (ValidTwoFactorAuthenticationCodeProvided|RecoveryCodeReplaced $event): void {
            if ($event->user instanceof User) {
                $this->delay->codePassed($event->user->id);
            }
        });
    }
}
