<?php

namespace Tests\Feature\Domains\Auth;

use App\Domains\Audit\AuditEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Tests\TestCase;

final class EmergencyBrakeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Production uses the database driver (ops/compose.yaml); phpunit.xml defaults to array.
        config(['session.driver' => 'database']);
    }

    public function test_revoke_sessions_deletes_all_sessions_of_the_account(): void
    {
        $user = User::factory()->create(['email' => 'eigenaar@example.com']);
        $this->insertSession('s1', $user->id);
        $this->insertSession('s2', $user->id);
        $this->insertSession('other', null);

        $this->assertSame(0, Artisan::call('auth:revoke-sessions', ['email' => 'Eigenaar@Example.com']));

        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertSame(1, DB::table('sessions')->count());
        $this->assertTrue(AuditEntry::query()->where('event', 'auth.sessions_revoked')->exists());
    }

    public function test_reset_2fa_clears_the_secret_and_sessions(): void
    {
        $user = User::factory()->create(['email' => 'eigenaar@example.com']);
        $user->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $this->insertSession('s1', $user->id);

        $this->assertSame(0, Artisan::call('auth:reset-2fa', ['email' => 'eigenaar@example.com']));

        $fresh = $user->fresh();
        $this->assertNull($fresh?->two_factor_secret);
        $this->assertNull($fresh?->two_factor_confirmed_at);
        $this->assertSame(0, DB::table('sessions')->count());
        $this->assertTrue(AuditEntry::query()->where('event', '2fa.reset')->exists());
    }

    /** Melding: TAK-0653: a sign-in with the password alone does not survive the set-up of 2FA. */
    public function test_setting_up_2fa_ends_the_other_sign_ins(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['remember_token' => 'oud'])->save();
        $this->insertSession('s1', $user->id);
        $this->insertSession(Session::getId(), $user->id);
        $this->insertSession('other', null);

        event(new TwoFactorAuthenticationConfirmed($user));

        $this->assertSame(1, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertTrue(DB::table('sessions')->where('id', Session::getId())->exists());
        $this->assertSame(2, DB::table('sessions')->count());
        $this->assertNotSame('oud', $user->fresh()?->getRememberToken());
    }

    public function test_unknown_account_fails(): void
    {
        $this->assertSame(1, Artisan::call('auth:revoke-sessions', ['email' => 'niemand@example.com']));
        $this->assertSame(1, Artisan::call('auth:reset-2fa', ['email' => 'niemand@example.com']));
    }

    public function test_commands_refuse_when_sessions_are_not_in_the_database(): void
    {
        User::factory()->create(['email' => 'eigenaar@example.com']);
        config(['session.driver' => 'file']);

        $this->assertSame(1, Artisan::call('auth:revoke-sessions', ['email' => 'eigenaar@example.com']));
        $this->assertSame(1, Artisan::call('auth:reset-2fa', ['email' => 'eigenaar@example.com']));
        $this->assertFalse(AuditEntry::query()->exists());
    }

    private function insertSession(string $id, ?string $userId): void
    {
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $userId, 'payload' => '', 'last_activity' => time(),
        ]);
    }
}
