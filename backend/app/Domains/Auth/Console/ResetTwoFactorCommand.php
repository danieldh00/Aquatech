<?php

namespace App\Domains\Auth\Console;

use App\Domains\Audit\AuditLog;
use App\Domains\Auth\Microsoft\AccountLink;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Emergency brake for a lost authenticator: removes 2FA and the linked Microsoft account, and ends all sessions. Only from the server CLI.
 */
final class ResetTwoFactorCommand extends Command
{
    protected $signature = 'auth:reset-2fa {email : E-mail address of the account}';

    protected $description = 'Noodrem: zet 2FA uit en beëindig alle sessies (bij verloren authenticator)';

    public function handle(AuditLog $audit, ShopSessions $shopSessions): int
    {
        // Deleting rows only ends sessions with the database driver; anything else would report a false success.
        if (config('session.driver') !== 'database') {
            $this->error('Sessiedriver is niet "database"; sessies kunnen zo niet worden beëindigd.');

            return self::FAILURE;
        }

        $user = User::query()->select(['id', 'email'])->where('email', Str::lower((string) $this->argument('email')))->first();
        if ($user === null) {
            $this->error('Account niet gevonden.');

            return self::FAILURE;
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'remember_token' => null,
        ] + AccountLink::NONE)->save();
        // The sessions table is the framework's and has no tenant_id; the user id is a uuid, unique over all organisations.
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $shopSessions->endAll($user->id);
        $audit->record('2fa.reset', $user->id, ['via' => 'cli']);

        $this->warn('2FA staat uit. Log in en stel direct een nieuwe authenticator in.');

        return self::SUCCESS;
    }
}
