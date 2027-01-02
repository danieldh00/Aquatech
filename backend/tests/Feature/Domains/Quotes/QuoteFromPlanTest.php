<?php

namespace Tests\Feature\Domains\Quotes;

use App\Domains\Articles\Article;
use App\Domains\Invoices\Http\InvoiceRequest;
use App\Domains\Planner\Plan;
use App\Domains\Quotes\Installation\InstallationInput;
use App\Domains\Quotes\Quote;
use App\Domains\Settings\Modules;
use App\Domains\Team\Role;
use App\Domains\WorkOrders\PlanSource;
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
            ->assertJsonPath('status', 'concept')->assertJsonPath('plan_id', $planId)->assertJsonPath('title', 'Tuin Jansen')
            // Everything waits in "Nog in te delen" (ADR 0172): the customer sees and pays nothing of it yet.
            ->assertJsonPath('kind', 'installatie')->assertJsonPath('excl_cents', 0)->assertJsonPath('lines', []);
        $quote = Quote::query()->with('lines')->findOrFail($this->idOf($made, 'id'));
        $parts = collect(InstallationInput::block($quote->installation ?? [])['unplaced']);
        $material = $parts->where('kind', 'artikel');
        $labour = $parts->where('kind', 'arbeid');
        $this->assertNotEmpty($material);
        $this->assertNotEmpty($labour);
        // Material keeps the price of the own article (cents, from PHP), work comes in hours; no call-out fee.
        $this->assertTrue($material->every(fn (array $part): bool => $part['article_id'] !== null && $part['unit_price_cents'] === 1000));
        $this->assertTrue($labour->every(fn (array $part): bool => $part['minutes_hundredths'] === 6000 && $part['quantity_hundredths'] % 25 === 0));
        $this->assertCount(0, $parts->where('kind', 'kosten'));
        $result = $made->json('installation.result.unplaced');
        $this->assertIsArray($result);
        $this->assertSame($parts->count(), $result['count']);
        $this->assertGreaterThan(0, $result['amount_cents']);
        $this->assertDatabaseHas('audit_log', ['event' => 'offerte_uit_plan']);
    }

    public function test_work_with_a_time_on_its_article_does_not_come_twice(): void
    {
        $admin = User::factory()->admin()->create();
        $planId = $this->planWithOwnArticles($admin);
        Plan::query()->whereKey($planId)->update(['review_status' => Plan::APPROVED]);
        $this->actingAs($admin);
        $keys = fn (): array => array_column((array) $this->postJson('/api/quotes/from-plan', ['plan_id' => $planId])->assertCreated()->json('installation.unplaced'), 'plan_key');
        $this->assertContains('werk:trench', $keys());

        Article::query()->where('code', 'like', 'PE-%')->update(['install_minutes_hundredths' => 600]);
        $after = $keys();
        $this->assertNotContains('werk:trench', $after);
        // Work without an article always comes along.
        $this->assertContains('werk:connection', $after);
        $this->assertContains('werk:commissioning', $after);
    }

    public function test_a_time_on_some_articles_leaves_the_hours_of_the_others(): void
    {
        $admin = User::factory()->admin()->create();
        $planId = $this->planWithOwnArticles($admin);
        Plan::query()->whereKey($planId)->update(['review_status' => Plan::APPROVED]);
        $this->actingAs($admin);
        $make = fn (): TestResponse => $this->postJson('/api/quotes/from-plan', ['plan_id' => $planId])->assertCreated();
        $parts = fn (TestResponse $made): array => array_column(InstallationInput::block(Quote::query()->findOrFail($this->idOf($made, 'id'))->installation ?? [])['unplaced'], 'quantity_hundredths', 'plan_key');
        $before = $parts($make());
        // The work on valves and boxes; only the box gets a time, of 15 minutes.
        $boxes = array_sum(array_filter($before, static fn (int|string $key): bool => str_starts_with((string) $key, 'artikel:BOX-'), ARRAY_FILTER_USE_KEY));
        $this->assertGreaterThan(0, $boxes);
        Article::query()->where('code', 'like', 'BOX-%')->update(['install_minutes_hundredths' => 1500]);

        $made = $make();
        $after = $parts($made);
        $this->assertSame($before['werk:valve'] - intdiv($boxes, 4), $after['werk:valve'] ?? null);
        $this->assertStringContainsString('Niet elk artikel bij dit werk heeft een installatietijd', (string) json_encode($made->json()));
        Article::query()->where('code', 'like', 'VAL-24V%')->update(['install_minutes_hundredths' => 1500]);
        $this->assertArrayNotHasKey('werk:valve', $parts($make()));

        // A box outside the own assortment has no article to put a time on: its hours stay, and the quote says so.
        Article::query()->where('code', 'like', 'BOX-%')->update(['archived_at' => now()]);
        Cache::flush();
        $made = $make();
        $missing = $parts($made);
        $this->assertNotEmpty(array_filter(array_keys($missing), static fn (int|string $key): bool => str_starts_with((string) $key, 'artikel:BOX-')));
        $this->assertArrayHasKey('werk:valve', $missing);
        $this->assertStringContainsString('Niet elk artikel bij dit werk heeft een installatietijd', (string) json_encode($made->json()));
    }

    public function test_update_from_the_plan_keeps_the_grouping_and_puts_new_material_in_the_list(): void
    {
        $admin = User::factory()->admin()->create();
        $planId = $this->planWithOwnArticles($admin);
        Plan::query()->whereKey($planId)->update(['review_status' => Plan::APPROVED]);
        $this->actingAs($admin);
        $made = $this->postJson('/api/quotes/from-plan', ['plan_id' => $planId])->assertCreated();
        $id = $this->idOf($made, 'id');
        $this->getJson('/api/quotes/'.$id.'/plan-update')->assertOk()->assertExactJson(['changes' => []]);

        // Everything of the plan under one post with a typed amount, and an own post without articles.
        $this->putJson('/api/quotes/'.$id, ['kind' => 'installatie', 'plan_id' => $planId, 'customer' => ['name' => 'Jansen'], 'installation' => ['unplaced' => []], 'lines' => [
            ['description' => 'Beregening', 'quantity' => '1', 'unit_price_cents' => 0, 'vat_rate' => 21, 'section' => 'post', 'post' => ['kind' => 'materiaal_werk', 'amount_cents' => 500000, 'parts' => $made->json('installation.unplaced')]],
            ['description' => 'Grond- en straatwerk', 'quantity' => '1', 'unit_price_cents' => 0, 'vat_rate' => 21, 'section' => 'post', 'post' => ['kind' => 'werk', 'expected_minutes_hundredths' => 48000, 'reason' => 'veel wortels']],
        ]])->assertOk()->assertJsonPath('excl_cents', 500000 + 44000);
        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'verzonden'])->assertOk();

        // One sprinkler more in the plan.
        $plan = Plan::query()->findOrFail($planId);
        $data = $plan->data;
        $data['zones'] = [];
        $sprinklers = is_array($data['sprinklers'] ?? null) ? array_values($data['sprinklers']) : [];
        $this->assertIsArray($sprinklers[0] ?? null);
        $data['sprinklers'] = [...$sprinklers, [...$sprinklers[0], 'id' => 'extra', 'x' => 2, 'y' => 2]];
        $plan->forceFill(['data' => $data])->save();

        // Not without the right on quotes, nor with a plan of a colleague that this user may not see.
        $this->actingAs(User::factory()->withRights('klanten')->create())->postJson('/api/quotes/'.$id.'/plan-update')->assertForbidden();
        $seller = User::factory()->withRights('offertes.volledig', 'offertes.alle', 'plannen.inzien')->create();
        foreach (['getJson', 'postJson'] as $call) {
            $this->actingAs($seller)->{$call}('/api/quotes/'.$id.'/plan-update')->assertNotFound()->assertJsonPath('code', 'plan_gone');
        }
        $this->actingAs($seller)->postJson('/api/quotes', ['plan_id' => $planId, 'lines' => []])->assertUnprocessable()->assertJsonValidationErrorFor('plan_id');
        $this->actingAs($admin);

        $response = $this->getJson('/api/quotes/'.$id.'/plan-update')->assertOk();
        $changes = $response->json('changes');
        $this->assertIsArray($changes);
        $this->assertNotEmpty($changes);
        $updated = $this->postJson('/api/quotes/'.$id.'/plan-update')->assertOk()
            ->assertJsonPath('status', 'concept')
            ->assertJsonPath('lines.0.post.amount_cents', 500000)
            ->assertJsonPath('lines.1.description', 'Grond- en straatwerk')
            ->assertJsonPath('excl_cents', 500000 + 44000);
        $this->getJson('/api/quotes/'.$id.'/plan-update')->assertOk()->assertExactJson(['changes' => []]);
        // The quote now holds exactly what the plan asks, over the posts and the list together.
        $total = [];
        foreach ([...(array) $updated->json('lines.0.post.parts'), ...(array) $updated->json('installation.unplaced')] as $part) {
            $clean = InstallationInput::part([...(array) $part, 'quantity_hundredths' => InvoiceRequest::hundredths(is_array($part) && is_string($part['quantity'] ?? null) ? $part['quantity'] : '0')]);
            $total[(string) $clean['plan_key']] = ($total[(string) $clean['plan_key']] ?? 0) + $clean['quantity_hundredths'];
        }
        foreach (array_keys($changes) as $index) {
            $key = $this->idOf($response, 'changes.'.$index.'.plan_key');
            $this->assertSame(InvoiceRequest::hundredths($this->idOf($response, 'changes.'.$index.'.after')), $total[$key] ?? 0, $key);
        }
        foreach (['verzonden', 'akkoord'] as $status) {
            $this->postJson('/api/quotes/'.$id.'/status', ['status' => $status])->assertOk();
        }
        $this->postJson('/api/quotes/'.$id.'/plan-update')->assertConflict()->assertJsonPath('code', 'locked');
        $this->app->make('auth')->forgetGuards();
        $this->postJson('/api/quotes/'.$id.'/plan-update')->assertUnauthorized();
    }

    public function test_the_drawing_goes_to_the_customer_after_acceptance_and_always_to_the_work_order(): void
    {
        $admin = User::factory()->admin()->create();
        $planId = $this->planWithOwnArticles($admin);
        Plan::query()->whereKey($planId)->update(['review_status' => Plan::APPROVED]);
        $this->actingAs($admin);
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false]])->assertOk();
        $id = $this->idOf($this->postJson('/api/quotes/from-plan', ['plan_id' => $planId])->assertCreated(), 'id');
        $this->putJson('/api/quotes/'.$id, ['kind' => 'installatie', 'plan_id' => $planId, 'plan_title' => 'Tuin Jansen', 'customer' => ['name' => 'Jansen'], 'installation' => ['unplaced' => []], 'lines' => [
            ['description' => 'Beregening', 'quantity' => '1', 'unit_price_cents' => 0, 'vat_rate' => 21, 'section' => 'post', 'post' => ['kind' => 'werk', 'amount_cents' => 500000]],
        ]])->assertOk();
        $url = $this->postJson('/api/quotes/'.$id.'/share')->assertOk()->json('share.url');
        $this->assertIsString($url);
        $token = substr($url, (int) strpos($url, '#t=') + 3);
        $this->getJson('/api/public/quote', ['X-Offerte-Token' => $token])->assertOk()->assertJsonPath('plan.title', 'Tuin Jansen')->assertJsonPath('plan.drawing', null);

        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk();
        $drawing = $this->getJson('/api/public/quote', ['X-Offerte-Token' => $token])->assertOk()
            ->assertJsonPath('plan.drawing.areas.0.type', 'lawn')->assertJsonPath('plan.drawing.areas.0.points.1', [12, 0])->json('plan.drawing');
        $this->assertIsArray($drawing);
        $this->assertNotEmpty($drawing['heads'] ?? null);
        $this->postJson('/api/workorders', ['quote_id' => $id])->assertCreated()->assertJsonPath('drawing', $drawing);
    }

    public function test_a_plan_in_use_by_a_quote_is_not_purged_and_a_deleted_one_still_serves_the_work_order(): void
    {
        $admin = User::factory()->admin()->create();
        $planId = $this->planWithOwnArticles($admin);
        Plan::query()->whereKey($planId)->update(['review_status' => Plan::APPROVED]);
        $this->actingAs($admin);
        $id = $this->idOf($this->postJson('/api/quotes/from-plan', ['plan_id' => $planId])->assertCreated(), 'id');

        $this->deleteJson("/api/plans/{$planId}")->assertOk();
        $source = app(PlanSource::class);
        $this->assertNotNull($source->drawing($planId));
        $this->assertNotEmpty($source->zones($planId)['zones'] ?? null);

        $this->deleteJson("/api/plans/{$planId}/purge")->assertConflict()->assertJsonPath('code', 'plan_in_use');
        $this->assertSame($planId, Quote::query()->findOrFail($id)->plan_id);
        // A deleted quote cannot be removed for good, so it does not keep the plan (AVG).
        Quote::query()->whereKey($id)->update(['deleted_at' => now()]);
        $this->deleteJson("/api/plans/{$planId}/purge")->assertOk()->assertJsonPath('plan', true);
    }

    public function test_an_article_with_another_code_stays_linked_and_a_built_in_price_is_marked(): void
    {
        $admin = User::factory()->admin()->create();
        $planId = $this->planWithOwnArticles($admin);
        Plan::query()->whereKey($planId)->update(['review_status' => Plan::APPROVED]);
        $pipe = Article::query()->where('code', 'PE-25')->sole();
        $pipe->aliases()->create(['alias' => 'PE-25', 'kind' => 'oud']);
        $pipe->forceFill(['code' => 'BUIS-25-PN6'])->save();
        Cache::flush();
        $this->actingAs($admin);

        $quote = Quote::query()->findOrFail($this->idOf($this->postJson('/api/quotes/from-plan', ['plan_id' => $planId])->assertCreated(), 'id'));
        $part = collect(InstallationInput::block($quote->installation ?? [])['unplaced'])->firstWhere('article_id', $pipe->id);
        $this->assertNotNull($part);
        $this->assertSame(['BUIS-25-PN6', 'artikel:PE-25', 1000], [$part['code'], $part['plan_key'], $part['unit_price_cents']]);

        // Without any article the planner has only its own list, and the quote says that those prices are a guess.
        Article::query()->update(['archived_at' => now()]);
        Cache::flush();
        $quote = Quote::query()->findOrFail($this->idOf($this->postJson('/api/quotes/from-plan', ['plan_id' => $planId])->assertCreated(), 'id'));
        $material = collect(InstallationInput::block($quote->installation ?? [])['unplaced'])->where('kind', 'artikel');
        $this->assertNotEmpty($material);
        $this->assertTrue($material->every(static fn (array $part): bool => str_ends_with($part['description'], '(indicatieve prijs)')));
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
        $this->actingAs(User::factory()->withRole('verkoper')->withTwoFactor()->create())->postJson('/api/quotes/from-plan', ['plan_id' => $plan->id])->assertNotFound();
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
        $this->assertSame('installatie', $quote->kind);
        $this->assertGreaterThan(0, $made->json('result.structuredContent.nogInTeDelen'));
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

        // The same call again reserves nothing twice (Melding: TAK-0531).
        $this->callTool($token, 'plan_omzetten', ['planId' => $planId, 'naar' => 'werkorder', 'ookMetOpenPunten' => true])->assertOk()
            ->assertJsonPath('result.structuredContent.status', 'terugvragen')->assertJsonPath('result.structuredContent.bestaandNummer', $workOrder->number);
        $this->assertSame(1, WorkOrder::query()->count());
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
