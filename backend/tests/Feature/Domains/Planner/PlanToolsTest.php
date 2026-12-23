<?php

namespace Tests\Feature\Domains\Planner;

use App\Domains\Articles\Article;
use App\Domains\Mcp\Tools\ToolLimits;
use App\Domains\Planner\Plan;
use App\Domains\Team\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Domains\AiConnector\ConnectorTestHelpers;
use Tests\TestCase;

/**
 * plan_maken and plan_details through the MCP server (ADR 0075): the planner core runs for real in Node, so the AI gets
 * the same plan as the planner screen.
 */
final class PlanToolsTest extends TestCase
{
    use ConnectorTestHelpers, RefreshDatabase;

    /** A lawn of 12 by 8 m with a border and the house. */
    private const array GARDEN = [
        'naam' => 'Tuin Jansen',
        'vlakken' => [
            ['soort' => 'lawn', 'naam' => 'Gazon', 'punten' => [['x' => 0, 'y' => 0], ['x' => 12, 'y' => 0], ['x' => 12, 'y' => 8], ['x' => 0, 'y' => 8]]],
            ['soort' => 'bed', 'naam' => 'Border', 'punten' => [['x' => 0, 'y' => 8], ['x' => 12, 'y' => 8], ['x' => 12, 'y' => 10], ['x' => 0, 'y' => 10]]],
            ['soort' => 'dry', 'naam' => 'Huis', 'punten' => [['x' => 0, 'y' => -6], ['x' => 12, 'y' => -6], ['x' => 12, 'y' => 0], ['x' => 0, 'y' => 0]]],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->connectorOn();
    }

    public function test_without_pressure_and_flow_the_tool_asks_back_and_creates_nothing(): void
    {
        $token = $this->tokensFor(User::factory()->withRole('installateur')->create())['access'];

        $this->callTool($token, 'plan_maken', self::GARDEN)->assertOk()
            ->assertJsonPath('result.isError', false)
            ->assertJsonPath('result.structuredContent.status', 'terugvragen')
            ->assertJsonPath('result.structuredContent.aangemaakt', false);
        $this->assertSame(0, Plan::query()->count());
    }

    public function test_asking_back_does_not_count_for_the_hourly_plan_limit(): void
    {
        $token = $this->tokensFor(User::factory()->withRole('installateur')->create())['access'];
        for ($i = 0; $i < ToolLimits::PLANS_PER_HOUR + 2; $i++) {
            $this->callTool($token, 'plan_maken', self::GARDEN)->assertOk()->assertJsonPath('result.structuredContent.status', 'terugvragen');
        }

        $this->callTool($token, 'plan_maken', [...self::GARDEN, 'druk' => 3.2, 'debiet' => 1.8])->assertOk()
            ->assertJsonPath('result.isError', false)->assertJsonPath('result.structuredContent.status', 'concept');
    }

    public function test_builds_saves_updates_and_summarizes_a_plan(): void
    {
        $user = User::factory()->withRole('installateur')->create();
        $token = $this->tokensFor($user)['access'];

        $made = $this->callTool($token, 'plan_maken', [...self::GARDEN, 'druk' => 3.2, 'debiet' => 1.8])->assertOk()->assertJsonPath('result.isError', false);
        $planId = $made->json('result.structuredContent.planId');
        $this->assertIsString($planId);
        $this->assertGreaterThan(0, $made->json('result.structuredContent.sproeiers.totaal'));
        $this->assertCount(3, (array) $made->json('result.structuredContent.vlakken'));
        $link = $made->json('result.structuredContent.link');
        $this->assertIsString($link);
        $this->assertStringContainsString('/app/beregening/?plan='.$planId, $link);

        $plan = Plan::query()->findOrFail($planId);
        $this->assertSame($user->id, $plan->owner_id);
        $this->assertSame('Tuin Jansen', $plan->title);
        $this->assertSame('ai', $plan->submitted_via);
        $settings = $plan->data['settings'] ?? null;
        $this->assertIsArray($settings);
        $this->assertSame(3.2, $settings['pressure'] ?? null);

        $this->callTool($token, 'plan_maken', [...self::GARDEN, 'naam' => 'Tuin Jansen 2', 'planId' => $planId, 'ookMetAannames' => true])->assertOk()
            ->assertJsonPath('result.structuredContent.bijgewerkt', true)
            ->assertJsonPath('result.structuredContent.planId', $planId)
            ->assertJsonPath('result.structuredContent.aannames.0', 'Waterdruk 3.5 bar aangenomen.');
        $this->assertSame(1, Plan::query()->count());
        $this->assertSame('Tuin Jansen 2', Plan::query()->value('title'));

        $this->callTool($token, 'plan_details', ['planId' => $planId])->assertOk()
            ->assertJsonPath('result.isError', false)
            ->assertJsonPath('result.structuredContent.naam', 'Tuin Jansen 2')
            ->assertJsonPath('result.structuredContent.status', 'concept');
    }

    public function test_the_material_total_needs_the_right_on_job_amounts(): void
    {
        $plan = [...self::GARDEN, 'druk' => 3.2, 'debiet' => 1.8];
        $installer = $this->tokensFor(User::factory()->withRole('installateur')->create())['access'];
        $made = $this->callTool($installer, 'plan_maken', $plan)->assertOk()->assertJsonPath('result.isError', false);
        $seen = [$made, $this->callTool($installer, 'plan_details', ['planId' => $made->json('result.structuredContent.planId')])->assertOk()->assertJsonPath('result.isError', false)];
        foreach ($seen as $answer) {
            $this->assertNotSame([], $answer->json('result.structuredContent.stuklijst'));
            $this->assertStringNotContainsString('totaalMateriaalExclBtw', (string) $answer->getContent());
            $this->assertStringNotContainsString('totaalExclBtw', (string) $answer->getContent());
        }
        $this->app['auth']->forgetGuards();

        $admin = $this->tokensFor(User::factory()->admin()->create())['access'];
        $this->assertArrayHasKey('totaalMateriaalExclBtw', (array) $this->callTool($admin, 'plan_maken', $plan)->assertOk()->json('result.structuredContent'));
    }

    public function test_wrong_input_comes_back_as_readable_problems(): void
    {
        $token = $this->tokensFor(User::factory()->withRole('installateur')->create())['access'];

        $this->callTool($token, 'plan_maken', ['vlakken' => [['soort' => 'lawn', 'punten' => [['x' => 0, 'y' => 0], ['x' => 1, 'y' => 0]]]], 'ookMetAannames' => true])->assertOk()
            ->assertJsonPath('result.isError', true)
            ->assertJsonPath('result.structuredContent.problemen.0', 'vlak 1: geef 3 tot 60 hoekpunten.');
    }

    public function test_a_plan_of_someone_else_is_only_found_with_plannen_alle(): void
    {
        $owner = User::factory()->withRole('installateur')->create();
        $plan = new Plan;
        $plan->forceFill(['owner_id' => $owner->id, 'title' => 'Ander plan', 'data' => ['areas' => [], 'elements' => [], 'sprinklers' => [], 'zones' => []]])->save();

        $role = new Role;
        $role->forceFill(['key' => 'tekenaar', 'name' => 'Tekenaar', 'kind' => 'medewerker', 'rights' => ['plannen.bewerken'], 'locked' => false, 'is_default' => false])->save();
        $other = $this->tokensFor(User::factory()->withRole('tekenaar')->create())['access'];
        $this->callTool($other, 'plan_details', ['planId' => $plan->id])->assertOk()->assertJsonPath('result.isError', true);
        $this->app['auth']->forgetGuards();

        $admin = $this->tokensFor(User::factory()->admin()->create())['access'];
        $this->callTool($admin, 'plan_details', ['planId' => $plan->id])->assertOk()->assertJsonPath('result.isError', false);
        $this->callTool($admin, 'plan_details', ['planId' => 'geen-uuid'])->assertOk()->assertJsonPath('result.structuredContent.fout', 'Geen plan met dit id gevonden.');
        $this->callTool($admin, 'plan_maken', [...self::GARDEN, 'planId' => '00000000-0000-4000-8000-000000000000', 'ookMetAannames' => true])->assertOk()
            ->assertJsonPath('result.structuredContent.fout', 'Dit plan bestaat niet (meer) of is van een ander. Maak een nieuw plan zonder planId.');
    }

    public function test_the_own_assortment_and_prices_go_into_the_calculation(): void
    {
        $article = new Article;
        $article->forceFill(['code' => 'PE-25', 'name' => 'PE-buis 25 mm', 'unit' => 'm', 'vat_rate' => 21, 'sale_price_cents' => 120])->save();
        $token = $this->tokensFor(User::factory()->withRole('installateur')->create())['access'];

        $made = $this->callTool($token, 'plan_maken', [...self::GARDEN, 'druk' => 3.5, 'debiet' => 2])->assertOk()->assertJsonPath('result.isError', false);
        // Only PE pipe is sold here: no sprinkler fits, and the plan says so instead of inventing one.
        $this->assertSame(0, $made->json('result.structuredContent.sproeiers.totaal'));
        $this->assertStringContainsString('eigen assortiment', (string) json_encode($made->json('result.structuredContent.aandachtspunten'), JSON_UNESCAPED_UNICODE));
    }

    public function test_a_calculation_that_cannot_start_gives_a_readable_answer(): void
    {
        Config::set('planner.node', '/bestaat/niet/node');
        $token = $this->tokensFor(User::factory()->withRole('installateur')->create())['access'];

        $this->callTool($token, 'plan_maken', [...self::GARDEN, 'ookMetAannames' => true])->assertOk()->assertJsonPath('result.isError', true);
        $this->assertSame(0, Plan::query()->count());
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
