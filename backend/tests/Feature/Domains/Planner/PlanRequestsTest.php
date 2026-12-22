<?php

namespace Tests\Feature\Domains\Planner;

use App\Domains\Planner\Plan;
use App\Domains\Planner\PlanHistory;
use App\Domains\Team\Role;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Beheer > Aanvragen: the timeline of all plans with filters and Excel, for beheer only, one organisation. */
final class PlanRequestsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function drawing(string $name, string $customer): array
    {
        return ['meta' => ['name' => $name, 'customer' => $customer, 'address' => 'Dorpsstraat 1'], 'areas' => [], 'elements' => [], 'sprinklers' => [], 'zones' => []];
    }

    private function drawer(): User
    {
        $role = new Role;
        $role->forceFill(['key' => 'tekenaar', 'name' => 'Tekenaar', 'kind' => 'medewerker', 'rights' => ['plannen.bewerken'], 'locked' => false, 'is_default' => false])->save();

        return User::factory()->withRole('tekenaar')->create();
    }

    public function test_it_needs_beheer(): void
    {
        $this->getJson('/api/admin/plan-requests')->assertUnauthorized();
        $this->actingAs($this->drawer());
        $this->getJson('/api/admin/plan-requests')->assertForbidden();
        $this->getJson('/api/admin/plan-requests.xlsx')->assertForbidden();
    }

    public function test_it_lists_and_filters_the_timeline_of_all_plans(): void
    {
        $drawer = $this->drawer();
        $this->actingAs($drawer);
        /** @var string $keep */
        $keep = $this->postJson('/api/plans', ['data' => $this->drawing('Tuin Jansen', 'Jansen')])->assertCreated()->json('id');
        /** @var string $gone */
        $gone = $this->postJson('/api/plans', ['data' => $this->drawing('Tuin Pieters', 'Pieters')])->assertCreated()->json('id');
        $this->deleteJson("/api/plans/{$gone}")->assertOk();

        $this->actingAs(User::factory()->admin()->create());
        $all = $this->getJson('/api/admin/plan-requests')->assertOk();
        $this->assertSame(3, $all->json('total'));
        $this->assertSame(1, $this->getJson('/api/admin/plan-requests?q=jansen')->json('total'));
        $this->assertSame(1, $this->getJson('/api/admin/plan-requests?action=verwijderd')->json('total'));
        $this->assertSame(3, $this->getJson('/api/admin/plan-requests?user='.$drawer->id)->json('total'));
        $this->assertSame(0, $this->getJson('/api/admin/plan-requests?user='.User::factory()->create()->id)->json('total'));
        $this->assertSame(0, $this->getJson('/api/admin/plan-requests?from=2999-01-01')->json('total'));
        $this->assertSame(0, $this->getJson('/api/admin/plan-requests?to=2000-01-01')->json('total'));
        $this->assertSame(3, $this->getJson('/api/admin/plan-requests?to=2999-01-01')->json('total'));
        $this->getJson('/api/admin/plan-requests?action=nope')->assertUnprocessable();

        /** @var array<string, mixed> $row */
        $row = $this->getJson('/api/admin/plan-requests?q=jansen')->json('data.0');
        /** @var array{displayName: string} $rowUser */
        $rowUser = $row['user'];
        $this->assertSame($keep, $row['plan_id']);
        $this->assertSame('Jansen', $row['customer']);
        $this->assertSame('Dorpsstraat 1', $row['address']);
        $this->assertFalse($row['plan_deleted']);
        $this->assertSame($drawer->name, $rowUser['displayName']);
        /** @var list<array<string, mixed>> $goneRows */
        $goneRows = $this->getJson('/api/admin/plan-requests?q=pieters')->json('data');
        $this->assertTrue(collect($goneRows)->every(static fn (array $entry): bool => $entry['plan_deleted'] === true));
    }

    public function test_the_timeline_of_another_organisation_stays_out(): void
    {
        $foreignTenant = Tenant::query()->create(['name' => 'Andere organisatie']);
        $foreign = new Plan;
        $foreign->forceFill(['tenant_id' => $foreignTenant->id, 'title' => 'Plan van een ander', 'data' => $this->drawing('Ander', 'Vreemd')])->save();
        $entry = new PlanHistory;
        $entry->forceFill(['tenant_id' => $foreignTenant->id, 'plan_id' => $foreign->id, 'action' => 'aangemaakt', 'title' => 'Plan van een ander', 'summary' => []])->save();

        $this->actingAs(User::factory()->admin()->create());
        $this->assertSame(0, $this->getJson('/api/admin/plan-requests')->assertOk()->json('total'));
        $this->get('/api/admin/plan-requests.xlsx')->assertOk();
    }

    public function test_it_exports_to_excel(): void
    {
        $this->actingAs($this->drawer());
        $this->postJson('/api/plans', ['data' => $this->drawing('Tuin Jansen', 'Jansen')])->assertCreated();

        $this->actingAs(User::factory()->admin()->create());
        $response = $this->get('/api/admin/plan-requests.xlsx')->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('PK', (string) $response->getContent());
    }
}
