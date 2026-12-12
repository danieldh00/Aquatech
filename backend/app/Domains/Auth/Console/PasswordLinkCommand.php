<?php

namespace App\Domains\Auth\Console;

use App\Domains\Audit\AuditLog;
use App\Domains\Team\Invitation;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Emergency route for the switch-over (ADR 0047): shows a one-time "wachtwoord instellen" link for one account
 * without sending mail, for when the mail does not work yet. Only from the server CLI; the link is valid as long as
 * an invitation (config/auth.php) and an earlier link of the account stops working.
 */
final class PasswordLinkCommand extends Command
{
    protected $signature = 'gebruikers:wachtwoordlink {email : E-mail address of the account}';

    protected $description = 'Noodroute: toon een link "wachtwoord instellen" zonder mail (als de mail nog niet werkt)';

    public function handle(Invitation $invitation, AuditLog $audit): int
    {
        $user = User::query()->select(['id', 'name', 'email', 'disabled_at'])
            ->where('email', Str::lower((string) $this->argument('email')))->first();
        if ($user === null) {
            $this->error('Account niet gevonden.');

            return self::FAILURE;
        }
        if ($user->isDisabled()) {
            $this->error('Dit account is uitgeschakeld; zet het eerst weer aan.');

            return self::FAILURE;
        }

        $link = $invitation->link($user);
        $audit->record('auth.password_link_shown', $user->id, ['via' => 'cli']);

        $this->line($link);
        $this->warn('Geef deze link alleen aan de eigenaar van het account. Hij werkt één keer en '.Invitation::validDays().' dagen lang.');

        return self::SUCCESS;
    }
}
