<?php

namespace Tests\Feature\Domains\WorkOrders;

use App\Domains\Orderpick\OrderShipped;
use App\Domains\Settings\Settings;
use App\Domains\Team\Role;
use App\Domains\Webshop\Orders\WebOrder;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\OrderRows;
use Tests\Support\RecordsApiContract;
use Tests\TestCase;

/**
 * Nacalculatie per work order (ADR 0170) and the result per project (Melding: TAK-0356, TAK-0357): rights, organisation, the
 * module, the figures with and without a quote, saving, the invoiced revenue and the Excel files.
 */
final class WorkOrderCostingTest extends TestCase
{
    use OrderRows;
    use RecordsApiContract, RefreshDatabase;
    use StockTestHelpers;

    public function test_needs_sign_in_the_right_nacalculatie_and_the_module(): void
    {
        $this->getJson('/api/workorders/'.Str::uuid().'/costing')->assertUnauthorized();

        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/workorders', ['title' => 'Reparatie'])->assertCreated());
        $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        $this->actingAs($this->worker());
        $this->getJson('/api/workorders/'.$id)->assertOk();
        $this->getJson('/api/workorders/'.$id.'/costing')->assertForbidden();
        $this->get('/api/workorders/'.$id.'/costing.xlsx')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['nacalculatie' => false]])->assertOk();
        $this->getJson('/api/workorders/'.$id.'/costing')->assertConflict()->assertJsonPath('code', 'module_off');
        $this->get('/api/workorders/'.$id.'/costing.xlsx')->assertConflict();
    }

    public function test_unknown_or_foreign_work_order_gives_404(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $foreign = $this->id($this->postJson('/api/workorders', ['title' => 'Elders'])->assertCreated());
        DB::table('work_orders')->where('id', $foreign)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);

        foreach ([(string) Str::uuid(), $foreign] as $id) {
            $this->getJson('/api/workorders/'.$id.'/costing')->assertNotFound();
            $this->get('/api/workorders/'.$id.'/costing.xlsx')->assertNotFound();
        }
    }

    public function test_writing_needs_the_same_rights_and_valid_lines(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/workorders', ['title' => 'Reparatie'])->assertCreated());
        $calls = [['PUT', ''], ['POST', '/preview'], ['POST', '/finalize']];
        $body = ['revision' => 0, 'lines' => []];
        foreach ($calls as [$method, $path]) {
            $this->json($method, '/api/workorders/'.$id.'/costing'.$path, ['revision' => 0, 'lines' => [['key' => 'm:1', 'kind' => 'kapot', 'actual_hundredths' => -1]]])
                ->assertUnprocessable()->assertJsonValidationErrors(['lines.0.kind', 'lines.0.actual_hundredths']);
            $this->json($method, '/api/workorders/'.Str::uuid().'/costing'.$path, $body)->assertNotFound();
        }
        $this->putJson('/api/workorders/'.$id.'/costing', ['lines' => []])->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->putJson('/api/workorders/'.$id.'/costing', ['revision' => 0, 'lines' => [['key' => 'm:1', 'kind' => 'uren', 'actual_hundredths' => 100]]])->assertUnprocessable()->assertJsonPath('code', 'costing_text');

        $this->actingAs($this->worker());
        foreach ($calls as [$method, $path]) {
            $this->json($method, '/api/workorders/'.$id.'/costing'.$path, $body)->assertForbidden();
        }
        $this->app['auth']->forgetGuards();
        foreach ($calls as [$method, $path]) {
            $this->json($method, '/api/workorders/'.$id.'/costing'.$path, $body)->assertUnauthorized();
        }
    }

    public function test_without_a_quote_planned_and_registered_are_compared_at_cost(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        app(Settings::class)->set('quoting', ['hourly_rate_cents' => 6000, 'hourly_cost_cents' => 3000]);
        $article = $this->article('KBI.20.12');
        $this->receive($article, '10', 100);
        $id = $this->id($this->postJson('/api/workorders', [
            'title' => 'Reparatie',
            'data' => [
                'steps' => [['title' => 'Repareren', 'hours' => 2]],
                'materials' => [['article_id' => $article->id, 'code' => 'KBI.20.12', 'description' => 'Knie', 'quantity_hundredths' => 400, 'unit' => 'st']],
                'other_costs' => [['description' => 'Parkeren', 'quantity_hundredths' => 100, 'unit_price_cents' => 500, 'vat_rate' => 21]],
            ],
        ])->assertCreated());

        // Nothing registered: actual is as planned.
        $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()
            ->assertJsonPath('status', 'concept')->assertJsonPath('revision', 0)->assertJsonPath('planned.total_cents', 400 + 6000 + 500)->assertJsonPath('cost.total_cents', 6900);

        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-05', 'minutes' => 90])->assertCreated();
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'article_id' => $article->id, 'quantity_hundredths' => 300])->assertCreated();
        $costing = $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()
            ->assertJsonPath('lines.0.planned_hundredths', 400)->assertJsonPath('lines.0.actual_hundredths', 300)->assertJsonPath('lines.0.cost_cents', 300)
            ->assertJsonPath('lines.1.kind', 'uren')->assertJsonPath('lines.1.planned_hundredths', 200)->assertJsonPath('lines.1.actual_hundredths', 150)
            ->assertJsonPath('cost.total_cents', 300 + 4500 + 500)->assertJsonPath('cost.complete', true)
            // Expected revenue = the invoice it would make: 3 x 2,50 + 1,5 h x 60 + 5,00.
            ->assertJsonPath('revenue_source', 'schatting')->assertJsonPath('revenue_cents', 750 + 9000 + 500)->assertJsonPath('margin_cents', 10250 - 5300);

        // The preview computes with typed lines and saves nothing.
        $lines = array_map(static fn (mixed $line): array => is_array($line) ? ['key' => $line['key'], 'kind' => $line['kind'], 'actual_hundredths' => $line['actual_hundredths'], 'unit_cost_cents' => $line['unit_cost_cents']] : [], $this->listOf($costing->json('lines')));
        $lines[0]['unit_cost_cents'] = 99999;
        $lines[1]['actual_hundredths'] = 200;
        $lines[2]['unit_cost_cents'] = 800;
        $lines[] = ['key' => 'm:a', 'kind' => 'overig', 'description' => 'Kraan', 'actual_hundredths' => 100, 'unit_cost_cents' => 2500];
        // The cost of an article is that of the system, whatever is sent.
        $total = 300 + 6000 + 800 + 2500;
        $this->postJson('/api/workorders/'.$id.'/costing/preview', ['lines' => $lines])->assertOk()->assertJsonPath('cost.total_cents', $total)->assertJsonPath('revision', 0);
        $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->assertJsonPath('cost.total_cents', 5300);
        $this->putJson('/api/workorders/'.$id.'/costing', ['revision' => 0, 'lines' => $lines])->assertOk()->assertJsonPath('cost.total_cents', $total)->assertJsonPath('revision', 1)->assertJsonPath('lines.1.edited', true);

        // The lines of a screen that was opened before a registration are refused: that material would count as not used.
        $basis = $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->json('basis');
        $this->postJson('/api/workorders/'.$id.'/costing/preview', ['basis' => $basis, 'lines' => $lines])->assertOk()->assertJsonPath('basis', $basis);

        // An untouched line of a concept follows a later registration; a changed one stays as the administrator left it.
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'article_id' => $article->id, 'quantity_hundredths' => 200])->assertCreated();
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-06', 'minutes' => 60])->assertCreated();
        $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->assertJsonPath('lines.0.actual_hundredths', 500)->assertJsonPath('lines.1.actual_hundredths', 200);
        $this->postJson('/api/workorders/'.$id.'/costing/preview', ['basis' => $basis, 'lines' => $lines])->assertConflict()->assertJsonPath('code', 'costing_changed');
        $this->putJson('/api/workorders/'.$id.'/costing', ['revision' => 1, 'basis' => $basis, 'lines' => $lines])->assertConflict()->assertJsonPath('code', 'costing_changed');

        // Final freezes the cost prices.
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->postJson('/api/workorders/'.$id.'/costing/finalize', ['revision' => 1])->assertOk()->assertJsonPath('cost.total_cents', $total + 200)->assertJsonPath('status', 'definitief');
        DB::table('articles')->where('id', $article->id)->update(['cost_price_cents' => 900]);
        app(Settings::class)->set('quoting', ['hourly_rate_cents' => 6000, 'hourly_cost_cents' => 9000]);
        $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->assertJsonPath('cost.total_cents', $total + 200);
        $this->putJson('/api/workorders/'.$id.'/costing', ['revision' => 2, 'lines' => $lines])->assertConflict()->assertJsonPath('code', 'costing_final');
    }

    public function test_descriptions_as_long_as_their_sources_allow_can_be_previewed_saved_and_finalized(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false]])->assertOk();
        $long = str_repeat('x', 500);
        $quote = $this->id($this->postJson('/api/quotes', [
            'title' => 'Beregening', 'customer' => ['name' => 'Jan Tuin'],
            'lines' => [['description' => $long, 'quantity' => '1', 'unit' => 'st', 'unit_price_cents' => 1000, 'vat_rate' => 21, 'section' => 'overig']],
        ])->assertCreated());
        $this->postJson('/api/quotes/'.$quote.'/status', ['status' => 'akkoord'])->assertOk();
        $url = '/api/workorders/'.$this->id($this->postJson('/api/workorders', ['quote_id' => $quote])->assertCreated());
        $this->postJson($url.'/extras', ['kind' => 'uren', 'description' => $long, 'quantity_hundredths' => 100, 'unit_price_cents' => 5000, 'vat_rate' => 21])->assertCreated();

        // As the screen does: every line goes back with its own description.
        $lines = array_map(static fn (mixed $line): array => array_intersect_key((array) $line, array_flip(['key', 'kind', 'article_id', 'description', 'unit', 'actual_hundredths', 'unit_cost_cents'])), $this->listOf($this->getJson($url.'/costing')->assertOk()->json('lines')));
        $this->assertSame([$long, $long], array_column($lines, 'description'));
        $this->postJson($url.'/costing/preview', ['lines' => $lines])->assertOk();
        $revision = $this->putJson($url.'/costing', ['revision' => 0, 'lines' => $lines])->assertOk()->json('revision');
        $this->putJson($url, ['status' => 'gereed'])->assertOk();
        $this->postJson($url.'/costing/finalize', ['revision' => $revision, 'lines' => $lines])->assertOk()->assertJsonPath('status', 'definitief');
    }

    public function test_with_a_quote_the_revenue_is_the_quote_until_it_is_invoiced(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false]])->assertOk();
        app(Settings::class)->set('quoting', ['hourly_rate_cents' => 6000, 'hourly_cost_cents' => 3000]);
        $article = $this->article('KBI.20.12');
        $this->receive($article, '10', 100);
        $quote = $this->id($this->postJson('/api/quotes', [
            'title' => 'Beregening', 'customer' => ['name' => 'Jan Tuin'], 'discount_type' => 'pct', 'discount_bp' => 1000,
            'lines' => [
                ['code' => 'KBI.20.12', 'description' => 'Knie', 'quantity' => '2', 'unit' => 'st', 'unit_price_cents' => 1250, 'vat_rate' => 21, 'section' => 'materiaal'],
                ['description' => 'Aanleg', 'quantity' => '1,5', 'unit' => 'uur', 'unit_price_cents' => 5500, 'vat_rate' => 21, 'section' => 'arbeid'],
                ['description' => 'Regensensor', 'quantity' => '1', 'unit' => 'st', 'unit_price_cents' => 2000, 'vat_rate' => 21, 'section' => 'materiaal', 'optional' => true, 'selected' => false],
            ],
        ])->assertCreated());
        $this->postJson('/api/quotes/'.$quote.'/status', ['status' => 'akkoord'])->assertOk();
        $id = $this->id($this->postJson('/api/workorders', ['quote_id' => $quote])->assertCreated());
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-05', 'minutes' => 120])->assertCreated();
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'article_id' => $article->id, 'quantity_hundredths' => 300])->assertCreated();
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'description' => 'Losse koppeling', 'quantity_hundredths' => 100])->assertCreated();

        $costing = $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()
            ->assertJsonPath('planned.total_cents', 200 + 4500)
            ->assertJsonPath('cost.total_cents', 300 + 6000)
            ->assertJsonPath('cost.complete', false)
            ->assertJsonPath('revenue_source', 'offerte')
            // 2 x 12,50 + 1,5 h x 55, minus 10%.
            ->assertJsonPath('revenue_cents', 9675)
            ->assertJsonPath('margin_cents', 9675 - 6300)
            ->assertJsonPath('margin_bp', 3488);
        $this->assertCount(3, $this->listOf($costing->json('lines')));
        $this->assertCount(2, $this->listOf($costing->json('warnings')));

        // The invoice of the work order is the quote, without the extra registered material. A draft only warns.
        $invoice = $this->postJson('/api/workorders/'.$id.'/invoice')->assertCreated()->json('invoice_id');
        $this->assertIsString($invoice);
        $this->assertSame(9675, DB::table('invoices')->where('id', $invoice)->value('excl_cents'));
        $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->assertJsonPath('invoiced.concepts', 1)->assertJsonPath('revenue_source', 'offerte')->assertJsonPath('revenue_cents', 9675);
        $this->postJson('/api/invoices/'.$invoice.'/finalize')->assertOk();
        $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()
            ->assertJsonPath('revenue_source', 'factuur')
            ->assertJsonPath('invoiced.count', 1)
            ->assertJsonPath('revenue_cents', 9675);

        $file = $this->get('/api/workorders/'.$id.'/costing.xlsx')->assertOk();
        $this->assertStringStartsWith('PK', (string) $file->getContent());
        $this->assertSame(1, DB::table('audit_log')->where('event', 'nacalculatie_export')->count());

        // The invoice bills the quote, so it is also the revenue of the work order that replaces a cancelled one.
        $this->putJson('/api/workorders/'.$id, ['status' => 'geannuleerd'])->assertOk();
        $next = $this->id($this->postJson('/api/workorders', ['quote_id' => $quote])->assertCreated());
        $this->assertNotSame($id, $next);
        $this->getJson('/api/workorders/'.$next.'/costing')->assertOk()->assertJsonPath('revenue_source', 'factuur')->assertJsonPath('revenue_cents', 9675);
        $this->postJson('/api/workorders/'.$next.'/invoice')->assertConflict()->assertJsonPath('code', 'already_invoiced');
    }

    public function test_result_per_project_groups_and_says_the_same_as_the_nacalculatie(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        app(Settings::class)->set('quoting', ['hourly_rate_cents' => 6000, 'hourly_cost_cents' => 3000]);
        $first = $this->id($this->postJson('/api/workorders', ['title' => 'Reparatie', 'customer' => ['name' => 'Jan Tuin'], 'data' => ['steps' => [['title' => 'Repareren', 'hours' => 2]]]])->assertCreated());
        $second = $this->id($this->postJson('/api/workorders', ['title' => 'Onderhoud', 'data' => ['steps' => [['title' => 'Onderhoud', 'hours' => 1]]]])->assertCreated());
        $this->postJson('/api/workorders', ['title' => 'Nog bezig'])->assertCreated();
        foreach ([$first, $second] as $id) {
            $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        }
        $this->postJson('/api/workorders/'.$first.'/costing/finalize', ['revision' => 0])->assertOk();
        DB::table('work_orders')->where('id', $second)->update(['completed_at' => '2026-01-31 23:30:00+00']);

        $this->getJson('/api/workorders-results')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('count', 2)->assertJsonCount(2, 'groups')
            ->assertJsonPath('totals.revenue_cents', 18000)->assertJsonPath('totals.cost_cents', 9000)->assertJsonPath('totals.margin_cents', 9000)->assertJsonPath('totals.margin_bp', 5000);
        $this->getJson('/api/workorders-results?status=definitief')->assertOk()->assertJsonPath('count', 1)->assertJsonPath('groups.0.rows.0.id', $first)
            ->assertJsonPath('groups.0.rows.0.margin_cents', $this->getJson('/api/workorders/'.$first.'/costing')->json('margin_cents'));
        $this->getJson('/api/workorders-results?q=tuin')->assertOk()->assertJsonPath('count', 1);
        // Finished at half past midnight Dutch time on 1 February.
        $this->getJson('/api/workorders-results?from=2026-02-01&to=2026-02-01')->assertOk()->assertJsonPath('count', 1)->assertJsonPath('groups.0.rows.0.completed_on', '2026-02-01');
        $this->getJson('/api/workorders-results?from=2026-02-02&to=2026-02-01')->assertUnprocessable();

        // Two work orders of one quote are one project with a subtotal.
        $quote = $this->quoteRow();
        DB::table('work_orders')->where('id', $first)->update(['quote_id' => $quote, 'quote_number' => 'O-1', 'deleted_at' => null]);
        $this->getJson('/api/workorders-results?q=O-1')->assertOk()->assertJsonPath('groups.0.label', 'Offerte O-1');
        $this->assertStringStartsWith('PK', (string) $this->get('/api/workorders-results.xlsx')->assertOk()->getContent());

        $this->putJson('/api/admin/modules', ['flags' => ['nacalculatie' => false]])->assertOk();
        $this->getJson('/api/workorders-results')->assertConflict()->assertJsonPath('code', 'module_off');
        $this->actingAs(User::factory()->staff()->create());
        $this->getJson('/api/workorders-results')->assertForbidden();
        $this->get('/api/workorders-results.xlsx')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/workorders-results')->assertUnauthorized();
    }

    public function test_a_credited_deposit_is_not_the_revenue_of_the_work_order(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false, 'verkooporder-automatisch' => false, 'facturen' => true]])->assertOk();
        $quote = $this->id($this->postJson('/api/quotes', [
            'title' => 'Beregening', 'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com'], 'deposit' => ['on' => true, 'type' => 'amount', 'bp' => 0, 'cents' => 5000],
            'lines' => [['description' => 'Aanleg', 'quantity' => '1', 'unit' => 'uur', 'unit_price_cents' => 55000, 'vat_rate' => 21, 'section' => 'arbeid']],
        ])->assertCreated());
        $this->postJson('/api/quotes/'.$quote.'/status', ['status' => 'akkoord'])->assertOk();
        if (DB::table('invoices')->where('quote_id', $quote)->doesntExist()) {
            $this->postJson('/api/quotes/'.$quote.'/deposit-invoice')->assertCreated();
        }
        $deposit = DB::table('invoices')->where('quote_id', $quote)->sole()->id;
        $this->assertIsString($deposit);
        $this->makeFinal($deposit);
        $id = $this->id($this->postJson('/api/workorders', ['quote_id' => $quote])->assertCreated());
        $this->postJson('/api/invoices/'.$deposit.'/credit')->assertSuccessful();
        $credit = DB::table('invoices')->where('credit_of_id', $deposit)->sole()->id;
        $this->assertIsString($credit);
        $this->makeFinal($credit);
        $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->assertJsonPath('revenue_source', 'offerte')->assertJsonPath('revenue_cents', 55000);

        // Once the work is invoiced the deposit and its credit note cancel each other out.
        $invoice = $this->postJson('/api/workorders/'.$id.'/invoice')->assertCreated()->json('invoice_id');
        $this->assertIsString($invoice);
        $this->makeFinal($invoice);
        $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->assertJsonPath('revenue_source', 'factuur')->assertJsonPath('revenue_cents', 55000);
    }

    private function makeFinal(string $invoice): void
    {
        if (DB::table('invoices')->where('id', $invoice)->value('status') === 'concept') {
            $this->postJson('/api/invoices/'.$invoice.'/finalize')->assertOk();
        }
    }

    public function test_margin_per_own_hour_per_project_and_as_average(): void
    {
        $owner = User::factory()->admin()->create(['name' => 'Eigenaar']);
        $helper = User::factory()->admin()->create(['name' => 'Hulp']);
        $this->actingAs($owner);
        app(Settings::class)->set('quoting', ['hourly_rate_cents' => 6000, 'hourly_cost_cents' => 3000]);
        // Own hours, travel included, and hours of a helper; a second work order of the same quote; one with only the helper.
        $make = function (array $hours) use ($owner, $helper): string {
            $id = $this->id($this->postJson('/api/workorders', ['title' => 'Klus'])->assertCreated());
            foreach ($hours as $entry) {
                [$who, $kind, $minutes] = $this->listOf($entry);
                $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-05', 'minutes' => $minutes, 'kind' => $kind, 'user_id' => $who === 'own' ? $owner->id : $helper->id])->assertCreated();
            }
            $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();

            return $id;
        };
        $first = $make([['own', 'werk', 480], ['own', 'reistijd', 120], ['helper', 'werk', 300]]);
        $second = $make([['helper', 'werk', 120]]);
        $third = $make([['helper', 'werk', 600]]);

        $this->getJson('/api/workorders-results')->assertOk()->assertJsonPath('owner', null)->assertJsonPath('totals.margin_per_own_hour_cents', null);
        $this->putJson('/api/workorders-results/owner', ['user_id' => 'x'])->assertUnprocessable();
        $this->putJson('/api/workorders-results/owner', ['user_id' => (string) Str::uuid()])->assertUnprocessable()->assertJsonPath('code', 'invalid_assignee');
        $foreign = User::factory()->admin()->create();
        DB::table('users')->where('id', $foreign->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->putJson('/api/workorders-results/owner', ['user_id' => $foreign->id])->assertUnprocessable()->assertJsonPath('code', 'invalid_assignee');
        $this->putJson('/api/workorders-results/owner', ['user_id' => $owner->id])->assertOk()->assertJsonPath('owner.name', 'Eigenaar');

        $rows = function () use ($owner): array {
            $byId = [];
            foreach ($this->listOf($this->getJson('/api/workorders-results')->assertOk()->assertJsonPath('owner.id', $owner->id)->json('groups')) as $group) {
                foreach ($this->listOf($this->listOf($group)['rows']) as $row) {
                    $id = $this->listOf($row)['id'];
                    $this->assertIsString($id);
                    $byId[$id] = $row;
                }
            }

            return $byId;
        };
        // Revenue 15 h x 60, cost 15 h x 30 = 450 margin, plus 10 own hours x 30 that do not count: 750 in 10 hours.
        $row = $this->listOf($rows()[$first]);
        $this->assertSame([45000, 1000, 7500], [$row['margin_cents'], $row['own_hours_hundredths'], $row['margin_per_own_hour_cents']]);
        $this->assertNull($this->listOf($rows()[$third])['margin_per_own_hour_cents']);
        $this->getJson('/api/workorders-results')->assertJsonPath('totals.own_hours_hundredths', 1000)->assertJsonPath('totals.margin_per_own_hour_cents', 7500);

        // As one project the other work order counts too.
        $plan = $this->id($this->postJson('/api/plans', ['data' => ['meta' => ['name' => 'Tuin'], 'areas' => [], 'elements' => [], 'sprinklers' => [], 'zones' => []]])->assertCreated());
        // The project without own hours stays out of the average.
        DB::table('work_orders')->whereIn('id', [$first, $second])->update(['plan_id' => $plan, 'plan_title' => 'Tuin']);
        $report = $this->getJson('/api/workorders-results')->assertOk();
        $project = $this->listOf(array_column($this->listOf($report->json('groups')), null, 'label')['Plan Tuin']);
        $margin = array_sum(array_column($this->listOf($project['rows']), 'own_margin_cents'));
        $this->assertSame((int) round($margin / 10), $this->listOf($project['totals'])['margin_per_own_hour_cents']);
        $report->assertJsonPath('totals.margin_per_own_hour_cents', (int) round($margin / 10));

        // The administrator halves the hours in the nacalculatie: the owner keeps his share of the line.
        DB::table('work_orders')->whereIn('id', [$first, $second])->update(['plan_id' => null]);
        $this->putJson('/api/workorders/'.$first.'/costing', ['revision' => 0, 'lines' => [['key' => 'uren', 'kind' => 'uren', 'actual_hundredths' => 750]]])->assertOk();
        $this->assertSame(500, $this->listOf($rows()[$first])['own_hours_hundredths']);

        $this->assertStringContainsString('Marge per eigen uur', $this->sheetText((string) $this->get('/api/workorders-results.xlsx')->assertOk()->getContent()));
        $this->putJson('/api/workorders-results/owner', ['user_id' => null])->assertOk()->assertJsonPath('owner', null);

        $this->actingAs($this->worker());
        $this->putJson('/api/workorders-results/owner', ['user_id' => $owner->id])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->putJson('/api/workorders-results/owner', ['user_id' => $owner->id])->assertUnauthorized();
    }

    /** All XML of a workbook, to look for a text in it. */
    private function sheetText(string $workbook): string
    {
        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        $this->assertIsString($file);
        file_put_contents($file, $workbook);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($file));
        $text = '';
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $text .= (string) $zip->getFromIndex($index);
        }
        $zip->close();
        unlink($file);

        return $text;
    }

    public function test_contract_of_the_results(): void
    {
        $owner = User::factory()->admin()->create(['name' => 'Eigenaar']);
        $this->actingAs($owner);
        app(Settings::class)->set('quoting', ['hourly_rate_cents' => 6000, 'hourly_cost_cents' => 3000]);
        $this->putJson('/api/workorders-results/owner', ['user_id' => $owner->id])->assertOk();
        $id = $this->id($this->postJson('/api/workorders', ['title' => 'Klus'])->assertCreated());
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-05', 'minutes' => 60])->assertCreated();
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->assertContract('workorders-results', $this->getJson('/api/workorders-results'));
    }

    public function test_material_invoiced_by_a_sales_order_is_not_extra_work_on_the_final_invoice(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false]])->assertOk();
        $article = $this->article('KBI.20.12');
        $this->receive($article, '10', 100);
        $quote = $this->id($this->postJson('/api/quotes', [
            'title' => 'Beregening', 'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com'],
            'lines' => [
                ['code' => 'KBI.20.12', 'description' => 'Knie', 'quantity' => '2', 'unit' => 'st', 'unit_price_cents' => 1250, 'vat_rate' => 21, 'section' => 'materiaal'],
                ['description' => 'Aanleg', 'quantity' => '1', 'unit' => 'uur', 'unit_price_cents' => 5500, 'vat_rate' => 21, 'section' => 'arbeid'],
            ],
        ])->assertCreated());
        $this->postJson('/api/quotes/'.$quote.'/status', ['status' => 'akkoord'])->assertOk();
        $this->orderFromOldQuote($quote);
        $id = $this->id($this->postJson('/api/workorders', ['quote_id' => $quote])->assertCreated());
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'article_id' => $article->id, 'quantity_hundredths' => 200])->assertCreated();

        $invoice = $this->postJson('/api/workorders/'.$id.'/invoice')->assertCreated()->json('invoice_id');
        $this->assertIsString($invoice);
        $this->assertSame(0, DB::table('invoice_lines')->where('invoice_id', $invoice)->where('description', 'like', 'Meerwerk%')->count());
        $this->assertSame(1, DB::table('invoice_lines')->where('invoice_id', $invoice)->count());
    }

    public function test_next_to_a_sales_order_only_the_labour_and_its_part_of_the_deposit_count(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false, 'verkooporder-automatisch' => false, 'facturen' => true]])->assertOk();
        $this->receive($this->article('KBI.20.12'), '10', 100);
        // Without a deposit, with one that the work order invoice deducts, with one that the order deducted before, and with
        // one that an order that is paid up front keeps for itself (ADR 0173).
        foreach ([[0, false, false], [5000, false, false], [5000, true, false], [5000, false, true]] as [$deposit, $orderFirst, $prepaid]) {
            $quote = $this->id($this->postJson('/api/quotes', [
                'title' => 'Beregening', 'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com'],
                ...($deposit === 0 ? [] : ['deposit' => ['on' => true, 'type' => 'amount', 'bp' => 0, 'cents' => $deposit]]),
                'lines' => [
                    ['code' => 'KBI.20.12', 'description' => 'Knie', 'quantity' => '2', 'unit' => 'st', 'unit_price_cents' => 1250, 'vat_rate' => 21, 'section' => 'materiaal'],
                    ['description' => 'Huur graafmachine', 'quantity' => '1', 'unit' => 'dag', 'unit_price_cents' => 50000, 'vat_rate' => 21, 'section' => 'overig'],
                    ['description' => 'Aanleg', 'quantity' => '1', 'unit' => 'uur', 'unit_price_cents' => 5500, 'vat_rate' => 21, 'section' => 'arbeid'],
                ],
            ])->assertCreated());
            $this->postJson('/api/quotes/'.$quote.'/status', ['status' => 'akkoord'])->assertOk();
            if ($deposit > 0 && DB::table('invoices')->where('quote_id', $quote)->doesntExist()) {
                $this->postJson('/api/quotes/'.$quote.'/deposit-invoice')->assertCreated();
            }
            foreach (DB::table('invoices')->where('quote_id', $quote)->where('status', 'concept')->pluck('id') as $open) {
                $this->assertIsString($open);
                $this->postJson('/api/invoices/'.$open.'/finalize')->assertOk();
            }
            $this->assertSame($deposit === 0 ? 0 : 1, DB::table('invoices')->where('quote_id', $quote)->whereNotNull('deposit')->where('status', 'definitief')->count());
            $order = $this->orderFromOldQuote($quote);
            $this->assertIsString($order);
            if (! $prepaid) {
                WebOrder::query()->whereKey($order)->update(['payment_method' => WebOrder::ON_ACCOUNT, 'pay_status' => null, 'deposit_deduction' => null]);
            }
            $id = $this->id($this->postJson('/api/workorders', ['quote_id' => $quote])->assertCreated());
            if ($orderFirst) {
                WebOrder::query()->whereKey($order)->update(['status' => WebOrder::SHIPPED]);
                OrderShipped::dispatch($order);
                $this->assertSame(1, DB::table('invoice_lines')->whereIn('invoice_id', DB::table('invoices')->select('id')->where('web_order_id', $order))->where('is_deposit', true)->count());
            }

            // Revenue is the labour of 55,00 before the invoice, with a draft and once it is final; the order has the rest.
            $check = function (string $source) use ($id): void {
                $costing = $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->assertJsonPath('revenue_source', $source)->assertJsonPath('revenue_cents', 5500)->assertJsonPath('cost.other_cents', 0);
                $this->assertNotContains('Huur graafmachine', array_column($this->listOf($costing->json('lines')), 'description'));
            };
            $check('offerte');
            $invoice = $this->postJson('/api/workorders/'.$id.'/invoice')->assertCreated()->json('invoice_id');
            $this->assertIsString($invoice);
            $this->assertSame($deposit === 0 || $orderFirst || $prepaid ? 0 : 1, DB::table('invoice_lines')->where('invoice_id', $invoice)->where('is_deposit', true)->count());
            $check('offerte');
            $this->postJson('/api/invoices/'.$invoice.'/finalize')->assertOk();
            $check('factuur');
        }
    }

    /**
     * A staff member with work orders but without the right `nacalculatie`.
     */
    private function worker(): User
    {
        $role = new Role;
        $role->forceFill(['key' => 'uitvoerder-'.Str::lower(Str::random(6)), 'name' => 'Uitvoerder', 'kind' => 'medewerker', 'locked' => false, 'description' => '', 'rights' => ['werkorders.volledig', 'werkorders.uitvoerder']])->save();

        return User::factory()->create(['role_id' => $role->id]);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function listOf(mixed $value): array
    {
        $this->assertIsArray($value);

        return $value;
    }

    /**
     * @param  TestResponse<JsonResponse>  $response
     */
    private function id(TestResponse $response): string
    {
        $id = $response->json('id');
        $this->assertIsString($id);

        return $id;
    }

    /** The sales order of a quote from before the kinds (ADR 0172): converted first, marked Installatie by the migration. */
    private function orderFromOldQuote(string $quote): mixed
    {
        DB::table('quotes')->where('id', $quote)->update(['kind' => 'handel']);
        $order = $this->postJson('/api/quotes/'.$quote.'/order', ['mail' => false])->assertCreated()->json('order.id');
        DB::table('quotes')->where('id', $quote)->update(['kind' => 'installatie']);

        return $order;
    }
}
