<?php

namespace App\Domains\Auth;

use App\Domains\AiConnector\Grants;
use App\Domains\Push\PushDevices;
use App\Domains\Webshop\Accounts\ShopSessions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;

/**
 * Once 2FA is set up, every other sign-in of the account ends, AI apps and phones with notifications included: those needed the password alone, and "Ingelogd blijven"
 * would keep skipping the code for weeks (Melding: TAK-0653). The browser that did the set-up stays signed in.
 */
final class EndPasswordOnlySignIns
{
    public function __construct(private readonly ShopSessions $shopSessions, private readonly PushDevices $phones, private readonly Grants $grants) {}

    public function handle(TwoFactorAuthenticationConfirmed $event): void
    {
        $user = $event->user;
        $user->forceFill(['remember_token' => Str::random(60)])->save();
        $this->shopSessions->endAll($user->id);
        // A phone in use registers itself again; an AI app is connected again with the code.
        $this->phones->forgetAll($user->id);
        $this->grants->revokeAll($user->id);
        if (config('session.driver') === 'database') {
            // The sessions table is the framework's and has no tenant_id; the user id is a uuid, unique over all organisations.
            DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', Session::getId())->delete();
        }
    }
}
