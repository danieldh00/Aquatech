<?php

namespace Tests\Feature\Domains\Quotes;

use App\Domains\Articles\Article;
use App\Domains\Planner\Plan;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteLine;
use App\Domains\Settings\Modules;
use App\Domains\Team\Role;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Domains\AiConnector\ConnectorTestHelpers;
use Tests\TestCase;

/**
 * A plan to a quote (ADR 0070): the button "Offerte maken" in the planner (POST /api/quotes/from-plan) and the AI tool
 * plan_omzetten (to a concept quote or a work order). The planner core runs for real in Node.
 */
final class QuoteFromPlanTest extends TestCase
{
    use ConnectorTestHelpers, RefreshDatabase;

    /** A lawn of 12 by 8 m with a border. */
    private const array GARDEN = [
        'naam' => 'Tuin Jansen',
        'vlakken' => [
            ['soort' => 'lawn', 'naam' => 'Gazon', 'punten' => [['x' => 0, 'y' => 0], ['x' => 12, 'y' => 0], ['x' => 12, 'y' => 8], ['x' => 0, 'y' => 8]]],
            ['soort' => 'bed', 'naam' => 'Border', 'punten' => [['x' => 0, 'y' => 8], ['x' => 12, 'y' => 8], ['x' => 12, 'y' => 10], ['x' => 0, 'y' => 10]]],
        ],
        'druk' => 3.5, 'debiet' => 2,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->connectorOn();
    }

    public function test_the_planner_button_makes_a_concept_from_an_approved_plan_with_own_prices(): void
    {
        $admin = User::factory()->admin()->create();
        $planId = $this->planWithOwnArticles($admin);

        $this->actingAs($admin);
        $this->postJson('/api/quotes/from-plan', ['plan_id' => $planId])->assertConflict()->assertJsonPath('code', 'plan_not_approved');
        Plan::query()->whereKey($planId)->update(['review_status' => Plan::APPROVED]);

        $made = $this->postJson('/api/quotes/from-plan', ['plan_id' => $planId])->assertCreated()
            ->assertJsonPath('status', 'concept')->assertJsonPath('plan_id', $planId)->assertJsonPath('title', 'Tuin Jansen');
        $quote = Quote::query()->with('lines')->findOrFail($this->idOf($made, 'id'));
        $material = $quote->lines->where('section', 'materiaal');
        $labour = $quote->lines->where('section', 'arbeid');
        $this->assertNotEmpty($material);
        $this->assertNotEmpty($labour);
        // Material keeps the price of the own article (cents, from PHP), labour gets the hourly rate of the settings.
        $this->assertTrue($material->every(fn (QuoteLine $line): bool => $line->article_id !== null && $line->unit_price_cents === 1000));
        $this->assertTrue($labour->every(fn (QuoteLine $line): bool => $line->unit_price_cents === 5500 && $line->quantity_hundredths % 25 === 0));
        $this->assertDatabaseHas('audit_log', ['event' => 'offerte_uit_plan']);
    }

    public function test_the_planner_button_needs_the_rights_and_a_visible_plan(): void
    {
        $owner = User::factory()->admin()->create();
        $plan = new Plan;
        $plan->forceFill(['owner_id' => $owner->id, 'title' => 'Ander plan', 'review_status' => Plan::APPROVED, 'data' => ['areas' => [], 'elements' => [], 'sprinklers' => [], 'zones' => []]])->save();

        $this->postJson('/api/quotes/from-plan', ['plan_id' => $plan->id])->assertUnauthorized();
        $role = new Role;
        $role->forceFill(['key' => 'verkoper', 'name' => 'Verkoper', 'kind' => 'medewerker', 'rights' => ['offertes.volledig', 'offertes.versturen', 'plannen.bewerken'], 'locked' => false, 'is_default' => false])->save();
        // Someone else's plan without plannen.alle: not found.
        $this->actingAs(User::factory()->withRole('verkoper')->create())->postJson('/api/quotes/from-plan', ['plan_id' => $plan->id])->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->actingAs(User::factory()->withRole('planner')->create())->postJson('/api/quotes/from-plan', ['plan_id' => $plan->id])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($owner)->postJson('/api/quotes/from-plan', ['plan_id' => 'geen-uuid'])->assertUnprocessable();
        $this->postJson('/api/quotes/from-plan', ['plan_id' => '00000000-0000-4000-8000-000000000000'])->assertNotFound();
    }

    public function test_plan_omzetten_asks_for_a_customer_then_makes_a_concept_quote(): void
    {
        $admin = User::factory()->admin()->create();
        $token = $this->tokensFor($admin)['access'];
        $planId = $this->makePlan($token);

        $this->callTool($token, 'plan_omzetten', ['planId' => $planId, 'naar' => 'offerte'])->assertOk()
            ->assertJsonPath('result.structuredContent.status', 'terugvragen')->assertJsonPath('result.structuredContent.aangemaakt', false);
        $this->assertSame(0, Quote::query()->count());

        $made = $this->callTool($token, 'plan_omzetten', ['planId' => $planId, 'naar' => 'offerte', 'klant' => ['naam' => 'Jansen']])->assertOk()
            ->assertJsonPath('result.isError', false)
            ->assertJsonPath('result.structuredContent.status', 'concept')
            ->assertJsonPath('result.structuredContent.aanPlanGekoppeld', false);
        $quote = Quote::query()->findOrFail($this->idOf($made, 'result.structuredContent.offerteId'));
        // Not approved: the quote stands apart from the plan, the note says where it came from.
        $this->assertNull($quote->plan_id);
        $this->assertStringContainsString('Tuin Jansen', (string) $quote->internal_note);
        $this->assertGreaterThan(0, $quote->excl_cents);
    }

    public function test_plan_omzetten_makes_a_work_order_with_steps_and_only_own_material(): void
    {
        $admin = User::factory()->admin()->create();
        $planId = $this->planWithOwnArticles($admin);
        $token = $this->tokensFor($admin)['access'];

        $made = $this->callTool($token, 'plan_omzetten', ['planId' => $planId, 'naar' => 'werkorder', 'ookMetOpenPunten' => true])->assertOk()
            ->assertJsonPath('result.isError', false);
        $workOrder = WorkOrder::query()->findOrFail($this->idOf($made, 'result.structuredContent.werkorderId'));
        $this->assertNull($workOrder->quote_id);
        $this->assertNotEmpty($workOrder->data['steps'] ?? []);
        $this->assertNotEmpty($workOrder->data['materials'] ?? []);
        $this->assertSame([], $made->json('result.structuredContent.nietOpDeWerkorder'));
    }

    public function test_plan_omzetten_refuses_without_consent_or_with_the_module_off(): void
    {
        $admin = User::factory()->admin()->create();
        $token = $this->tokensFor($admin)['access'];
        $planId = $this->makePlan($token);

        $this->callTool($token, 'plan_omzetten', ['planId' => $planId, 'naar' => 'iets'])->assertOk()->assertJsonPath('result.isError', true);
        $this->callTool($token, 'plan_omzetten', ['planId' => '00000000-0000-4000-8000-000000000000', 'naar' => 'offerte', 'ookMetOpenPunten' => true])->assertOk()
            ->assertJsonPath('result.structuredContent.fout', 'Geen plan met dit id gevonden.');
        $this->app->make(Modules::class)->update(['offertes' => false]);
        $this->app->forgetInstance(Modules::class);
        $this->callTool($token, 'plan_omzetten', ['planId' => $planId, 'naar' => 'offerte', 'ookMetOpenPunten' => true])->assertOk()->assertJsonPath('result.isError', true);
        $this->assertSame(0, Quote::query()->count());
    }

    /** A plan via plan_maken, then every article of its bill of materials as an own article of 10 euro. */
    private function planWithOwnArticles(User $user): string
    {
        $token = $this->tokensFor($user)['access'];
        $planId = $this->makePlan($token);
        $rows = $this->callTool($token, 'plan_details', ['planId' => $planId])->assertOk()->json('result.structuredContent.stuklijst');
        $this->assertIsArray($rows);
        $this->assertNotEmpty($rows);
        foreach ($rows as $row) {
            $this->assertIsArray($row);
            $article = new Article;
            $article->forceFill(['code' => $row['code'], 'name' => $row['naam'], 'unit' => $row['eenheid'], 'vat_rate' => 21, 'sale_price_cents' => 1000])->save();
        }
        Cache::flush();
        $this->app['auth']->forgetGuards();

        return $planId;
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function idOf(TestResponse $response, string $path): string
    {
        $id = $response->json($path);
        $this->assertIsString($id);

        return $id;
    }

    private function makePlan(string $token): string
    {
        $planId = $this->callTool($token, 'plan_maken', self::GARDEN)->assertOk()->assertJsonPath('result.isError', false)->json('result.structuredContent.planId');
        $this->assertIsString($planId);

        return $planId;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return TestResponse<Response>
     */
    private function callTool(string $token, string $name, array $arguments = []): TestResponse
    {
        return $this->withToken($token)->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => (object) ['name' => $name, 'arguments' => (object) $arguments]], ['Origin' => 'https://claude.ai']);
    }
}
