<?php

namespace Tests\Feature\Domains\Team;

use App\Domains\Audit\AuditEntry;
use App\Domains\Team\Rights;
use App\Domains\Team\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Rights that differ per person (ADR 0171, Melding: TAK-0350): only the differences from the role are stored. */
final class PersonalRightsTest extends TestCase
{
    use RefreshDatabase;

    public function test_extra_and_taken_rights_are_stored_as_differences_and_work_at_once(): void
    {
        $admin = User::factory()->admin()->create();
        $picker = User::factory()->withRole('picker')->create();
        $colleague = User::factory()->withRole('picker')->create();
        $wanted = [...array_diff($picker->rights(), ['mobiel.magazijn']), 'voorraad.bewerken'];

        $this->actingAs($admin)->putJson("/api/team/users/{$picker->id}", $this->body($picker, 'picker', $wanted))->assertOk()
            ->assertJsonPath('rights_added', ['voorraad.inzien', 'voorraad.bewerken'])
            ->assertJsonPath('rights_removed', ['mobiel.magazijn']);

        $this->assertTrue($this->fresh($picker)->hasRight('voorraad.bewerken'));
        $this->assertFalse($this->fresh($picker)->hasRight('mobiel.magazijn'));
        $this->actingAs($this->fresh($picker))->getJson('/api/stock')->assertOk();
        $this->actingAs($colleague)->getJson('/api/stock')->assertForbidden();
        $this->assertTrue(AuditEntry::query()->where('event', 'team.user_updated')->where('context->extra', 'voorraad.inzien,voorraad.bewerken')->where('context->beperkt', 'mobiel.magazijn')->exists());
    }

    public function test_a_later_change_of_the_role_reaches_everyone_and_keeps_the_differences(): void
    {
        $admin = User::factory()->admin()->create();
        $picker = User::factory()->withRole('picker')->withRightChanges(['voorraad.bewerken'], ['magazijn.labels'])->create();
        $role = Role::query()->where('key', 'picker')->sole();

        $this->actingAs($admin)->putJson("/api/team/roles/{$role->id}", ['name' => $role->name, 'description' => '', 'rights' => [...$role->rights, 'klanten.inzien']])->assertOk();

        $fresh = $this->fresh($picker);
        $this->assertTrue($fresh->hasRight('klanten.inzien'));
        $this->assertTrue($fresh->hasRight('voorraad.bewerken'));
        $this->assertFalse($fresh->hasRight('magazijn.labels'));
    }

    public function test_without_rights_in_the_request_the_differences_stay_and_with_the_rights_of_the_role_they_go(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $picker = User::factory()->withRole('picker')->withRightChanges(['voorraad.bewerken'])->create();

        $this->putJson("/api/team/users/{$picker->id}", $this->body($picker, 'planner'))->assertOk()->assertJsonPath('role.key', 'planner')->assertJsonPath('rights_added', ['voorraad.bewerken']);

        $planner = Role::query()->where('key', 'planner')->sole();
        $this->putJson("/api/team/users/{$picker->id}", $this->body($picker, 'planner', Rights::ofRole($planner->rights)))->assertOk()->assertJsonPath('rights_added', [])->assertJsonPath('rights_removed', []);
        $this->assertNull($this->fresh($picker)->right_changes);
    }

    public function test_purchasing_margins_costing_and_unknown_rights_are_refused_for_a_person(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $picker = User::factory()->withRole('picker')->create();

        foreach (['inkoop.inzien', 'gegevens.inkoopprijzen', 'gegevens.marges', 'gegevens.nacalculatie', 'artikelen.prijzen', 'mobiel.inkoop', 'beheer', 'bestaat.niet', 'portaal'] as $right) {
            $this->putJson("/api/team/users/{$picker->id}", $this->body($picker, 'picker', [...$picker->rights(), $right]))->assertUnprocessable()->assertJsonValidationErrors('rights');
        }
        $this->assertNull($this->fresh($picker)->right_changes);
        $this->putJson("/api/team/users/{$picker->id}", [...$this->body($picker, 'picker'), 'rights' => 'voorraad.bewerken'])->assertUnprocessable()->assertJsonValidationErrors('rights');
    }

    public function test_nothing_can_be_taken_from_an_administrator(): void
    {
        $admin = User::factory()->admin()->create();
        $second = User::factory()->admin()->withRightChanges([], ['voorraad.inzien', 'werkorders.uitvoerder', 'gegevens.marges'])->create();
        $this->assertSame(Rights::forAdmin(), $second->rights());

        $this->actingAs($admin)->putJson("/api/team/users/{$second->id}", $this->body($second, 'beheerder', ['nieuws.inzien']))->assertOk()->assertJsonPath('rights_added', [])->assertJsonPath('rights_removed', []);

        $this->assertNull($this->fresh($second)->right_changes);
        $this->assertSame(Rights::forAdmin(), $this->fresh($second)->rights());
        $this->actingAs($this->fresh($second))->getJson('/api/me')->assertOk()->assertJsonPath('rights', Rights::forAdmin());
    }

    public function test_only_an_administrator_changes_the_rights_of_a_person(): void
    {
        $picker = User::factory()->withRole('picker')->create();
        $body = $this->body($picker, 'picker', [...$picker->rights(), 'voorraad.bewerken']);
        $this->putJson("/api/team/users/{$picker->id}", $body)->assertUnauthorized();
        $this->actingAs(User::factory()->staff()->create())->putJson("/api/team/users/{$picker->id}", $body)->assertForbidden();
        $this->actingAs($picker)->putJson("/api/team/users/{$picker->id}", $body)->assertForbidden();
    }

    public function test_settings_for_one_person_ask_for_two_factor(): void
    {
        $picker = User::factory()->withRole('picker')->withRightChanges(['instellingen.inzien'])->create();
        $this->actingAs($picker)->getJson('/api/news')->assertForbidden();
        $this->actingAs(User::factory()->withRole('picker')->create())->getJson('/api/news')->assertOk();
    }

    /**
     * @param  array<array-key, string>|null  $rights
     * @return array<string, mixed>
     */
    private function body(User $user, string $role, ?array $rights = null): array
    {
        return ['name' => $user->name, 'role' => $role, ...($rights === null ? [] : ['rights' => array_values($rights)])];
    }

    private function fresh(User $user): User
    {
        return User::query()->findOrFail($user->id);
    }
}
