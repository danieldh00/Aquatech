<?php

namespace App\Domains\Auth;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Fortify;

/**
 * Feeds the rising sign-in delay (LoginDelay): a failed password counts, a correct one clears the account's count.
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
    }
}
