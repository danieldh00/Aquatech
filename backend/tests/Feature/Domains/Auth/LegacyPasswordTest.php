<?php

namespace Tests\Feature\Domains\Auth;

use App\Domains\Auth\LegacyPassword;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Passwords taken over from the old app (ADR 0085): its scrypt hash works until the first sign-in replaces it. */
final class LegacyPasswordTest extends TestCase
{
    use RefreshDatabase;

    /** scrypt hash of the old app for 'Tuin-Plan-2026!' (N=1024, the cost the old test suite used). */
    public const string HASH = 'scrypt$1024$8$1$AF_1Zd2Nj_ACSDvbdfAQEQ$Pwq3kXv7NrynPcUs94wq7-knIa5qMIklxYGG9vF22PQ';

    public const string PASSWORD = 'Tuin-Plan-2026!';

    public function test_the_old_hash_is_checked_with_the_same_scrypt(): void
    {
        $this->assertTrue(LegacyPassword::check(self::PASSWORD, self::HASH));
        $this->assertFalse(LegacyPassword::check('Tuin-Plan-2026?', self::HASH));
        $this->assertTrue(Hash::check(self::PASSWORD, self::HASH));
        $this->assertTrue(Hash::needsRehash(self::HASH));
    }

    public function test_a_crafted_hash_is_refused_without_running_it(): void
    {
        $this->assertFalse(LegacyPassword::isValidHash('scrypt$1073741824$8$1$AF_1Zd2Nj_ACSDvbdfAQEQ$Pwq3kXv7NrynPcUs94wq7-knIa5qMIklxYGG9vF22PQ'));
        $this->assertFalse(LegacyPassword::isValidHash('scrypt$1000$8$1$AF_1Zd2Nj_ACSDvbdfAQEQ$Pwq3kXv7NrynPcUs94wq7-knIa5qMIklxYGG9vF22PQ'));
        $this->assertFalse(LegacyPassword::check(self::PASSWORD, 'scrypt$1024$8$1$x$y'));
    }

    public function test_sign_in_with_the_old_password_works_and_rehashes(): void
    {
        $user = $this->legacyUser();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'Tuin-Plan-2026?'])->assertUnprocessable();
        $this->assertSame(self::HASH, $this->storedHash($user));

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk()->assertJson(['two_factor' => false]);
        $this->assertAuthenticatedAs($user);
        $stored = $this->storedHash($user);
        $this->assertFalse(LegacyPassword::isLegacy($stored), 'replaced by a hash of this app');
        $this->assertTrue(Hash::check(self::PASSWORD, $stored));
    }

    public function test_the_old_user_name_signs_in_too(): void
    {
        $user = $this->legacyUser();
        $user->forceFill(['username' => 'daniel'])->save();

        $this->postJson('/api/auth/login', ['email' => 'Daniel', 'password' => self::PASSWORD])->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function legacyUser(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        DB::table('users')->where('id', $user->id)->update(['password' => self::HASH]);

        return $user;
    }

    private function storedHash(User $user): string
    {
        return User::query()->findOrFail($user->id)->password;
    }
}
