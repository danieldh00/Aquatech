<?php

namespace App\Domains\Auth\Console;

use App\Domains\Audit\AuditLog;
use App\Domains\Team\RoleLookup;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Creates the first account. Registration is off (ADR 0013), so this server CLI command is the only way in.
 * Refuses once any account exists: further accounts are made in the app (phase 1), never by a CLI shortcut.
 */
final class CreateOwnerCommand extends Command
{
    protected $signature = 'auth:create-owner
        {email : E-mail address of the owner}
        {--name=Eigenaar : Display name}
        {--password-stdin : Read the password from the first line of stdin (scripts) instead of asking}';

    protected $description = 'Maak het eerste account (de beheerder) aan; daarna inloggen en 2FA instellen';

    public function handle(AuditLog $audit, RoleLookup $roles): int
    {
        if (User::query()->exists()) {
            $this->error('Er bestaat al een account. Meer accounts maak je in de app.');

            return self::FAILURE;
        }

        $email = Str::lower(trim((string) $this->argument('email')));
        $name = trim((string) $this->option('name'));
        $password = $this->option('password-stdin') ? $this->readPasswordFromStdin() : $this->askPassword();
        if ($password === null) {
            return self::FAILURE;
        }

        // Same password rule as a password change (UpdateUserPassword), plus a valid address.
        $validator = Validator::make(
            ['email' => $email, 'name' => $name, 'password' => $password],
            [
                'email' => ['required', 'string', 'email:rfc', 'max:255'],
                'name' => ['required', 'string', 'max:255'],
                'password' => ['required', 'string', Password::min(12)->max(72)->uncompromised()],
            ],
        );
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($email, $name, $password, $audit, $roles): ?User {
            // Serializes concurrent runs: the second one waits, then sees the first account and stops.
            DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', ['auth:create-owner']);
            if (User::query()->exists()) {
                return null;
            }
            $user = User::query()->create(['name' => $name, 'email' => $email, 'password' => $password]);
            // The first account manages the organisation: role beheerder (ADR 0020).
            $user->forceFill(['role_id' => $roles->idByKey(RoleLookup::ADMIN)])->save();
            $audit->record('owner.created', $user->id, ['via' => 'cli']);

            return $user;
        });
        if ($user === null) {
            $this->error('Er bestaat al een account. Meer accounts maak je in de app.');

            return self::FAILURE;
        }

        $this->info("Account {$user->email} aangemaakt. Log in en stel direct 2FA in (verplicht).");

        return self::SUCCESS;
    }

    private function askPassword(): ?string
    {
        $password = $this->secret('Wachtwoord (min. 12 tekens)');
        if (! is_string($password) || $password === '') {
            $this->error('Geen wachtwoord ingevoerd; gebruik een terminal of --password-stdin.');

            return null;
        }
        if ($password !== $this->secret('Herhaal het wachtwoord')) {
            $this->error('De wachtwoorden komen niet overeen.');

            return null;
        }

        return $password;
    }

    private function readPasswordFromStdin(): ?string
    {
        $line = fgets(STDIN);
        if ($line === false) {
            $this->error('Geen wachtwoord op stdin.');

            return null;
        }

        return rtrim($line, "\r\n");
    }
}
