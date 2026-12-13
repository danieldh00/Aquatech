<?php

namespace Tests\Feature\Domains\Team;

use App\Domains\Audit\AuditEntry;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * An administrator signs a user out everywhere, or deletes the account for good with the own password.
 */
final class DeleteUserTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'database']);
    }

    private function admin(): User
    {
        $admin = User::factory()->admin()->create(['password' => Hash::make('Tuin-Plan-2026!')]);
        $this->actingAs($admin);

        return $admin;
    }

    public function test_guest_gets_401_and_a_user_without_beheer_gets_403(): void
    {
        $id = User::factory()->withRole('picker')->create()->id;

        $this->deleteJson("/api/team/users/{$id}", ['password' => 'x'])->assertUnauthorized();
        $this->postJson("/api/team/users/{$id}/logout")->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->deleteJson("/api/team/users/{$id}", ['password' => 'x'])->assertForbidden();
        $this->postJson("/api/team/users/{$id}/logout")->assertForbidden();
    }

    public function test_another_organisation_and_a_customer_give_404(): void
    {
        $this->admin();
        $foreign = User::factory()->withRole('picker')->create();
        DB::table('users')->where('id', $foreign->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $customer = User::factory()->withRole('klant')->create();

        foreach ([$foreign->id, $customer->id] as $id) {
            $this->deleteJson("/api/team/users/{$id}", ['password' => 'Tuin-Plan-2026!'])->assertNotFound();
            $this->postJson("/api/team/users/{$id}/logout")->assertNotFound();
        }
        $this->assertDatabaseHas('users', ['id' => $foreign->id]);
    }

    public function test_deleting_needs_the_own_password(): void
    {
        $this->admin();
        $target = User::factory()->withRole('picker')->create();

        $this->deleteJson("/api/team/users/{$target->id}")->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->deleteJson("/api/team/users/{$target->id}", ['password' => 'fout'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->assertDatabaseHas('users', ['id' => $target->id]);
        $this->assertTrue(AuditEntry::query()->where('event', 'team.user_delete_refused')->exists());
    }

    public function test_it_deletes_the_account_and_clears_sessions_and_keeps_the_audit_trail(): void
    {
        $this->admin();
        $target = User::factory()->withRole('picker')->create();
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()]);

        $this->deleteJson("/api/team/users/{$target->id}", ['password' => 'Tuin-Plan-2026!'])
            ->assertOk()
            ->assertExactJson(['deleted' => true]);

        $this->assertDatabaseMissing('users', ['id' => $target->id]);
        $this->assertDatabaseMissing('sessions', ['id' => 's1']);
        $this->assertTrue(AuditEntry::query()->where('event', 'team.user_deleted')->exists());
    }

    public function test_the_own_account_and_the_last_administrator_stay(): void
    {
        $admin = $this->admin();

        $this->deleteJson("/api/team/users/{$admin->id}", ['password' => 'Tuin-Plan-2026!'])->assertUnprocessable()->assertJsonValidationErrors('user');

        // A second admin may be deleted while another one remains; the last one never.
        $other = User::factory()->admin()->create();
        $this->deleteJson("/api/team/users/{$other->id}", ['password' => 'Tuin-Plan-2026!'])->assertOk();
        $this->assertDatabaseHas('users', ['id' => $admin->id]);

        $second = User::factory()->admin()->create();
        $this->actingAs($second);
        $second->forceFill(['password' => Hash::make('Tuin-Plan-2026!')])->save();
        $admin->forceFill(['disabled_at' => now()])->save();
        $this->deleteJson("/api/team/users/{$admin->id}", ['password' => 'Tuin-Plan-2026!'])->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $admin->id]);
    }

    public function test_logging_a_user_out_ends_the_sessions_and_leaves_the_account(): void
    {
        $this->admin();
        $target = User::factory()->withRole('picker')->create();
        DB::table('sessions')->insert([
            ['id' => 's1', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()],
            ['id' => 's2', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()],
        ]);

        $this->postJson("/api/team/users/{$target->id}/logout")->assertOk()->assertExactJson(['ended_sessions' => 2]);

        $this->assertDatabaseMissing('sessions', ['user_id' => $target->id]);
        $this->assertDatabaseHas('users', ['id' => $target->id]);
        $this->assertTrue(AuditEntry::query()->where('event', 'team.user_sessions_ended')->exists());
    }
}
