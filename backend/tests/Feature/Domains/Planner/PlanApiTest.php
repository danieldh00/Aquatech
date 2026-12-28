<?php

namespace Tests\Feature\Domains\Planner;

use App\Domains\Articles\Article;
use App\Domains\Klanten\Customer;
use App\Domains\Planner\Plan;
use App\Domains\Planner\PlanHistory;
use App\Domains\Planner\SprinklerEntry;
use App\Domains\Team\Http\RejectCustomerAccount;
use App\Domains\Team\Role;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The plan API of the planner screen and the Plannenoverzicht (ADR 0076): own plans, all plans with plannen.alle,
 * saving with the background apart, review, timeline, purging and the own sprinkler library.
 */
final class PlanApiTest extends TestCase
{
    use RefreshDatabase;

    private const array LAWN = ['id' => 'a1', 'type' => 'lawn', 'name' => 'Gazon', 'pts' => [['x' => 0, 'y' => 0], ['x' => 10, 'y' => 0], ['x' => 10, 'y' => 5], ['x' => 0, 'y' => 5]]];

    /** As app.js of the planner sends it (_serverData). */
    private const array BACKGROUND = ['dataUrl' => 'data:image/jpeg;base64,AAAA', 'width' => 1200, 'height' => 800, 'x' => 0, 'y' => -1.5, 'scale' => 0.025, 'opacity' => 0.6, 'paper' => ['widthM' => 0.42, 'ratio' => 100]];

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function drawing(array $meta = ['name' => 'Tuin Jansen', 'customer' => 'Jansen', 'address' => 'Dorpsstraat 1']): array
    {
        return ['meta' => $meta, 'areas' => [self::LAWN], 'elements' => [], 'sprinklers' => [['id' => 's1']], 'zones' => [['id' => 'z1', 'color' => '#ff0000']]];
    }

    private function drawer(): User
    {
        $role = new Role;
        $role->forceFill(['key' => 'tekenaar', 'name' => 'Tekenaar', 'kind' => 'medewerker', 'rights' => ['plannen.bewerken'], 'locked' => false, 'is_default' => false])->save();

        return User::factory()->withRole('tekenaar')->create();
    }

    public function test_saves_lists_opens_and_deletes_an_own_plan_with_the_background_apart(): void
    {
        $user = $this->drawer();
        $this->actingAs($user);

        $id = $this->postJson('/api/plans', ['data' => [...$this->drawing(), 'background' => self::BACKGROUND, 'serverId' => 'x', 'serverRevision' => 3]])
            ->assertCreated()->assertJsonPath('title', 'Tuin Jansen')->assertJsonPath('reviewStatus', 'concept')->json('id');
        $this->assertIsString($id);
        $plan = Plan::query()->findOrFail($id);
        $this->assertArrayNotHasKey('background', $plan->data);
        $this->assertArrayNotHasKey('serverId', $plan->data);
        $this->assertArrayNotHasKey('serverRevision', $plan->data);

        $this->getJson('/api/plans')->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.summary.totalM2', 50)->assertJsonPath('items.0.summary.sprinklers', 1)
            ->assertJsonPath('items.0.customer', 'Jansen')->assertJsonMissingPath('items.0.historyCount');
        $this->getJson("/api/plans/{$id}")->assertOk()->assertJsonPath('data.background', self::BACKGROUND)
            ->assertJsonPath('review.status', 'concept');

        // Without the key `background` the stored image stays.
        $this->putJson("/api/plans/{$id}", ['data' => $this->drawing(['name' => 'Tuin Jansen 2'])])->assertOk()->assertJsonPath('title', 'Tuin Jansen 2');
        $this->getJson("/api/plans/{$id}")->assertJsonPath('data.background', self::BACKGROUND);
        // With an empty background it goes.
        $this->putJson("/api/plans/{$id}", ['data' => [...$this->drawing(), 'background' => null]])->assertOk();
        $this->getJson("/api/plans/{$id}")->assertJsonMissingPath('data.background');

        $this->deleteJson("/api/plans/{$id}")->assertOk();
        $this->getJson("/api/plans/{$id}")->assertNotFound();
        $this->getJson('/api/plans')->assertJsonCount(0, 'items');
        $this->assertSame(['aangemaakt', 'bijgewerkt', 'verwijderd'], PlanHistory::query()->orderBy('created_at')->orderBy('action')->pluck('action')->sort()->values()->all());
    }

    public function test_changes_within_half_an_hour_are_one_step_in_the_timeline(): void
    {
        $this->actingAs($this->drawer());
        $id = $this->newPlan();
        $this->putJson("/api/plans/{$id}", ['data' => $this->drawing(['name' => 'Een'])])->assertOk();
        $this->putJson("/api/plans/{$id}", ['data' => $this->drawing(['name' => 'Twee'])])->assertOk();
        $this->assertSame(2, PlanHistory::query()->count());

        $this->travel(31)->minutes();
        $this->putJson("/api/plans/{$id}", ['data' => $this->drawing(['name' => 'Drie'])])->assertOk();
        $this->assertSame(3, PlanHistory::query()->count());
    }

    public function test_only_an_embedded_image_is_kept_as_background(): void
    {
        $this->actingAs($this->drawer());
        foreach (['https://example.org/a.png', 'data:text/html;base64,AAAA', 'data:image/png;base64,AA"><b>', 'data:image/png;base64,'] as $dataUrl) {
            $id = $this->postJson('/api/plans', ['data' => [...$this->drawing(), 'background' => [...self::BACKGROUND, 'dataUrl' => $dataUrl]]])->assertCreated()->json('id');
            $this->assertIsString($id);
            $this->getJson("/api/plans/{$id}")->assertOk()->assertJsonMissingPath('data.background');
        }
    }

    public function test_a_save_on_an_older_revision_is_refused(): void
    {
        $this->actingAs($this->drawer());
        $id = $this->newPlan();
        $this->getJson("/api/plans/{$id}")->assertJsonPath('revision', 1);
        $this->putJson("/api/plans/{$id}", ['data' => $this->drawing(['name' => 'Tablet']), 'revision' => 1])->assertOk()->assertJsonPath('revision', 2);

        $this->putJson("/api/plans/{$id}", ['data' => $this->drawing(['name' => 'Oude pc']), 'revision' => 1])
            ->assertConflict()->assertJsonPath('code', 'plan_changed');
        $this->putJson("/api/plans/{$id}", ['data' => $this->drawing(), 'revision' => 'x'])->assertUnprocessable();
        $this->getJson("/api/plans/{$id}")->assertJsonPath('title', 'Tablet')->assertJsonPath('revision', 2);
    }

    public function test_saving_the_same_drawing_keeps_the_approval_and_the_revision(): void
    {
        $user = $this->drawer();
        $plan = $this->plan($user);
        $this->actingAs($user);
        $drawing = [...$this->drawing(), 'background' => self::BACKGROUND];
        $this->putJson("/api/plans/{$plan->id}", ['data' => $drawing])->assertOk();
        Plan::query()->whereKey($plan->id)->update(['review_status' => Plan::APPROVED]);
        $steps = PlanHistory::query()->count();

        $this->putJson("/api/plans/{$plan->id}", ['data' => array_reverse($drawing, true)])->assertOk()->assertJsonPath('reviewStatus', Plan::APPROVED);
        $this->assertSame($steps, PlanHistory::query()->count());

        // Another scale of the background is a change.
        $this->putJson("/api/plans/{$plan->id}", ['data' => [...$drawing, 'background' => [...self::BACKGROUND, 'scale' => 0.5]]])
            ->assertOk()->assertJsonPath('reviewStatus', Plan::IN_REVIEW);
    }

    public function test_refuses_unsafe_ids_colours_and_a_drawing_without_areas(): void
    {
        $this->actingAs($this->drawer());
        $this->postJson('/api/plans', ['data' => ['meta' => []]])->assertUnprocessable();
        $this->postJson('/api/plans', ['data' => [...$this->drawing(), 'areas' => [[...self::LAWN, 'id' => '<img>']]]])->assertUnprocessable();
        $this->postJson('/api/plans', ['data' => [...$this->drawing(), 'zones' => [['id' => 'z1', 'color' => 'red;']]]])->assertUnprocessable();
        $this->assertSame(0, Plan::query()->count());
    }

    public function test_without_the_right_plannen_every_route_is_403(): void
    {
        $plan = $this->plan(User::factory()->admin()->create());
        $this->actingAs(User::factory()->withRole('picker')->create());

        $this->getJson('/api/plans')->assertForbidden();
        $this->postJson('/api/plans', ['data' => $this->drawing()])->assertForbidden();
        $this->getJson("/api/plans/{$plan->id}")->assertForbidden();
        $this->getJson('/api/sprinkler-library')->assertForbidden();
        $this->getJson('/api/catalog')->assertForbidden();
        $this->deleteJson("/api/plans/{$plan->id}/purge")->assertForbidden();
    }

    public function test_others_plans_only_with_plannen_alle_and_never_of_another_organisation(): void
    {
        $owner = $this->drawer();
        $own = $this->plan($owner);
        $other = $this->plan(User::factory()->staff()->create());
        $foreignTenant = Tenant::query()->create(['name' => 'Andere organisatie']);
        $foreign = new Plan;
        $foreign->forceFill(['tenant_id' => $foreignTenant->id, 'title' => 'Plan van een ander', 'data' => $this->drawing()])->save();

        $this->actingAs($owner);
        $this->getJson('/api/plans?all=1')->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $own->id);
        $this->getJson("/api/plans/{$other->id}")->assertNotFound();
        $this->putJson("/api/plans/{$other->id}", ['data' => $this->drawing()])->assertNotFound();
        $this->deleteJson("/api/plans/{$other->id}")->assertNotFound();

        // plannen.alle may open and change another's plan, but deleting stays with the owner or a beheerder.
        $role = new Role;
        $role->forceFill(['key' => 'teamtekenaar', 'name' => 'Teamtekenaar', 'kind' => 'medewerker', 'rights' => ['plannen.bewerken', 'plannen.alle'], 'locked' => false, 'is_default' => false])->save();
        $this->actingAs(User::factory()->withRole('teamtekenaar')->create());
        $this->getJson("/api/plans/{$other->id}")->assertOk();
        $this->deleteJson("/api/plans/{$other->id}")->assertNotFound();
        $this->assertNull(Plan::query()->whereKey($other->id)->value('deleted_at'));

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/plans?all=1')->assertOk()->assertJsonCount(2, 'items')->assertJsonPath('items.0.historyCount', 0)
            ->assertJsonPath('truncated', false);
        $this->getJson("/api/plans/{$other->id}")->assertOk();
        $this->getJson("/api/plans/{$foreign->id}")->assertNotFound();
        $this->putJson("/api/plans/{$foreign->id}", ['data' => $this->drawing()])->assertNotFound();
        $this->getJson("/api/plans/{$foreign->id}/history")->assertOk()->assertJsonCount(0, 'items');
        $this->deleteJson("/api/plans/{$foreign->id}/purge")->assertNotFound();
        $this->assertSame('Plan van een ander', Plan::query()->withoutGlobalScopes()->whereKey($foreign->id)->value('title'));
    }

    public function test_review_flow_and_a_changed_approved_plan_goes_back_for_review(): void
    {
        // The customer part of this code is dormant since TAK-0170 (customers never use the app API); it keeps its test.
        $this->withoutMiddleware(RejectCustomerAccount::class);
        $customer = User::factory()->withRole('klant')->create();
        $this->actingAs($customer);
        $id = $this->newPlan();
        $this->postJson("/api/plans/{$id}/review-request", ['question' => 'Klopt dit?'])->assertOk()
            ->assertJsonPath('review.status', 'ter_controle')->assertJsonPath('review.question', 'Klopt dit?');
        $this->postJson("/api/plans/{$id}/review", ['action' => 'approve'])->assertForbidden();

        $installer = User::factory()->staff()->create(['name' => 'Piet Installateur']);
        $this->actingAs($installer);
        $this->getJson('/api/plans?all=1&review=ter_controle')->assertJsonCount(1, 'items');
        $this->postJson("/api/plans/{$id}/review", ['action' => 'nee'])->assertUnprocessable();
        $this->postJson("/api/plans/{$id}/review", ['action' => 'approve', 'revision' => 1])->assertOk()
            ->assertJsonPath('review.status', 'goedgekeurd')->assertJsonPath('review.reviewedBy', 'Piet Installateur');
        // The approver may change his own approved plan without losing the approval.
        $this->putJson("/api/plans/{$id}", ['data' => $this->drawing(['name' => 'Bijgewerkt'])])->assertOk()->assertJsonPath('reviewStatus', 'goedgekeurd');

        $this->actingAs($customer);
        $this->putJson("/api/plans/{$id}", ['data' => $this->drawing(['name' => 'Van de klant'])])->assertOk()->assertJsonPath('reviewStatus', 'ter_controle');
        $this->actingAs($installer);
        $this->postJson("/api/plans/{$id}/review", ['action' => 'reopen'])->assertOk()->assertJsonPath('review.status', 'concept');
    }

    public function test_a_customer_opens_saves_and_offers_a_plan_of_his_customer_card(): void
    {
        // The customer part of this code is dormant since TAK-0170 (customers never use the app API); it keeps its test.
        $this->withoutMiddleware(RejectCustomerAccount::class);
        // TAK-0121: a plan taken over from the old app belongs to the customer card (customer_id), not to an owner.
        $account = User::factory()->withRole('klant')->create();
        $card = new Customer;
        $card->forceFill(['name' => 'Jan Tuin', 'user_id' => $account->id])->save();
        $otherAccount = User::factory()->withRole('klant')->create();
        $otherCard = new Customer;
        $otherCard->forceFill(['name' => 'Ander', 'user_id' => $otherAccount->id])->save();
        $plan = new Plan;
        $plan->forceFill(['owner_id' => null, 'customer_id' => $card->id, 'title' => 'Tuin Jan', 'data' => $this->drawing()])->save();

        $this->actingAs($account);
        $this->getJson('/api/plans')->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $plan->id);
        $this->getJson("/api/plans/{$plan->id}")->assertOk()->assertJsonPath('title', 'Tuin Jan');
        $this->putJson("/api/plans/{$plan->id}", ['data' => $this->drawing(['name' => 'Tuin Jan 2'])])->assertOk()->assertJsonPath('title', 'Tuin Jan 2');
        $this->postJson("/api/plans/{$plan->id}/review-request", ['question' => 'Klopt dit?'])->assertOk()->assertJsonPath('review.status', 'ter_controle');

        $this->actingAs($otherAccount);
        $this->getJson('/api/plans')->assertOk()->assertJsonCount(0, 'items');
        $this->getJson("/api/plans/{$plan->id}")->assertNotFound();
        $this->putJson("/api/plans/{$plan->id}", ['data' => $this->drawing()])->assertNotFound();
        $this->postJson("/api/plans/{$plan->id}/review-request", ['question' => 'x'])->assertNotFound();
        $this->deleteJson("/api/plans/{$plan->id}")->assertNotFound();

        $this->actingAs($account);
        $this->deleteJson("/api/plans/{$plan->id}")->assertOk();
    }

    public function test_the_timeline_and_purging_need_the_right_to_all_plans(): void
    {
        $this->actingAs($this->drawer());
        $id = $this->postJson('/api/plans', ['data' => $this->drawing()])->assertCreated()->json('id');
        $this->assertIsString($id);
        $this->actingAs(User::factory()->withRights('plannen.volledig')->create());
        foreach (['/api/admin/plan-requests', '/api/admin/plan-requests.xlsx', "/api/plans/{$id}/history"] as $uri) {
            $this->getJson($uri)->assertForbidden();
        }
        $this->deleteJson("/api/plans/{$id}/purge")->assertForbidden();
        $this->assertDatabaseHas('plans', ['id' => $id]);

        $this->actingAs(User::factory()->withRights('plannen.volledig', 'plannen.alle')->create());
        $this->getJson("/api/plans/{$id}/history")->assertOk();
    }

    public function test_beheer_sees_deleted_plans_the_timeline_a_copy_and_can_purge(): void
    {
        $drawer = $this->drawer();
        $this->actingAs($drawer);
        $id = $this->newPlan();
        $this->deleteJson("/api/plans/{$id}")->assertOk();
        $this->getJson("/api/plans/{$id}/history")->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/plans?all=1')->assertJsonCount(0, 'items');
        $this->getJson('/api/plans?all=1&deleted=1')->assertJsonCount(1, 'items')->assertJsonPath('items.0.historyCount', 2);
        $entries = $this->getJson("/api/plans/{$id}/history")->assertOk()->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.user.displayName', $drawer->name)->json('items');
        $this->assertIsArray($entries);
        $this->assertIsArray($entries[1]);
        $entry = $entries[1]['id'];
        $this->assertIsString($entry);
        $this->getJson("/api/plans/{$id}/history/{$entry}")->assertOk()->assertJsonPath('data.meta.name', 'Tuin Jansen');

        $this->deleteJson("/api/plans/{$id}/purge")->assertOk()->assertJsonPath('plan', true)->assertJsonPath('history', 2);
        $this->assertSame(0, Plan::query()->count());
        $this->assertSame(0, PlanHistory::query()->whereNotNull('snapshot')->count());
        $this->getJson("/api/plans/{$id}/history/{$entry}")->assertNotFound();
        $this->deleteJson('/api/plans/00000000-0000-4000-8000-000000000000/purge')->assertNotFound();
    }

    public function test_the_planner_catalog_gives_the_own_assortment_with_sale_prices(): void
    {
        $article = new Article;
        $article->forceFill(['code' => 'PE-25', 'name' => 'PE-buis 25 mm', 'unit' => 'm', 'vat_rate' => 21, 'sale_price_cents' => 120])->save();
        $this->actingAs(User::factory()->withRights('plannen.bewerken', 'gegevens.artikelprijzen')->create());

        $this->getJson('/api/catalog')->assertOk()
            ->assertJsonPath('assortment', ['PE-25'])->assertJsonPath('unknownCodes', 0)
            ->assertJsonPath('articles.PE-25.name', 'PE-buis 25 mm')
            ->assertJsonPath('articles.PE-25.price', 1.2)
            ->assertJsonPath('articles.PE-25.vatRate', 21)
            ->assertJsonPath('articles.PE-25.inStock', false);

        // Someone who may not see the price of an article draws without it.
        $this->actingAs($this->drawer())->getJson('/api/catalog')->assertOk()
            ->assertJsonPath('articles.PE-25.name', 'PE-buis 25 mm')
            ->assertJsonMissingPath('articles.PE-25.price');
    }

    public function test_the_planner_catalog_knows_old_codes_lower_case_and_own_library_codes(): void
    {
        $converted = $this->article('BUIS-25-PN6', 'PE-buis 25 mm');
        $converted->aliases()->create(['alias' => 'PE-25', 'kind' => 'oud']);
        // The current code of an article wins from the old code of another one.
        $current = $this->article('pe-32', 'PE-buis 32 mm');
        $converted->aliases()->create(['alias' => 'PE-32', 'kind' => 'oud']);
        $own = $this->article('Eigen-15', 'Eigen nozzle');
        $this->article('KOP-123', 'Kan de planner niet plaatsen');
        SprinklerEntry::query()->forceCreate(['kind' => 'nozzle', 'key' => 'eigen-15', 'data' => ['key' => 'eigen-15', 'code' => 'eigen-15']]);
        $this->actingAs(User::factory()->withRights('plannen.bewerken')->create());

        $catalog = $this->getJson('/api/catalog')->assertOk()->assertJsonPath('unknownCodes', 1)
            ->assertJsonPath('articles.PE-25.code', 'BUIS-25-PN6')->assertJsonPath('articles.PE-25.id', $converted->id)
            ->assertJsonPath('articles.PE-32.id', $current->id)->assertJsonPath('articles.EIGEN-15.id', $own->id)->json('assortment');
        $this->assertEqualsCanonicalizing(['PE-25', 'PE-32', 'EIGEN-15'], $catalog);
    }

    public function test_approving_a_plan_that_changed_after_it_was_opened_is_refused(): void
    {
        $this->actingAs($this->drawer());
        $id = $this->newPlan();
        $this->putJson("/api/plans/{$id}", ['data' => $this->drawing(['name' => 'Groter']), 'revision' => 1])->assertOk();

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/plans?all=1')->assertOk()->assertJsonPath('items.0.revision', 2);
        $this->postJson("/api/plans/{$id}/review", ['action' => 'approve', 'revision' => 1])->assertConflict()
            ->assertJsonPath('code', 'plan_changed')->assertJsonPath('message', 'Dit plan is intussen gewijzigd, bekijk het opnieuw.');
        $this->assertSame(Plan::CONCEPT, Plan::query()->findOrFail($id)->review_status);
        $this->postJson("/api/plans/{$id}/review", ['action' => 'approve'])->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->postJson("/api/plans/{$id}/review", ['action' => 'approve', 'revision' => 2])->assertOk()->assertJsonPath('review.status', 'goedgekeurd');
    }

    public function test_sprinkler_library_upload_keeps_only_own_rows_and_resets(): void
    {
        $this->actingAs($this->drawer());
        $this->getJson('/api/sprinkler-library')->assertOk()->assertJsonPath('own', null);
        $this->putJson('/api/sprinkler-library', ['bodies' => [], 'nozzles' => []])->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $nozzle = ['key' => 'eigen-15', 'group' => 'spray', 'name' => 'Eigen nozzle 15', 'arcs' => '90-360', 'rMin' => 3, 'perf' => [['bar' => 2, 'r' => 4.5, 'q' => 300]]];
        $answer = $this->putJson('/api/sprinkler-library', ['bodies' => [], 'nozzles' => [$nozzle]]);
        $answer->assertOk();
        $this->assertGreaterThanOrEqual(1, SprinklerEntry::query()->count(), (string) json_encode($answer->json()));
        $this->getJson('/api/sprinkler-library')->assertOk()->assertJsonPath('own.nozzles.0.key', 'eigen-15');

        $this->putJson('/api/sprinkler-library', ['bodies' => [], 'nozzles' => [['key' => '']]])->assertUnprocessable();
        $this->deleteJson('/api/sprinkler-library')->assertOk()->assertJsonPath('own', null);
        $this->assertSame(0, SprinklerEntry::query()->count());
    }

    private function article(string $code, string $name): Article
    {
        $article = new Article;
        $article->forceFill(['code' => $code, 'name' => $name, 'unit' => 'st', 'vat_rate' => 21, 'sale_price_cents' => 100])->save();

        return $article;
    }

    /** Saves the standard drawing as a new plan of the signed-in user and returns its id. */
    private function newPlan(): string
    {
        $id = $this->postJson('/api/plans', ['data' => $this->drawing()])->assertCreated()->json('id');
        $this->assertIsString($id);

        return $id;
    }

    private function plan(User $owner): Plan
    {
        $plan = new Plan;
        $plan->forceFill(['owner_id' => $owner->id, 'title' => 'Plan', 'data' => $this->drawing()])->save();

        return $plan;
    }
}
