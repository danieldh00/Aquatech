<?php

namespace Tests\Feature\Domains\Team;

use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class UsersListTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/team/users')->assertUnauthorized();
    }

    public function test_user_without_beheer_gets_403(): void
    {
        $this->actingAs(User::factory()->withRole('planner')->create())->getJson('/api/team/users')->assertForbidden();
    }

    public function test_wrong_query_gives_422(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/team/users?status=weg')->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->getJson('/api/team/users?per_page=201')->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->getJson('/api/team/users?page=0')->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->getJson('/api/team/users?q[]=x')->assertUnprocessable()->assertJsonValidationErrors('q');
    }

    public function test_list_gives_staff_with_explicit_fields_and_never_secrets(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Anna Beheer', 'email' => 'anna@example.com', 'phone' => '0612345678']);
        User::factory()->withRole('klant')->create(['name' => 'Karel Klant']);

        $this->actingAs($admin)->getJson('/api/team/users')
            ->assertOk()
            ->assertExactJson([
                'data' => [[
                    'id' => $admin->id,
                    'name' => 'Anna Beheer',
                    'email' => 'anna@example.com',
                    'phone' => '0612345678',
                    'role' => ['key' => 'beheerder', 'name' => 'Beheerder'],
                    'rights_added' => [],
                    'rights_removed' => [],
                    'disabled' => false,
                    'disabled_at' => null,
                    'invite_pending' => false,
                    'two_factor_enabled' => true,
                ]],
                'total' => 1,
                'page' => 1,
                'per_page' => 50,
            ]);
    }

    public function test_search_is_case_insensitive_on_name_and_email_and_takes_wildcards_literally(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Anna Beheer', 'email' => 'anna@example.com']);
        User::factory()->withRole('installateur')->create(['name' => 'Bram Monteur', 'email' => 'bram@example.com']);
        User::factory()->withRole('picker')->create(['name' => 'Cor Magazijn', 'email' => 'c.monteur@example.com']);
        $this->actingAs($admin);

        $this->assertSame(['Bram Monteur', 'Cor Magazijn'], $this->names('q=MONTEUR'));
        $this->assertSame(['Anna Beheer'], $this->names('q=anna@'));
        $this->assertSame([], $this->names('q=%25'));
        $this->assertSame([], $this->names('q=a_na'));
    }

    public function test_filters_on_role_and_status(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Anna']);
        User::factory()->withRole('installateur')->create(['name' => 'Bram']);
        User::factory()->withRole('installateur')->disabled()->create(['name' => 'Cor']);
        $this->actingAs($admin);

        $this->assertSame(['Bram', 'Cor'], $this->names('role=installateur'));
        $this->assertSame(['Anna', 'Bram'], $this->names('status=actief'));
        $this->assertSame(['Cor'], $this->names('status=uitgeschakeld'));
        $this->assertSame(['Cor'], $this->names('role=installateur&status=uitgeschakeld'));
        $this->assertSame([], $this->names('role=bestaat-niet'));
    }

    public function test_pages_on_the_server_with_a_total(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'A']);
        foreach (['B', 'C', 'D', 'E'] as $name) {
            User::factory()->withRole('picker')->create(['name' => $name]);
        }
        $this->actingAs($admin);

        $this->getJson('/api/team/users?per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('total', 5)
            ->assertJsonPath('page', 2)
            ->assertJsonPath('per_page', 2)
            ->assertJsonPath('data.0.name', 'C')
            ->assertJsonPath('data.1.name', 'D');
        $this->getJson('/api/team/users?per_page=2&page=9')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('total', 5);
    }

    public function test_list_does_not_query_per_user(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->withRole('picker')->count(5)->create();
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $this->actingAs($admin)->getJson('/api/team/users')->assertOk()->assertJsonCount(6, 'data');

        // The role of the signed-in user, the count, the page, and the roles of that page.
        $this->assertSame(4, $queries);
    }

    public function test_users_of_another_organisation_are_not_listed(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Anna']);
        $foreign = User::factory()->create(['name' => 'Vreemd']);
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        DB::table('users')->where('id', $foreign->id)->update(['tenant_id' => $other->id]);

        $this->actingAs($admin);

        $this->assertSame(['Anna'], $this->names(''));
    }

    /**
     * @return list<string>
     */
    private function names(string $query): array
    {
        $rows = $this->getJson('/api/team/users?'.$query)->assertOk()->json('data');
        $this->assertIsArray($rows);

        $names = [];
        foreach ($rows as $row) {
            $name = is_array($row) ? ($row['name'] ?? null) : null;
            $this->assertIsString($name);
            $names[] = $name;
        }

        return $names;
    }
}
