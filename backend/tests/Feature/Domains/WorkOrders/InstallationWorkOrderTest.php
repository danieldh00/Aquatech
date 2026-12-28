<?php

namespace Tests\Feature\Domains\WorkOrders;

use App\Domains\Articles\Article;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\TestCase;

/**
 * From an Installatie quote to the work order (ADR 0172, Melding: TAK-0360, TAK-0361, TAK-0362, TAK-0364, TAK-0365): the
 * posts with material, hours and costs, the check on Gereed, the crew per day, the nacalculatie and who sees the cost.
 */
final class InstallationWorkOrderTest extends TestCase
{
    use RefreshDatabase;
    use StockTestHelpers;

    private Article $pipe;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create(['name' => 'Beheer']));
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false, 'verkooporder-automatisch' => true, 'facturen' => true]])->assertOk();
        app(Settings::class)->set('quoting', ['hourly_rate_cents' => 5500, 'hourly_cost_cents' => 3500, 'km_rate_cents' => 30, 'day_hours_hundredths' => 800, 'installers_per_van' => 2, 'default_installers' => 1]);
        $this->pipe = $this->article('PE.25');
        $this->receive($this->pipe, '100', 100);
    }

    public function test_the_posts_come_along_with_material_hours_costs_and_notes(): void
    {
        $quote = $this->accepted();
        // Never a sales order: the material goes with the work order.
        $this->postJson('/api/quotes/'.$quote.'/order', ['mail' => false])->assertConflict();
        // 48 h in 5 days because of the helper: a day of 8 h on site plus 2 h of travel, not 9.6 h plus travel.
        $made = $this->postJson('/api/workorders', ['quote_id' => $quote])->assertCreated()->assertJsonPath('days', 5)->assertJsonPath('day_hours', 10)
            ->assertJsonPath('data.posts.0.name', 'Leidingwerk')->assertJsonPath('data.posts.0.situation', 'Bestrating')->assertJsonPath('data.posts.0.note', 'poort op slot')
            ->assertJsonPath('data.posts.0.normal_hours', 40)->assertJsonPath('data.posts.0.expected_hours', 48)->assertJsonPath('data.posts.0.reason', 'veel wortels')
            ->assertJsonPath('data.materials.0.article_id', $this->pipe->id)->assertJsonPath('data.materials.0.quantity_hundredths', 4000)->assertJsonPath('data.materials.0.note', 'langs de haag')
            ->assertJsonPath('data.other_costs.0.description', 'Sleuvenfrees')->assertJsonPath('data.other_costs.0.unit_price_cents', 15000);
        $post = $made->json('data.posts.0.id');
        foreach (['data.materials.0.post_id', 'data.other_costs.0.post_id', 'data.steps.3.post_id'] as $path) {
            $this->assertSame($post, $made->json($path), $path);
        }
        $this->assertSame(40.0, (float) DB::table('stock_reservations')->where('article_id', $this->pipe->id)->sum('quantity'));

        // The invoice holds the post as quoted, never what is behind it.
        $id = $this->idOf($made);
        $this->postJson('/api/workorders/'.$id.'/invoice')->assertCreated();
        $this->assertSame(['Leidingwerk'], DB::table('invoice_lines')->pluck('description')->all());
    }

    public function test_a_post_without_material_keeps_the_work_order_open_until_the_beheerder_says_so(): void
    {
        $admin = auth()->user();
        $id = $this->idOf($this->postJson('/api/workorders', ['quote_id' => $this->accepted(['parts' => []])])->assertCreated());
        $url = '/api/workorders/'.$id;
        $this->putJson($url, ['status' => 'gereed'])->assertConflict()->assertJsonPath('code', 'post_without_material');
        $posts = $this->getJson($url)->json('data.posts');
        $this->assertIsArray($posts);
        $ticked = array_map(static fn (mixed $post): array => [...(is_array($post) ? $post : []), 'no_material' => true, 'name' => 'Anders'], $posts);

        // Only the Beheerder may tick it, and nobody renames a post of the quote.
        $this->actingAs(User::factory()->withRights('werkorders.volledig', 'planning.bewerken', 'gegevens.projectbedragen')->create());
        $this->putJson($url, ['data' => ['posts' => $ticked]])->assertOk()->assertJsonPath('data.posts.0.no_material', false);
        $this->assertInstanceOf(User::class, $admin);
        $this->actingAs($admin);
        $this->putJson($url, ['status' => 'gereed', 'data' => ['posts' => $ticked]])->assertOk()->assertJsonPath('data.posts.0.no_material', true)->assertJsonPath('data.posts.0.name', 'Leidingwerk');
    }

    public function test_a_client_that_does_not_know_posts_keeps_the_material_in_its_post(): void
    {
        $id = $this->idOf($this->postJson('/api/workorders', ['quote_id' => $this->accepted()])->assertCreated());
        $line = $this->getJson('/api/workorders/'.$id)->json('data.materials.0');
        $this->assertIsArray($line);
        $this->putJson('/api/workorders/'.$id, ['data' => ['materials' => [[...array_diff_key($line, ['post_id' => 1, 'note' => 1]), 'picked' => true]]]])->assertOk()
            ->assertJsonPath('data.materials.0.picked', true)->assertJsonPath('data.materials.0.post_id', $line['post_id'])->assertJsonPath('data.materials.0.note', 'langs de haag')->assertJsonCount(1, 'data.posts');
    }

    public function test_the_time_in_the_workshop_and_prefab_come_along_and_only_the_beheerder_changes_them(): void
    {
        $part = ['kind' => 'artikel', 'article_id' => $this->pipe->id, 'code' => 'PE.25', 'description' => 'Leiding', 'quantity' => '40', 'unit' => 'm', 'unit_price_cents' => 1850, 'prefab' => true];
        $quote = $this->accepted(['expected_minutes_hundredths' => 60000, 'parts' => [$part]], ['workshop_minutes_hundredths' => 18000, 'own_crew' => null]);
        // 10,0 h expected, 3,0 h in the workshop: 7,0 h on site on one day, plus 2,0 h of travel.
        $made = $this->postJson('/api/workorders', ['quote_id' => $quote])->assertCreated()->assertJsonPath('days', 1)->assertJsonPath('data.workshop_hours', 3)
            ->assertJsonPath('data.materials.0.prefab', true)->assertJsonPath('progress.hours', 10)->assertJsonPath('day_hours', 9);
        $id = $this->idOf($made);
        $url = '/api/workorders/'.$id;
        $before = DB::table('quotes')->where('id', $quote)->value('installation');
        $materials = $this->rows($made->json('data.materials'));
        $materials[0]['prefab'] = false;
        $materials[] = ['id' => 'nieuw', 'description' => 'Bocht', 'quantity_hundredths' => 100, 'unit' => 'st', 'prefab' => true];
        $change = ['data' => ['workshop_hours' => 12, 'materials' => $materials]];

        $admin = auth()->user();
        $this->actingAs(User::factory()->withRights('werkorders.volledig', 'planning.bewerken', 'gegevens.projectbedragen')->create());
        $this->putJson($url, $change)->assertOk()->assertJsonPath('data.workshop_hours', 3)->assertJsonPath('data.materials.0.prefab', true)->assertJsonPath('data.materials.1.prefab', false);

        // More than expected is allowed; a client that does not know the fields keeps them; the quote stays as it was.
        $this->assertInstanceOf(User::class, $admin);
        $this->actingAs($admin);
        $this->putJson($url, $change)->assertOk()->assertJsonPath('data.workshop_hours', 12)->assertJsonPath('day_hours', 0)->assertJsonPath('data.materials.0.prefab', false)->assertJsonPath('data.materials.1.prefab', true);
        unset($materials[1]['prefab']);
        $this->putJson($url, ['data' => ['materials' => $materials]])->assertOk()->assertJsonPath('data.workshop_hours', 12)->assertJsonPath('data.materials.1.prefab', true);
        $this->putJson($url, ['data' => ['workshop_hours' => null]])->assertOk()->assertJsonPath('data.workshop_hours', null)->assertJsonPath('day_hours', 12);
        $this->putJson($url, ['data' => ['workshop_hours' => -1]])->assertUnprocessable()->assertJsonValidationErrors('data.workshop_hours');
        $this->assertSame($before, DB::table('quotes')->where('id', $quote)->value('installation'));

        // Also on a work order without a quote.
        $this->postJson('/api/workorders', ['title' => 'Los werk', 'data' => ['steps' => [['title' => 'Montage', 'hours' => 5]], 'workshop_hours' => 1.5]])->assertCreated()
            ->assertJsonPath('data.workshop_hours', 1.5)->assertJsonPath('day_hours', 3.5);
        // The days are not filled in yet: 20 hours are drawn as part of three days, not as one day of 20 hours.
        $this->postJson('/api/workorders', ['title' => 'Groot werk', 'data' => ['steps' => [['title' => 'Montage', 'hours' => 20]]]])->assertCreated()->assertJsonPath('day_hours', 6.67);
    }

    public function test_several_installers_share_the_hours_and_travel_together(): void
    {
        $quote = $this->accepted([], ['own_crew' => null, 'travel' => ['mode' => 'verdelen', 'km_hundredths' => 10000, 'minutes_hundredths' => 12000, 'installers' => 2]]);
        $total = $this->getJson('/api/quotes/'.$quote)->assertOk()->json('installation.result.planning.total_minutes_hundredths');
        // 48 h with two installers: 24 h on 3 days, plus 3 x 2 h of travel; the same as on the quote.
        $id = $this->idOf($this->postJson('/api/workorders', ['quote_id' => $quote])->assertCreated()->assertJsonPath('days', 3)->assertJsonPath('day_hours', 10));
        $this->assertSame(30 * 6000, $total);
        // The nacalculatie counts the travel of both, in one van.
        $lines = array_column($this->rows($this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->json('lines')), null, 'key');
        $this->assertSame([4800, 1200, 30000], [$lines['uren']['planned_hundredths'], $lines['t:uren']['planned_hundredths'], $lines['t:km']['planned_hundredths']]);
    }

    public function test_the_nacalculatie_uses_the_cost_of_each_person_and_the_planned_travel(): void
    {
        $id = $this->idOf($this->postJson('/api/workorders', ['quote_id' => $this->accepted()])->assertCreated());
        // 48 h with a helper at 50% on 2 days: 40 h alone on 5 days. Travel 5 x 100 km, and 5 x 2 h for the lead installer.
        $costing = $this->getJson('/api/workorders/'.$id.'/costing')->assertOk();
        $lines = array_column($this->rows($costing->json('lines')), null, 'key');
        $this->assertSame([4000, 3500], [$lines['uren']['planned_hundredths'], $lines['uren']['unit_cost_cents']]);
        $this->assertSame([1000, 3500], [$lines['t:uren']['planned_hundredths'], $lines['t:uren']['unit_cost_cents']]);
        $this->assertSame([2000, 2000], [$lines['h:hulp']['planned_hundredths'], $lines['h:hulp']['unit_cost_cents']]);
        $this->assertSame([50000, 30], [$lines['t:km']['planned_hundredths'], $lines['t:km']['unit_cost_cents']]);
        $this->assertArrayNotHasKey('q:0', $lines);
        // Labour 1.400 + helper 320 + travel (150 + 350 + 80) = 2.300; and the machine of 150.
        $costing->assertJsonPath('planned.labour_cents', 140000 + 35000 + 40000)->assertJsonPath('planned.other_cents', 15000 + 15000);

        // Who is there on which day changes the cost, never what the customer pays.
        $revenue = $costing->json('revenue_cents');
        $crew = $this->rows($this->getJson('/api/workorders/'.$id)->json('data.crew_days'));
        $crew[0]['days'] = [1];
        $crew[] = ['kind' => 'bedrijf', 'name' => 'Graafbedrijf', 'hours_hundredths' => 800, 'hired_cents' => 60000];
        $this->putJson('/api/workorders/'.$id, ['data' => ['crew_days' => $crew]])->assertOk()->assertJsonPath('data.crew_days.0.days', [1]);
        $changed = $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->assertJsonPath('revenue_cents', $revenue);
        $lines = array_column($this->rows($changed->json('lines')), null, 'description');
        $this->assertSame(3600, $lines['Uren']['planned_hundredths']);
        $this->assertSame(60000, $lines['Ingehuurd: Graafbedrijf']['unit_cost_cents']);

        // Booked hours land with the person that made them, travel with the travel.
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-05', 'minutes' => 480, 'kind' => 'werk'])->assertCreated();
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-05', 'minutes' => 90, 'kind' => 'reistijd'])->assertCreated();
        DB::table('work_order_hours')->insert([...(array) DB::table('work_order_hours')->where('kind', 'werk')->first(), 'id' => (string) Str::uuid(), 'user_id' => null, 'user_name' => 'hulp', 'minutes' => 300, 'client_id' => null]);
        $lines = array_column($this->rows($this->getJson('/api/workorders/'.$id.'/costing')->json('lines')), null, 'key');
        $this->assertSame([800, 150, 500], [$lines['uren']['actual_hundredths'], $lines['t:uren']['actual_hundredths'], $lines['h:hulp']['actual_hundredths']]);
    }

    public function test_hours_under_another_name_do_not_count_next_to_the_planned_helper(): void
    {
        $id = $this->idOf($this->postJson('/api/workorders', ['quote_id' => $this->accepted()])->assertCreated());
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-05', 'minutes' => 480])->assertCreated();
        DB::table('work_order_hours')->insert([...(array) DB::table('work_order_hours')->first(), 'id' => (string) Str::uuid(), 'user_id' => null, 'user_name' => 'Piet Hulpmans', 'minutes' => 1200, 'client_id' => null]);

        // 28 h were booked, so 28 h count: not the 20 h of the helper and the 10 h of travel on top.
        $costing = $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->assertJsonPath('cost.labour_cents', 2800 * 35);
        $lines = array_column($this->rows($costing->json('lines')), null, 'key');
        $this->assertSame([2800, 0, 0], [$lines['uren']['actual_hundredths'], $lines['h:hulp']['actual_hundredths'], $lines['t:uren']['actual_hundredths']]);
        $this->assertSame([2000, 1000], [$lines['h:hulp']['planned_hundredths'], $lines['t:uren']['planned_hundredths']]);
        $this->assertContains('Niet apart geboekt, dus niet meegeteld: Reistijd (10 uur gepland), Uren Hulp (20 uur gepland). Pas het aantal aan als die uren nog niet bij Uren staan.', (array) $costing->json('warnings'));
    }

    public function test_the_actual_hours_of_the_steps_count_when_nobody_booked_hours(): void
    {
        $plain = $this->idOf($this->postJson('/api/workorders', ['title' => 'Reparatie', 'data' => ['steps' => [['title' => 'Repareren', 'hours' => 4, 'actual_hours' => 7]]]])->assertCreated());
        $this->getJson('/api/workorders/'.$plain.'/costing')->assertOk()->assertJsonPath('lines.0.planned_hundredths', 400)->assertJsonPath('lines.0.actual_hundredths', 700)->assertJsonPath('revenue_cents', 700 * 55);

        // With a crew the helper keeps his part: 5 h more on the steps is 5 h more for the lead installer.
        $id = $this->idOf($this->postJson('/api/workorders', ['quote_id' => $this->accepted()])->assertCreated());
        $steps = $this->rows($this->getJson('/api/workorders/'.$id)->json('data.steps'));
        $this->assertIsNumeric($steps[0]['hours']);
        $steps[0]['actual_hours'] = $steps[0]['hours'] + 5;
        $this->putJson('/api/workorders/'.$id, ['data' => ['steps' => $steps]])->assertOk();
        $lines = array_column($this->rows($this->getJson('/api/workorders/'.$id.'/costing')->json('lines')), null, 'key');
        $this->assertSame([4000, 4500, 2000], [$lines['uren']['planned_hundredths'], $lines['uren']['actual_hundredths'], $lines['h:hulp']['actual_hundredths']]);
    }

    public function test_spread_travel_is_no_cost_of_the_other_lines(): void
    {
        $quote = $this->idOf($this->postJson('/api/quotes', [
            'title' => 'Beregening', 'kind' => 'installatie', 'customer' => ['name' => 'Jan Tuin'],
            'lines' => [['key' => 'huur', 'description' => 'Huur kraan', 'quantity' => '1', 'unit_price_cents' => 10000, 'vat_rate' => 21, 'section' => 'overig', 'discount_type' => 'pct', 'discount_bp' => 1000]],
            'installation' => ['travel' => ['mode' => 'verdelen', 'km_hundredths' => 10000, 'minutes_hundredths' => 6000, 'days' => 1]],
        ])->assertCreated());
        $this->postJson('/api/quotes/'.$quote.'/status', ['status' => 'akkoord'])->assertOk();
        $id = $this->idOf($this->postJson('/api/workorders', ['quote_id' => $quote])->assertCreated());
        $costing = $this->getJson('/api/workorders/'.$id.'/costing')->assertOk();
        $lines = array_column($this->rows($costing->json('lines')), null, 'key');
        $this->assertSame(9000, $lines['q:0']['unit_cost_cents']);
        $this->assertGreaterThan(9000, $costing->json('revenue_cents'));
    }

    public function test_only_whoever_sees_the_nacalculatie_sees_or_changes_what_the_crew_costs(): void
    {
        $id = $this->idOf($this->postJson('/api/workorders', ['quote_id' => $this->accepted()])->assertCreated());
        $this->getJson('/api/workorders/'.$id)->assertJsonPath('data.crew_days.0.cost_rate_cents', 2000);
        $this->actingAs(User::factory()->withRights('werkorders.volledig', 'planning.bewerken', 'gegevens.projectbedragen')->create());
        $answer = $this->getJson('/api/workorders/'.$id)->assertOk()->assertJsonPath('data.crew_days.0.name', 'Hulp');
        foreach (['cost_rate_cents', 'tempo_pct', 'hired_cents'] as $hidden) {
            $this->assertStringNotContainsString('"'.$hidden.'"', (string) $answer->getContent());
        }
        $this->putJson('/api/workorders/'.$id, ['data' => ['crew_days' => []]])->assertOk()->assertJsonCount(1, 'data.crew_days');
        $excel = $this->get('/api/workorders/'.$id.'.xlsx')->assertOk()->baseResponse;
        $this->assertStringNotContainsString('Kosten per uur', (string) $excel->getContent());
        $this->assertSame('2000', DB::table('work_orders')->where('id', $id)->selectRaw("data #>> '{crew_days,0,cost_rate_cents}' as cost")->value('cost'));
    }

    public function test_what_is_behind_a_post_never_reaches_the_customer_without_its_quote(): void
    {
        $quote = $this->accepted();
        $id = $this->idOf($this->postJson('/api/workorders', ['quote_id' => $quote])->assertCreated());
        $number = DB::table('quotes')->where('id', $quote)->value('number');
        $this->assertIsString($number);
        $this->deleteJson('/api/quotes/'.$quote.'?confirm='.$number)->assertConflict()->assertJsonPath('code', 'has_work_order');
        DB::table('quotes')->where('id', $quote)->update(['deleted_at' => now()]);
        $this->postJson('/api/workorders/'.$id.'/invoice')->assertConflict()->assertJsonPath('code', 'posts_without_quote');

        // Nobody moves material out of its post: loose material is shown to the customer.
        $materials = $this->rows($this->getJson('/api/workorders/'.$id)->json('data.materials'));
        $post = $materials[0]['post_id'];
        $materials[0]['post_id'] = '';
        $materials[] = ['id' => 'nieuw', 'description' => 'Bocht', 'quantity_hundredths' => 100, 'unit' => 'st', 'post_id' => 'bestaat-niet'];
        $this->putJson('/api/workorders/'.$id, ['data' => ['materials' => $materials]])->assertOk()
            ->assertJsonPath('data.materials.0.post_id', $post)->assertJsonPath('data.materials.1.post_id', '');
    }

    public function test_orders_work_orders_and_invoices_show_and_filter_the_kind_of_their_quote(): void
    {
        $work = $this->idOf($this->postJson('/api/workorders', ['quote_id' => $this->accepted()])->assertCreated());
        $invoice = $this->postJson('/api/workorders/'.$work.'/invoice')->assertCreated()->json('invoice_id');
        $this->assertIsString($invoice);
        $this->postJson('/api/invoices/'.$invoice.'/finalize')->assertOk();
        $trade = $this->idOf($this->postJson('/api/quotes', ['title' => 'Buis', 'kind' => 'handel', 'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com'], 'lines' => [
            ['code' => 'PE.25', 'article_id' => $this->pipe->id, 'description' => 'Leiding', 'quantity' => '10', 'unit' => 'm', 'unit_price_cents' => 300, 'vat_rate' => 21, 'section' => 'materiaal'],
        ]])->assertCreated());
        $this->postJson('/api/quotes/'.$trade.'/status', ['status' => 'akkoord'])->assertOk();
        if (DB::table('web_orders')->where('quote_id', $trade)->doesntExist()) {
            $this->postJson('/api/quotes/'.$trade.'/order', ['mail' => false])->assertCreated();
        }
        // Only an Installatie quote can be picked for a work order, and only a Handel quote for an order.
        $loose = $this->accepted();
        $this->getJson('/api/workorder-sources/quotes')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $loose);
        $this->getJson('/api/quotes/'.$loose.'/order')->assertOk()->assertJsonPath('open.lines', []);
        $this->getJson('/api/quotes/'.$trade.'/order')->assertOk()->assertJsonCount(1, 'open.lines');
        $order = $this->rows($this->getJson('/api/webshop/orders?sales_kind=handel')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.sales_kind_label', 'Handel')->json('data'))[0]['id'];
        $this->assertIsString($order);
        DB::table('invoices')->insert([...(array) DB::table('invoices')->where('id', $invoice)->first(), 'id' => (string) Str::uuid(), 'status' => 'concept', 'number' => null, 'number_prefix' => null, 'number_year' => null, 'number_sequence' => null, 'finalized_at' => null, 'quote_id' => null, 'work_order_id' => null, 'web_order_id' => $order]);

        $this->getJson('/api/webshop/orders?sales_kind=installatie')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/workorders?sales_kind=installatie')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.sales_kind', 'installatie');
        $this->getJson('/api/workorders?sales_kind=handel')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/invoices?sales_kind=installatie')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $invoice);
        $this->getJson('/api/invoices?sales_kind=handel')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.sales_kind', 'handel');
        foreach (['webshop/orders', 'workorders', 'invoices'] as $list) {
            $this->getJson('/api/'.$list.'?sales_kind=anders')->assertUnprocessable();
        }

        // The tiles and the Excel of Resultaat per project split revenue and margin.
        $tiles = array_column($this->rows($this->getJson('/api/kpis')->assertOk()->json('kpis')), 'detail', 'key');
        $this->assertIsString($tiles['omzet']);
        $this->assertStringContainsString('installatie € ', $tiles['omzet']);
        $this->assertStringNotContainsString('installatie € 0,00', $tiles['omzet']);
        $this->get('/api/workorders-results.xlsx')->assertOk();
    }

    /**
     * An accepted quote with one post: 40 m of pipe, 48 hours instead of 40, a machine, travel and a helper on two days.
     *
     * @param  array<string, mixed>  $post
     * @param  array<string, mixed>  $installation
     */
    private function accepted(array $post = [], array $installation = []): string
    {
        $quote = $this->idOf($this->postJson('/api/quotes', [
            'title' => 'Beregening', 'kind' => 'installatie', 'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com'],
            'lines' => [['key' => 'post1', 'description' => 'Leidingwerk', 'quantity' => '1', 'unit_price_cents' => 0, 'vat_rate' => 21, 'section' => 'post', 'note' => 'poort op slot', 'post' => [
                'kind' => 'materiaal_werk', 'situation' => 'bestrating', 'expected_minutes_hundredths' => 288000, 'reason' => 'veel wortels', 'parts' => [
                    ['kind' => 'artikel', 'article_id' => $this->pipe->id, 'code' => 'PE.25', 'description' => 'Leiding', 'quantity' => '40', 'unit' => 'm', 'unit_price_cents' => 1850, 'note' => 'langs de haag'],
                    ['kind' => 'arbeid', 'description' => 'Montage', 'quantity' => '40', 'unit' => 'uur', 'minutes_hundredths' => 6000],
                    ['kind' => 'kosten', 'description' => 'Sleuvenfrees', 'quantity' => '1', 'unit_price_cents' => 15000],
                ], ...$post,
            ]]],
            'installation' => [
                'travel' => ['mode' => 'verdelen', 'km_hundredths' => 10000, 'minutes_hundredths' => 12000],
                'own_crew' => ['helpers' => [['key' => 'hulp', 'name' => 'Hulp', 'cost_rate_cents' => 2000, 'tempo_pct' => 50, 'days' => 2]], 'companies' => []],
                ...$installation,
            ],
        ])->assertCreated());
        $this->postJson('/api/quotes/'.$quote.'/status', ['status' => 'akkoord'])->assertOk();

        return $quote;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(mixed $value): array
    {
        $rows = [];
        foreach (is_array($value) ? $value : [] as $row) {
            $clean = [];
            foreach (is_array($row) ? $row : [] as $key => $field) {
                $clean[(string) $key] = $field;
            }
            $rows[] = $clean;
        }

        return $rows;
    }

    /**
     * @param  TestResponse<covariant Response>  $response
     */
    private function idOf(TestResponse $response): string
    {
        $id = $response->json('id');
        $this->assertIsString($id);

        return $id;
    }
}
