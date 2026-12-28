<?php

namespace Tests\Feature\Domains\Team;

use App\Domains\Audit\AuditEntry;
use App\Domains\Auth\SecurityChangeMail;
use App\Domains\Team\AppInviteMail;
use App\Domains\Team\SetPasswordMail;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

final class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private const array NEW_USER = ['name' => 'Bram Monteur', 'email' => 'Bram@Example.com', 'role' => 'installateur', 'phone' => '0612345678'];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_guest_gets_401_on_every_user_route(): void
    {
        $id = User::factory()->withRole('picker')->create()->id;

        $this->postJson('/api/team/users', self::NEW_USER)->assertUnauthorized();
        $this->putJson("/api/team/users/{$id}", [])->assertUnauthorized();
        $this->postJson("/api/team/users/{$id}/disable")->assertUnauthorized();
        $this->postJson("/api/team/users/{$id}/enable")->assertUnauthorized();
        $this->postJson("/api/team/users/{$id}/invite")->assertUnauthorized();
        $this->postJson("/api/team/users/{$id}/app-invite")->assertUnauthorized();
        $this->deleteJson("/api/team/users/{$id}/two-factor")->assertUnauthorized();
    }

    public function test_user_without_beheer_gets_403_on_every_user_route(): void
    {
        $id = User::factory()->withRole('picker')->create()->id;
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $this->postJson('/api/team/users', self::NEW_USER)->assertForbidden();
        $this->putJson("/api/team/users/{$id}", [])->assertForbidden();
        $this->postJson("/api/team/users/{$id}/disable")->assertForbidden();
        $this->postJson("/api/team/users/{$id}/enable")->assertForbidden();
        $this->postJson("/api/team/users/{$id}/invite")->assertForbidden();
        $this->postJson("/api/team/users/{$id}/app-invite")->assertForbidden();
        $this->deleteJson("/api/team/users/{$id}/two-factor")->assertForbidden();
        Mail::assertNothingQueued();
    }

    public function test_unknown_user_another_organisation_and_a_customer_give_404(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $foreign = User::factory()->withRole('picker')->create();
        DB::table('users')->where('id', $foreign->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $customer = User::factory()->withRole('klant')->create();

        foreach ([(string) Str::uuid7(), $foreign->id, $customer->id] as $id) {
            $this->putJson("/api/team/users/{$id}", ['name' => 'X', 'role' => 'picker'])->assertNotFound();
            $this->postJson("/api/team/users/{$id}/disable")->assertNotFound();
            $this->postJson("/api/team/users/{$id}/enable")->assertNotFound();
            $this->postJson("/api/team/users/{$id}/invite")->assertNotFound();
            $this->postJson("/api/team/users/{$id}/app-invite")->assertNotFound();
            $this->deleteJson("/api/team/users/{$id}/two-factor")->assertNotFound();
        }
        $this->postJson('/api/team/users/geen-uuid/disable')->assertNotFound();
        Mail::assertNothingQueued();
    }

    public function test_store_creates_the_account_without_a_usable_password_and_queues_the_invitation(): void
    {
        config(['app.url' => 'https://hub.example.test/']);
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->postJson('/api/team/users', self::NEW_USER)
            ->assertCreated()
            ->assertJsonPath('name', 'Bram Monteur')
            ->assertJsonPath('email', 'bram@example.com')
            ->assertJsonPath('phone', '0612345678')
            ->assertJsonPath('role', ['key' => 'installateur', 'name' => 'Installateur'])
            ->assertJsonPath('disabled', false)
            ->assertJsonPath('invite_pending', true)
            ->assertJsonPath('two_factor_enabled', false)
            ->assertJsonMissingPath('password');

        $user = User::query()->where('email', 'bram@example.com')->sole();
        $this->assertSame($user->id, $response->json('id'));
        $this->assertTrue($user->must_change_password);
        $this->assertTrue($user->hasRight('werkorders.bewerken'));
        $this->assertFalse(Hash::check('', (string) $user->getAuthPassword()));
        $this->assertTrue(AuditEntry::query()->where('event', 'team.user_created')->where('user_id', $admin->id)
            ->where('context->target', $user->id)->where('context->role', 'installateur')->exists());

        Mail::assertQueued(SetPasswordMail::class, function (SetPasswordMail $mail): bool {
            return $mail->hasTo('bram@example.com')
                && $mail->recipientName === 'Bram Monteur'
                && $mail->validDays === 7
                && str_starts_with($mail->url, 'https://hub.example.test/app/wachtwoord-instellen?token=')
                && str_ends_with($mail->url, '&email=bram%40example.com');
        });
        $this->assertTrue(DB::table('invitation_tokens')->where('email', 'bram@example.com')->exists());
    }

    public function test_the_invitation_link_never_follows_the_host_of_the_request(): void
    {
        config(['app.url' => 'https://hub.example.test']);

        $this->actingAs(User::factory()->admin()->create())
            ->withHeaders(['Host' => 'kwaad.example.org'])
            ->postJson('/api/team/users', self::NEW_USER)
            ->assertCreated();

        Mail::assertQueued(SetPasswordMail::class, fn (SetPasswordMail $mail): bool => str_starts_with($mail->url, 'https://hub.example.test/app/')
            && ! str_contains($mail->url, 'kwaad'));
    }

    public function test_store_rejects_wrong_input_with_422(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'anna@example.com']);
        $this->actingAs($admin);

        $this->postJson('/api/team/users', [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'role']);
        $this->postJson('/api/team/users', [...self::NEW_USER, 'email' => 'geen-adres'])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/team/users', [...self::NEW_USER, 'email' => 'ANNA@example.com'])
            ->assertUnprocessable()->assertJsonPath('errors.email.0', 'E-mailadres is al in gebruik.');
        $this->postJson('/api/team/users', [...self::NEW_USER, 'role' => 'bestaat-niet'])->assertUnprocessable()->assertJsonValidationErrors('role');
        // Customer accounts are not made here.
        $this->postJson('/api/team/users', [...self::NEW_USER, 'role' => 'klant'])->assertUnprocessable()->assertJsonValidationErrors('role');

        $this->assertSame(1, User::query()->count());
        Mail::assertNothingQueued();
    }

    public function test_a_password_in_the_request_is_ignored(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->postJson('/api/team/users', [...self::NEW_USER, 'password' => 'een-gekozen-wachtwoord'])
            ->assertCreated();

        $user = User::query()->where('email', 'bram@example.com')->sole();
        $this->assertFalse(Hash::check('een-gekozen-wachtwoord', (string) $user->getAuthPassword()));
    }

    public function test_update_changes_name_phone_and_role(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->withRole('picker')->create(['phone' => '0611111111']);

        $this->actingAs($admin)->putJson("/api/team/users/{$user->id}", ['name' => 'Cor Magazijn', 'phone' => '', 'role' => 'planner'])
            ->assertOk()
            ->assertJsonPath('name', 'Cor Magazijn')
            ->assertJsonPath('phone', null)
            ->assertJsonPath('role.key', 'planner');

        $fresh = User::query()->findOrFail($user->id);
        $this->assertSame('Cor Magazijn', $fresh->name);
        $this->assertNull($fresh->phone);
        $this->assertTrue($fresh->hasRight('planning.bewerken'));
        $this->assertTrue(AuditEntry::query()->where('event', 'team.user_updated')->where('user_id', $admin->id)
            ->where('context->target', $user->id)->where('context->role', 'planner')->exists());
    }

    public function test_update_rejects_wrong_input_with_422(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = User::factory()->withRole('picker')->create()->id;

        $this->putJson("/api/team/users/{$id}", [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'role']);
        $this->putJson("/api/team/users/{$id}", ['name' => 'Cor', 'role' => 'klant'])->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->putJson("/api/team/users/{$id}", ['name' => str_repeat('a', 256), 'role' => 'picker'])->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_the_last_active_beheerder_keeps_a_role_with_beheer(): void
    {
        $admin = User::factory()->admin()->create();
        // A disabled beheerder does not count as a second one.
        User::factory()->admin()->disabled()->create();
        // Neither does one who never accepted the invitation.
        User::factory()->admin()->create(['must_change_password' => true]);

        $this->actingAs($admin)->putJson("/api/team/users/{$admin->id}", ['name' => $admin->name, 'role' => 'installateur'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.role.0', 'Dit is de laatste actieve beheerder. Geef eerst iemand anders de rol Beheerder.');

        $this->assertSame('beheerder', User::query()->findOrFail($admin->id)->role?->key);
    }

    public function test_with_a_second_active_beheerder_the_role_may_change(): void
    {
        $admin = User::factory()->admin()->create();
        $second = User::factory()->admin()->create();

        $this->actingAs($admin)->putJson("/api/team/users/{$second->id}", ['name' => $second->name, 'role' => 'installateur'])
            ->assertOk()
            ->assertJsonPath('role.key', 'installateur');
    }

    public function test_disable_blocks_the_account_and_withdraws_sessions_and_remember_token(): void
    {
        config(['session.driver' => 'database']);
        $admin = User::factory()->admin()->create();
        $user = User::factory()->withRole('installateur')->create();
        $token = $user->getRememberToken();
        DB::table('sessions')->insert([
            ['id' => Str::random(40), 'user_id' => $user->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'test', 'payload' => '', 'last_activity' => time()],
            ['id' => Str::random(40), 'user_id' => $admin->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'test', 'payload' => '', 'last_activity' => time()],
        ]);

        $this->actingAs($admin)->postJson("/api/team/users/{$user->id}/disable")
            ->assertOk()
            ->assertJsonPath('disabled', true)
            ->assertJsonPath('disabled_at', fn (mixed $value): bool => is_string($value) && str_ends_with($value, 'Z'));

        $fresh = User::query()->findOrFail($user->id);
        $this->assertTrue($fresh->isDisabled());
        $this->assertNotSame($token, $fresh->getRememberToken());
        $this->assertSame([], $fresh->rights());
        $this->assertFalse(DB::table('sessions')->where('user_id', $user->id)->exists());
        $this->assertTrue(DB::table('sessions')->where('user_id', $admin->id)->exists());
        $this->assertTrue(AuditEntry::query()->where('event', 'team.user_disabled')->where('user_id', $admin->id)
            ->where('context->target', $user->id)->where('context->sessions', 1)->exists());
    }

    public function test_a_disabled_user_cannot_sign_in_and_can_again_after_enabling(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->withRole('installateur')->create(['email' => 'bram@example.com']);

        $this->actingAs($admin)->postJson("/api/team/users/{$user->id}/disable")->assertOk();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/login', ['email' => 'bram@example.com', 'password' => 'password'])->assertUnprocessable();
        $this->assertGuest();

        $this->actingAs($admin)->postJson("/api/team/users/{$user->id}/enable")
            ->assertOk()
            ->assertJsonPath('disabled', false)
            ->assertJsonPath('disabled_at', null);
        $this->assertTrue(AuditEntry::query()->where('event', 'team.user_enabled')->where('context->target', $user->id)->exists());

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/login', ['email' => 'bram@example.com', 'password' => 'password'])->assertOk();
    }

    public function test_enabling_an_active_user_writes_no_audit_entry(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->withRole('installateur')->create();

        $this->actingAs($admin)->postJson("/api/team/users/{$user->id}/enable")->assertOk()->assertJsonPath('disabled', false);
        $this->assertFalse(AuditEntry::query()->where('event', 'team.user_enabled')->exists());
    }

    public function test_disabling_twice_keeps_the_first_moment(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->withRole('picker')->create();
        $this->actingAs($admin)->postJson("/api/team/users/{$user->id}/disable")->assertOk();
        $first = User::query()->findOrFail($user->id)->disabled_at;

        $this->travel(5)->minutes();
        $this->postJson("/api/team/users/{$user->id}/disable")->assertOk();

        $this->assertEquals($first, User::query()->findOrFail($user->id)->disabled_at);
    }

    public function test_nobody_disables_their_own_account(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->create();

        $this->actingAs($admin)->postJson("/api/team/users/{$admin->id}/disable")
            ->assertUnprocessable()
            ->assertJsonPath('errors.user.0', 'Je kunt je eigen account niet uitschakelen.');

        $this->assertFalse(User::query()->findOrFail($admin->id)->isDisabled());
    }

    public function test_another_beheerder_can_be_disabled_while_one_stays_active(): void
    {
        $admin = User::factory()->admin()->create();
        $second = User::factory()->admin()->create();

        $this->actingAs($admin)->postJson("/api/team/users/{$second->id}/disable")->assertOk();

        $this->assertTrue(User::query()->findOrFail($second->id)->isDisabled());
    }

    public function test_invite_sends_the_set_password_mail_again(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->withRole('picker')->invited()->create();

        $this->actingAs($admin)->postJson("/api/team/users/{$user->id}/invite")
            ->assertOk()
            ->assertExactJson(['message' => 'De mail om een wachtwoord in te stellen is verstuurd.']);

        Mail::assertQueued(SetPasswordMail::class, fn (SetPasswordMail $mail): bool => $mail->hasTo($user->email));
        $this->assertTrue(AuditEntry::query()->where('event', 'team.user_invited')->where('context->target', $user->id)->exists());
    }

    public function test_invite_of_an_active_user_forces_a_password_change(): void
    {
        $user = User::factory()->withRole('picker')->create();
        $this->assertFalse($user->must_change_password);

        $this->actingAs(User::factory()->admin()->create())->postJson("/api/team/users/{$user->id}/invite")->assertOk();

        $this->assertTrue(User::query()->findOrFail($user->id)->must_change_password);
    }

    public function test_invite_of_a_disabled_account_gives_422(): void
    {
        $user = User::factory()->withRole('picker')->disabled()->create();

        $this->actingAs(User::factory()->admin()->create())->postJson("/api/team/users/{$user->id}/invite")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('user');

        Mail::assertNothingQueued();
    }

    public function test_app_invite_mails_the_address_of_the_mobile_app(): void
    {
        config(['app.url' => 'https://hub.example.test']);
        $colleague = User::factory()->admin()->create();

        $this->actingAs(User::factory()->admin()->create())->postJson("/api/team/users/{$colleague->id}/app-invite")
            ->assertOk()
            ->assertExactJson(['message' => 'De uitnodiging voor de mobiele app is verstuurd.']);

        Mail::assertQueued(AppInviteMail::class, fn (AppInviteMail $mail): bool => $mail->hasTo($colleague->email) && $mail->url === 'https://hub.example.test/pwa/');
        $this->assertTrue(AuditEntry::query()->where('event', 'team.user_app_invited')->where('context->target', $colleague->id)->exists());
    }

    public function test_app_invite_escapes_names_and_is_throttled(): void
    {
        $colleague = User::factory()->admin()->create(['name' => '<b>x</b>']);
        $this->actingAs(User::factory()->admin()->create());
        for ($i = 0; $i < 5; $i++) {
            $this->postJson("/api/team/users/{$colleague->id}/app-invite")->assertOk();
        }
        $this->postJson("/api/team/users/{$colleague->id}/app-invite")->assertTooManyRequests();

        Mail::assertQueued(AppInviteMail::class, fn (AppInviteMail $mail): bool => str_contains((string) $mail->content()->htmlString, '&lt;b&gt;x&lt;/b&gt;'));
    }

    public function test_app_invite_needs_the_right_an_active_account_and_the_module(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $picker = User::factory()->withRole('planner')->create();
        $this->postJson("/api/team/users/{$picker->id}/app-invite")->assertUnprocessable()->assertJsonValidationErrors('user');
        $disabled = User::factory()->admin()->disabled()->create();
        $this->postJson("/api/team/users/{$disabled->id}/app-invite")->assertUnprocessable()->assertJsonValidationErrors('user');

        $this->putJson('/api/admin/modules', ['flags' => ['pwa' => false]]);
        $active = User::factory()->admin()->create();
        $this->postJson("/api/team/users/{$active->id}/app-invite")->assertStatus(409)->assertJsonPath('code', 'module_off');
        Mail::assertNothingQueued();
    }

    public function test_invite_is_throttled(): void
    {
        $user = User::factory()->withRole('picker')->create();
        $this->actingAs(User::factory()->admin()->create());

        for ($i = 0; $i < 5; $i++) {
            $this->postJson("/api/team/users/{$user->id}/invite")->assertOk();
        }

        $this->postJson("/api/team/users/{$user->id}/invite")->assertTooManyRequests();
    }

    public function test_beheerder_resets_the_2fa_of_another_user(): void
    {
        config(['session.driver' => 'database']);
        $admin = User::factory()->admin()->create();
        $user = User::factory()->admin()->create();
        DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $user->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'test', 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($admin)->deleteJson("/api/team/users/{$user->id}/two-factor")
            ->assertOk()
            ->assertJsonPath('two_factor_enabled', false);

        $fresh = User::query()->findOrFail($user->id);
        $this->assertNull($fresh->two_factor_secret);
        $this->assertNull($fresh->two_factor_recovery_codes);
        $this->assertNull($fresh->two_factor_confirmed_at);
        $this->assertFalse(DB::table('sessions')->where('user_id', $user->id)->exists());
        $this->assertTrue(AuditEntry::query()->where('event', '2fa.reset')->where('user_id', $admin->id)
            ->where('context->target', $user->id)->where('context->via', 'team')->exists());
        Mail::assertQueued(SecurityChangeMail::class, fn (SecurityChangeMail $mail): bool => $mail->hasTo($user->email));
    }

    public function test_the_own_2fa_is_not_reset_here(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->deleteJson("/api/team/users/{$admin->id}/two-factor")
            ->assertUnprocessable()
            ->assertJsonPath('errors.user.0', 'Je eigen tweestapsverificatie beheer je bij Beveiliging.');

        $this->assertNotNull(User::query()->findOrFail($admin->id)->two_factor_confirmed_at);
    }
}
