<?php

namespace Tests\Feature\Domains\Team;

use App\Domains\Audit\AuditEntry;
use App\Domains\Team\Rights;
use App\Domains\Team\Role;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class RolesTest extends TestCase
{
    use RefreshDatabase;

    private const array OWN_ROLE = [
        'name' => 'Werkvoorbereider Noord',
        'description' => 'Bereidt het werk voor.',
        'kind' => 'medewerker',
        'rights' => ['planning.bewerken', 'offertes.alle'],
    ];

    public function test_guest_gets_401_on_every_role_route(): void
    {
        $id = $this->role('planner')->id;

        $this->getJson('/api/team/roles')->assertUnauthorized();
        $this->postJson('/api/team/roles', self::OWN_ROLE)->assertUnauthorized();
        $this->putJson("/api/team/roles/{$id}", [])->assertUnauthorized();
        $this->deleteJson("/api/team/roles/{$id}")->assertUnauthorized();
    }

    public function test_user_without_beheer_gets_403_on_every_role_route_also_for_an_unknown_id(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $unknown = (string) Str::uuid7();

        $this->getJson('/api/team/roles')->assertForbidden();
        $this->postJson('/api/team/roles', self::OWN_ROLE)->assertForbidden();
        $this->putJson("/api/team/roles/{$unknown}", [])->assertForbidden();
        $this->deleteJson("/api/team/roles/{$unknown}")->assertForbidden();
    }

    public function test_the_five_default_roles_are_seeded(): void
    {
        $roles = Role::query()->select(['key', 'kind', 'locked', 'is_default', 'rights'])->orderBy('key')->get();

        $this->assertSame(['beheerder', 'installateur', 'klant', 'picker', 'planner'], $roles->pluck('key')->all());
        $this->assertTrue($roles->every(fn (Role $role): bool => $role->is_default));
        $this->assertSame(['beheerder'], $roles->filter(fn (Role $role): bool => $role->locked)->pluck('key')->values()->all());
        $this->assertSame(['klant'], $roles->filter(fn (Role $role): bool => ! $role->isStaff())->pluck('key')->values()->all());
        foreach ($roles as $role) {
            $this->assertNotContains('uitbesteden', $role->rights);
        }
    }

    public function test_list_gives_explicit_fields_and_the_number_of_users(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->withRole('planner')->count(2)->create();

        $response = $this->actingAs($admin)->getJson('/api/team/roles')->assertOk()->assertJsonCount(5, 'data');

        $response->assertJsonPath('data.0.key', 'beheerder')
            ->assertJsonPath('data.0.locked', true)
            ->assertJsonPath('data.0.users_count', 1);
        $planner = $this->row($response->json('data'), 'planner');
        $this->assertSame(
            ['id', 'key', 'name', 'description', 'kind', 'rights', 'locked', 'is_default', 'users_count'],
            array_keys($planner),
        );
        $this->assertSame(2, $planner['users_count']);
        $this->assertSame(Rights::withNeeds($this->role('planner')->rights), $planner['rights']);
        $this->assertContains('planning.volledig', (array) $planner['rights']);
    }

    public function test_list_does_not_query_per_role(): void
    {
        $admin = User::factory()->admin()->create();
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $this->actingAs($admin)->getJson('/api/team/roles')->assertOk();

        // The role of the signed-in user, and the list with its counts.
        $this->assertSame(2, $queries);
    }

    public function test_store_creates_an_own_role_with_a_slug_and_needed_rights(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->postJson('/api/team/roles', self::OWN_ROLE)
            ->assertCreated()
            ->assertJsonPath('key', 'werkvoorbereider-noord')
            ->assertJsonPath('name', 'Werkvoorbereider Noord')
            ->assertJsonPath('kind', 'medewerker')
            ->assertJsonPath('locked', false)
            ->assertJsonPath('is_default', false)
            ->assertJsonPath('users_count', 0)
            ->assertJsonPath('rights', ['offertes.inzien', 'offertes.bewerken', 'offertes.alle', 'planning.inzien', 'planning.bewerken', 'gegevens.artikelprijzen', 'gegevens.projectbedragen', 'gegevens.klantcontact']);

        $role = $this->role('werkvoorbereider-noord');
        $this->assertSame(['offertes.inzien', 'offertes.bewerken', 'offertes.alle', 'planning.inzien', 'planning.bewerken', 'gegevens.artikelprijzen', 'gegevens.projectbedragen', 'gegevens.klantcontact'], $role->rights);
        $this->assertTrue(AuditEntry::query()->where('event', 'team.role_created')->where('user_id', $admin->id)
            ->where('context->role', 'werkvoorbereider-noord')->exists());
    }

    public function test_store_accepts_a_customer_role_with_customer_rights_only(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/team/roles', ['name' => 'Zakelijke klant', 'kind' => 'klant', 'rights' => ['portaal']])
            ->assertCreated()
            ->assertJsonPath('rights', ['portaal']);
        $this->postJson('/api/team/roles', ['name' => 'Klant plus', 'kind' => 'klant', 'rights' => ['facturen.inzien']])
            ->assertUnprocessable()
            ->assertJsonPath('errors.rights.0', 'Het recht "Facturen: inzien" past niet bij deze soort rol.');
    }

    public function test_store_rejects_wrong_input_with_422(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/team/roles', [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'kind', 'rights']);
        $this->postJson('/api/team/roles', [...self::OWN_ROLE, 'kind' => 'gast'])->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->postJson('/api/team/roles', [...self::OWN_ROLE, 'rights' => 'planning'])->assertUnprocessable()->assertJsonValidationErrors('rights');
        $this->postJson('/api/team/roles', [...self::OWN_ROLE, 'rights' => ['bestaat-niet']])
            ->assertUnprocessable()->assertJsonPath('errors.rights.0', 'Onbekend recht.');
        $this->postJson('/api/team/roles', [...self::OWN_ROLE, 'rights' => ['uitbesteden']])
            ->assertUnprocessable()->assertJsonPath('errors.rights.0', 'Onbekend recht.');
        $this->postJson('/api/team/roles', [...self::OWN_ROLE, 'rights' => ['portaal']])
            ->assertUnprocessable()->assertJsonValidationErrors('rights');
        $this->postJson('/api/team/roles', [...self::OWN_ROLE, 'name' => '12'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/team/roles', [...self::OWN_ROLE, 'name' => str_repeat('a', 41)])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_store_never_gives_a_locked_right(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $locked = ['beheer' => 'Gebruikers & rollen', 'inkoop.inzien' => 'Inkoop: inzien', 'gegevens.inkoopprijzen' => 'Inkoopprijzen & kostprijs', 'gegevens.marges' => 'Marges', 'artikelen.prijzen' => 'Artikelen: prijzen wijzigen'];
        foreach ($locked as $right => $label) {
            $this->postJson('/api/team/roles', [...self::OWN_ROLE, 'rights' => ['planning.inzien', $right]])
                ->assertUnprocessable()
                ->assertJsonPath('errors.rights.0', "Het recht \"$label\" is alleen voor de rol Beheerder.");
        }
    }

    public function test_store_rejects_a_name_that_is_taken(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/team/roles', [...self::OWN_ROLE, 'name' => 'planner'])
            ->assertUnprocessable()->assertJsonPath('errors.name.0', 'Er is al een rol met deze naam.');
        $this->postJson('/api/team/roles', self::OWN_ROLE)->assertCreated();
        $this->postJson('/api/team/roles', self::OWN_ROLE)->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_update_changes_name_description_and_rights_of_a_default_role(): void
    {
        $admin = User::factory()->admin()->create();
        $role = $this->role('planner');

        $this->actingAs($admin)->putJson("/api/team/roles/{$role->id}", [
            'name' => 'Planner binnendienst', 'description' => null, 'rights' => ['planning.inzien', 'klanten.bewerken'],
        ])
            ->assertOk()
            ->assertJsonPath('key', 'planner')
            ->assertJsonPath('name', 'Planner binnendienst')
            ->assertJsonPath('description', null)
            ->assertJsonPath('rights', ['klanten.inzien', 'klanten.bewerken', 'planning.inzien', 'gegevens.klantcontact']);

        $this->assertSame(['klanten.inzien', 'klanten.bewerken', 'planning.inzien', 'gegevens.klantcontact'], $this->role('planner')->rights);
        $this->assertTrue(AuditEntry::query()->where('event', 'team.role_updated')->where('user_id', $admin->id)->exists());
    }

    public function test_update_of_the_locked_role_beheerder_gives_422(): void
    {
        $role = $this->role('beheerder');

        $this->actingAs(User::factory()->admin()->create())
            ->putJson("/api/team/roles/{$role->id}", ['name' => 'Baas', 'rights' => ['plannen.inzien']])
            ->assertUnprocessable()
            ->assertJsonPath('errors.rights.0', 'De rol Beheerder ligt vast en is niet te wijzigen.');

        $this->assertContains('beheer', $this->role('beheerder')->rights);
    }

    public function test_update_keeps_an_active_admin_when_a_role_would_lose_beheer(): void
    {
        $own = Role::query()->select(['id', 'key', 'rights'])->where('key', 'planner')->sole();
        DB::table('roles')->where('id', $own->id)->update(['rights' => json_encode(['planning.bewerken', 'beheer'])]);
        $onlyAdmin = User::factory()->withRole('planner')->withTwoFactor()->create();
        User::factory()->admin()->create(['must_change_password' => true]);

        $this->actingAs($onlyAdmin)->putJson("/api/team/roles/{$own->id}", ['name' => 'Planner', 'rights' => ['planning.bewerken']])
            ->assertUnprocessable()
            ->assertJsonPath('errors.rights.0', 'Dit is de laatste actieve beheerder. Geef eerst iemand anders de rol Beheerder.');
        $this->assertContains('beheer', $this->role('planner')->rights);

        User::factory()->admin()->create();
        $this->actingAs($onlyAdmin)->putJson("/api/team/roles/{$own->id}", ['name' => 'Planner', 'rights' => ['planning.bewerken']])
            ->assertOk();
        $this->assertNotContains('beheer', $this->role('planner')->rights);
    }

    public function test_update_rejects_wrong_input_with_422(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->role('planner')->id;
        $customer = $this->role('klant')->id;

        $this->putJson("/api/team/roles/{$id}", [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'rights']);
        $this->putJson("/api/team/roles/{$id}", ['name' => 'Planner', 'rights' => ['beheer']])->assertUnprocessable()->assertJsonValidationErrors('rights');
        $this->putJson("/api/team/roles/{$id}", ['name' => 'Picker', 'rights' => []])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->putJson("/api/team/roles/{$customer}", ['name' => 'Klant', 'rights' => ['voorraad.inzien']])->assertUnprocessable()->assertJsonValidationErrors('rights');
    }

    public function test_update_and_delete_give_404_for_an_unknown_role_and_for_another_organisation(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $unknown = (string) Str::uuid7();
        $foreign = $this->foreignRole();

        $this->putJson("/api/team/roles/{$unknown}", ['name' => 'X', 'rights' => []])->assertNotFound();
        $this->deleteJson("/api/team/roles/{$unknown}")->assertNotFound();
        $this->putJson("/api/team/roles/{$foreign}", ['name' => 'Vreemd', 'rights' => []])->assertNotFound();
        $this->deleteJson("/api/team/roles/{$foreign}")->assertNotFound();
        $this->putJson('/api/team/roles/geen-uuid', ['name' => 'X', 'rights' => []])->assertNotFound();

        $this->assertTrue(DB::table('roles')->where('id', $foreign)->exists());
    }

    public function test_delete_removes_an_own_role_without_users(): void
    {
        $admin = User::factory()->admin()->create();
        $id = $this->actingAs($admin)->postJson('/api/team/roles', self::OWN_ROLE)->assertCreated()->json('id');
        $this->assertIsString($id);

        $this->deleteJson("/api/team/roles/{$id}")->assertNoContent();

        $this->assertFalse(Role::query()->where('id', $id)->exists());
        $this->assertTrue(AuditEntry::query()->where('event', 'team.role_deleted')->where('context->role', 'werkvoorbereider-noord')->exists());
    }

    public function test_delete_of_a_default_role_gives_422(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->deleteJson('/api/team/roles/'.$this->role('picker')->id)
            ->assertUnprocessable()
            ->assertJsonPath('errors.role.0', 'Een standaardrol is niet te verwijderen.');

        $this->assertTrue(Role::query()->where('key', 'picker')->exists());
    }

    public function test_delete_of_a_role_with_users_gives_422(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->postJson('/api/team/roles', self::OWN_ROLE)->assertCreated()->json('id');
        $this->assertIsString($id);
        User::factory()->withRole('werkvoorbereider-noord')->create();

        $this->deleteJson("/api/team/roles/{$id}")
            ->assertUnprocessable()
            ->assertJsonPath('errors.role.0', 'Deze rol heeft nog 1 gebruiker. Geef die eerst een andere rol.');

        User::factory()->withRole('werkvoorbereider-noord')->create();
        $this->deleteJson("/api/team/roles/{$id}")
            ->assertUnprocessable()
            ->assertJsonPath('errors.role.0', 'Deze rol heeft nog 2 gebruikers. Geef hen eerst een andere rol.');
    }

    /**
     * The row with this key from a list in a JSON answer.
     *
     * @return array<array-key, mixed>
     */
    private function row(mixed $rows, string $key): array
    {
        $this->assertIsArray($rows);
        foreach ($rows as $row) {
            if (is_array($row) && ($row['key'] ?? null) === $key) {
                return $row;
            }
        }
        $this->fail("No row with key {$key}.");
    }

    private function role(string $key): Role
    {
        return Role::query()->select(['id', 'key', 'rights'])->where('key', $key)->sole();
    }

    /** A role of another organisation, written around the tenant scope. */
    private function foreignRole(): string
    {
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        $id = (string) Str::uuid7();
        DB::table('roles')->insert([
            'id' => $id, 'tenant_id' => $other->id, 'key' => 'vreemd', 'name' => 'Vreemd', 'kind' => 'medewerker',
            'rights' => '[]', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }
}
