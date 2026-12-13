<?php

namespace App\Domains\Auth;

use App\Domains\Audit\AuditLog;
use App\Domains\Team\RoleLookup;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Creates the first account. Shared by the server command (auth:create-owner) and the first-start screen
 * (POST /api/setup): both refuse as soon as any account exists.
 */
final class OwnerSetup
{
    public function __construct(private readonly AuditLog $audit, private readonly RoleLookup $roles) {}

    /** True while no account exists: only then may an owner be created. */
    public function isOpen(): bool
    {
        return ! User::query()->exists();
    }

    /** The first-start screen needs the one-time code from the server environment; without it the screen stays closed. */
    public function codeConfigured(): bool
    {
        return $this->expectedCode() !== '';
    }

    /** Constant-time comparison with the configured code; false when no code is configured. */
    public function codeMatches(string $given): bool
    {
        $expected = $this->expectedCode();

        return $expected !== '' && hash_equals($expected, $given);
    }

    /**
     * Creates the owner (role beheerder, ADR 0020) in one transaction. Returns null when an account appeared
     * in the meantime: concurrent runs wait on the lock, then see the first account and stop.
     *
     * @param  string  $via  'cli' or 'setup', stored in the audit trail
     */
    public function create(string $name, string $email, string $password, string $via): ?User
    {
        return DB::transaction(function () use ($name, $email, $password, $via): ?User {
            DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', ['auth:create-owner']);
            if (User::query()->exists()) {
                return null;
            }
            $user = User::query()->create(['name' => $name, 'email' => $email, 'password' => $password]);
            $user->forceFill(['role_id' => $this->roles->idByKey(RoleLookup::ADMIN)])->save();
            $this->audit->record('owner.created', $user->id, ['via' => $via]);

            return $user;
        });
    }

    private function expectedCode(): string
    {
        $code = config('app.setup_code');

        return is_string($code) ? trim($code) : '';
    }
}
