<?php

namespace App\Domains\Auth\Console;

use App\Domains\Audit\AuditLog;
use App\Domains\Push\PushDevices;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Emergency brake: signs the owner out everywhere by deleting all sessions, forgetting the phones that get notifications and rotating the remember token.
 */
final class RevokeSessionsCommand extends Command
{
    protected $signature = 'auth:revoke-sessions {email : E-mail address of the account}';

    protected $description = 'Noodrem: beëindig alle sessies van een account';

    public function handle(AuditLog $audit, ShopSessions $shopSessions, PushDevices $phones): int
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

        // The sessions table is the framework's and has no tenant_id; the user id is a uuid, unique over all organisations.
        $deleted = DB::table('sessions')->where('user_id', $user->id)->delete() + $shopSessions->endAll($user->id);
        $phones->forgetAll($user->id);
        $user->forceFill(['remember_token' => null])->save();
        $audit->record('auth.sessions_revoked', $user->id, ['sessions' => $deleted, 'via' => 'cli']);

        $this->info("{$deleted} sessie(s) beëindigd.");

        return self::SUCCESS;
    }
}
