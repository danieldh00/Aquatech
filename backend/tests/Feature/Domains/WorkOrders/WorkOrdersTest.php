<?php

namespace Tests\Feature\Domains\WorkOrders;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Klanten\Customer;
use App\Domains\Monitoring\MonitoringChecks;
use App\Domains\Monitoring\MonitoringSettings;
use App\Domains\Settings\Settings;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockLevel;
use App\Domains\Stock\StockMovement;
use App\Domains\Team\Role;
use App\Domains\WorkOrders\PlanSource;
use App\Domains\WorkOrders\QuoteSource;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\OrderRows;
use Tests\TestCase;

/**
 * The work order API (ADR 0080): rights, organisation, saving, planning, hours and material with the stock, the
 * invoice and the timesheet.
 */
final class WorkOrdersTest extends TestCase
{
    use OrderRows;
    use RefreshDatabase;
    use StockTestHelpers;

    public function test_routes_need_sign_in_and_the_right_werkorders(): void
    {
        $this->getJson('/api/workorders')->assertUnauthorized();
        $this->postJson('/api/workorders', ['title' => 'X'])->assertUnauthorized();
        $this->getJson('/api/worklog?from=2026-01-01&to=2026-01-31')->assertUnauthorized();

        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/workorders', ['title' => 'Reparatie'])->assertCreated());

        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/workorders')->assertForbidden();
        $this->getJson('/api/workorders/'.$id)->assertForbidden();
        $this->get('/api/workorders/'.$id.'.xlsx')->assertForbidden();
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-01', 'minutes' => 60])->assertForbidden();
        $this->postJson('/api/workorders/'.$id.'/rezones')->assertForbidden();
        $this->postJson('/api/workorders/'.$id.'/rematerials')->assertForbidden();
        $this->getJson('/api/worklog?from=2026-01-01&to=2026-01-31')->assertForbidden();

        // Without planning: no agenda, no deleted list, no restore.
        $this->actingAs($this->worker());
        $this->getJson('/api/workorders/'.$id)->assertOk();
        $this->postJson('/api/workorders/'.$id.'/schedule', ['planned_date' => '2026-03-02'])->assertForbidden();
        $this->getJson('/api/workorders-deleted')->assertForbidden();
        // Without facturen: no invoice.
        $this->postJson('/api/workorders/'.$id.'/invoice')->assertForbidden();
    }

    public function test_unknown_or_foreign_work_order_gives_404(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $foreign = $this->id($this->postJson('/api/workorders', ['title' => 'Elders'])->assertCreated());
        DB::table('work_orders')->where('id', $foreign)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);

        foreach ([(string) Str::uuid(), $foreign] as $id) {
            $this->getJson('/api/workorders/'.$id)->assertNotFound();
            $this->getJson('/api/workorders/'.$id.'/stock')->assertNotFound();
            $this->get('/api/workorders/'.$id.'.xlsx')->assertNotFound();
            $this->putJson('/api/workorders/'.$id, ['title' => 'X'])->assertNotFound();
            $this->deleteJson('/api/workorders/'.$id)->assertNotFound();
            $this->postJson('/api/workorders/'.$id.'/schedule', ['planned_date' => null])->assertNotFound();
            $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-01', 'minutes' => 60])->assertNotFound();
            $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-01', 'description' => 'X', 'quantity_hundredths' => 100])->assertNotFound();
            $this->postJson('/api/workorders/'.$id.'/invoice')->assertNotFound();
            $this->postJson('/api/workorders/'.$id.'/restore')->assertNotFound();
            $this->postJson('/api/workorders/'.$id.'/rezones')->assertNotFound();
            $this->postJson('/api/workorders/'.$id.'/rematerials')->assertNotFound();
        }
        $this->getJson('/api/workorders')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_wrong_input_gives_422(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/workorders', ['title' => 'X', 'status' => 'kapot'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->postJson('/api/workorders', ['title' => 'X', 'planned_date' => '1-3-2026'])->assertUnprocessable()->assertJsonValidationErrors('planned_date');
        $this->postJson('/api/workorders', ['title' => 'X', 'assignee_id' => (string) Str::uuid()])->assertUnprocessable()->assertJsonPath('code', 'invalid_assignee');
        $this->postJson('/api/workorders', ['title' => 'X', 'quote_id' => (string) Str::uuid()])->assertNotFound()->assertJsonPath('code', 'quote_not_found');
        $id = $this->id($this->postJson('/api/workorders', ['title' => 'X'])->assertCreated());
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-01'])->assertUnprocessable()->assertJsonPath('code', 'invalid_hours');
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => CarbonImmutable::now('Europe/Amsterdam')->addDays(3)->toDateString(), 'minutes' => 60])
            ->assertUnprocessable()->assertJsonPath('code', 'future');
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-01', 'quantity_hundredths' => 0])->assertUnprocessable();
        $this->getJson('/api/worklog?from=2025-01-01&to=2026-12-31')->assertUnprocessable()->assertJsonValidationErrors('to');
    }

    public function test_the_year_of_the_number_is_the_dutch_year(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        // 23:30 UTC on New Year's Eve is already 00:30 on 1 January in the Netherlands (TAK-0192, F-07).
        CarbonImmutable::setTestNow('2026-12-31 23:30:00');
        try {
            $created = $this->postJson('/api/workorders', ['title' => 'Nieuwjaar', 'customer' => ['name' => 'Fam. Jansen', 'address' => 'Dorpsstraat 1, Nunspeet']])->assertCreated();
        } finally {
            CarbonImmutable::setTestNow();
        }
        $this->assertSame('WO-2027-0001', $created->json('number'));
    }

    public function test_save_plan_and_finish_a_work_order(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $created = $this->postJson('/api/workorders', [
            'title' => 'Onderhoud  sproeiers', 'customer' => ['name' => 'Fam. Jansen', 'address' => 'Dorpsstraat 1, Nunspeet'],
            'instructions' => 'Sproeiers afstellen', 'data' => ['steps' => [['title' => 'Afstellen', 'hours' => 2]]],
        ])->assertCreated()->assertJsonPath('status', 'open')->assertJsonPath('title', 'Onderhoud sproeiers');
        $this->assertMatchesRegularExpression('/^WO-\d{4}-0001$/', $this->textOf($created->json('number')));
        $id = $this->id($created);

        $this->postJson('/api/workorders/'.$id.'/schedule', ['planned_date' => '2026-03-02', 'start_time' => '08:00', 'days' => 2, 'assignee_id' => $admin->id])
            ->assertOk()->assertJsonPath('status', 'gepland')->assertJsonPath('assignee_id', $admin->id);
        $this->getJson('/api/workorders?from=2026-03-03&to=2026-03-03')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/workorders?mine=1&status=open_all')->assertOk()->assertJsonPath('data.0.assignee_name', $admin->name);

        $detail = $this->getJson('/api/workorders/'.$id)->assertOk()->assertJsonPath('work_days', ['2026-03-02', '2026-03-03']);
        $revision = $detail->json('revision');
        $steps = [[...$this->arrayOf($detail->json('data.steps.0')), 'done' => true]];
        $this->putJson('/api/workorders/'.$id, ['data' => ['steps' => $steps], 'revision' => $revision])->assertOk()->assertJsonPath('status', 'bezig');
        $this->putJson('/api/workorders/'.$id, ['title' => 'Oud', 'revision' => $revision])->assertConflict()->assertJsonPath('code', 'conflict');

        // Gereed: a draft invoice (module Facturen is on), labour from the steps at the hourly rate.
        app(Settings::class)->set('quoting', ['hourly_rate_cents' => 5500]);
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk()->assertJsonPath('status', 'gereed')->assertJsonPath('locked', true);
        $invoice = Invoice::query()->where('work_order_id', $id)->sole();
        $this->assertSame('werkorder', $invoice->source);
        $this->assertSame('concept', $invoice->status);
        $this->assertSame(11000, (int) $invoice->excl_cents);
        $this->postJson('/api/workorders/'.$id.'/invoice')->assertConflict()->assertJsonPath('code', 'already_invoiced');
        $this->getJson('/api/workorders/'.$id)->assertJsonPath('invoices.0.id', $invoice->id);
    }

    public function test_no_draft_invoice_at_done_when_the_setting_is_off(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $settings = app(InvoiceSettings::class);
        $settings->save([...$settings->get(), 'draft_on_done' => false]);
        app(Settings::class)->set('quoting', ['hourly_rate_cents' => 5500]);
        $created = $this->postJson('/api/workorders', [
            'title' => 'Onderhoud', 'customer' => ['name' => 'Fam. Jansen', 'address' => 'Dorpsstraat 1, Nunspeet'],
            'data' => ['steps' => [['title' => 'Afstellen', 'hours' => 2]]],
        ])->assertCreated();
        $id = $this->id($created);

        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk()->assertJsonPath('status', 'gereed');

        $this->assertSame(0, Invoice::query()->where('work_order_id', $id)->count());
    }

    public function test_hours_own_lines_idempotent_and_closed_after_done(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $id = $this->id($this->postJson('/api/workorders', ['title' => 'Aanleg'])->assertCreated());

        $worker = $this->worker();
        $this->actingAs($worker);
        $booking = ['work_date' => '2026-01-05', 'start_time' => '08:00', 'end_time' => '12:30', 'break_minutes' => 30, 'client_id' => 'k-1'];
        $entry = $this->id($this->postJson('/api/workorders/'.$id.'/hours', $booking)->assertCreated()->assertJsonPath('minutes', 240)->assertJsonPath('editable', true));
        // Same client id: the same line, nothing new.
        $this->postJson('/api/workorders/'.$id.'/hours', $booking)->assertOk()->assertJsonPath('id', $entry);
        // Someone else's key never returns that row.
        $this->actingAs($admin);
        $this->postJson('/api/workorders/'.$id.'/hours', $booking)->assertConflict()->assertJsonPath('code', 'client_conflict')->assertJsonMissingPath('id');
        $this->actingAs($worker);
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-05', 'minutes' => 60, 'user_id' => $admin->id])->assertForbidden()->assertJsonPath('code', 'for_other');

        $this->actingAs($admin);
        $other = $this->id($this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-05', 'minutes' => 90])->assertCreated());
        $this->actingAs($worker);
        $this->putJson('/api/workorders/'.$id.'/hours/'.$other, ['work_date' => '2026-01-05', 'minutes' => 30])->assertForbidden()->assertJsonPath('code', 'not_own');
        $this->putJson('/api/workorders/'.$id.'/hours/'.$entry, ['work_date' => '2026-01-05', 'minutes' => 300])->assertOk()->assertJsonPath('minutes', 300);

        $this->actingAs($admin);
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->actingAs($worker);
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-06', 'minutes' => 60])->assertConflict()->assertJsonPath('code', 'locked');
        $this->deleteJson('/api/workorders/'.$id.'/hours/'.$entry)->assertConflict();
        $this->actingAs($admin);
        $this->deleteJson('/api/workorders/'.$id.'/hours/'.$other)->assertNoContent();
        $this->assertSame(1, DB::table('work_order_hours')->where('work_order_id', $id)->count());
    }

    public function test_material_books_stock_and_reservation_follows_plan(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('KBI.20.12');
        $this->receive($article, '10', 100);

        $id = $this->id($this->postJson('/api/workorders', [
            'title' => 'Leiding', 'data' => ['materials' => [['article_id' => $article->id, 'code' => 'KBI.20.12', 'description' => 'Knie', 'quantity_hundredths' => 400, 'unit' => 'st']]],
        ])->assertCreated());
        $this->assertSame(4.0, (float) DB::table('stock_reservations')->where('work_order_id', $id)->sum('quantity'));

        $line = $this->id($this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'article_id' => $article->id, 'quantity_hundredths' => 300])
            ->assertCreated()->assertJsonPath('code', 'KBI.20.12'));
        $this->assertSame(7.0, $this->onHand($article->id));
        $this->assertSame(1.0, (float) DB::table('stock_reservations')->where('work_order_id', $id)->sum('quantity'));

        $this->putJson('/api/workorders/'.$id.'/materials/'.$line, ['used_on' => '2026-01-05', 'article_id' => $article->id, 'quantity_hundredths' => 500])->assertOk();
        $this->assertSame(5.0, $this->onHand($article->id));
        $this->deleteJson('/api/workorders/'.$id.'/materials/'.$line)->assertNoContent();
        $this->assertSame(10.0, $this->onHand($article->id));

        // Gereed without usage: the planned material is booked off, the reservation is gone.
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->assertSame(6.0, $this->onHand($article->id));
        $this->assertSame(0, DB::table('stock_reservations')->where('work_order_id', $id)->count());
    }

    /**
     * Melding: TAK-0185. Gereed books the plan off once; a later save of the Gereed work order books nothing again,
     * and reopen + Gereed books only the difference. The read-only report lists earlier double bookings.
     */
    public function test_done_work_order_books_planned_material_off_only_once(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('KBI.20.12');
        $this->receive($article, '10', 100);
        $materials = [['article_id' => $article->id, 'code' => 'KBI.20.12', 'description' => 'Knie', 'quantity_hundredths' => 200, 'unit' => 'st']];
        $id = $this->id($this->postJson('/api/workorders', ['title' => 'Leiding', 'data' => ['materials' => $materials]])->assertCreated());

        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->assertSame(8.0, $this->onHand($article->id));

        // A later save of the Gereed work order (report text) leaves the stock alone.
        $this->putJson('/api/workorders/'.$id, ['instructions' => 'Rapport bijgewerkt'])->assertOk();
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->assertSame(8.0, $this->onHand($article->id));
        $this->getJson('/api/workorders/'.$id.'/stock')->assertOk()->assertJsonPath('data.0.used', '2')->assertJsonPath('data.0.booked_off', true);

        // Reopen: nothing is reserved for what Gereed already took; a bigger plan + Gereed books only the difference.
        $this->putJson('/api/workorders/'.$id, ['status' => 'open'])->assertOk();
        $this->assertSame(0, DB::table('stock_reservations')->where('work_order_id', $id)->count());
        $materials[0]['quantity_hundredths'] = 300;
        $this->putJson('/api/workorders/'.$id, ['data' => ['materials' => $materials]])->assertOk();
        $this->assertSame(1.0, (float) DB::table('stock_reservations')->where('work_order_id', $id)->sum('quantity'));
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->assertSame(7.0, $this->onHand($article->id));
        $this->assertSame(0, DB::table('stock_reservations')->where('work_order_id', $id)->count());

        // Two Gereed bookings, but not more than planned: Bewaking reports nothing.
        $this->assertTrue($this->doubleBookedCheck()['ok']);
    }

    /**
     * Melding: TAK-0331 (audit F-01). Material registered after Gereed nets against what Gereed already booked for that
     * article: the stock drops once in total, and removing the line returns only what went beyond Gereed.
     */
    public function test_material_registered_after_gereed_does_not_take_the_article_twice(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('KBI.20.12');
        $this->receive($article, '10', 100);
        $materials = [['article_id' => $article->id, 'code' => 'KBI.20.12', 'description' => 'Knie', 'quantity_hundredths' => 200, 'unit' => 'st']];
        $id = $this->id($this->postJson('/api/workorders', ['title' => 'Leiding', 'data' => ['materials' => $materials]])->assertCreated());
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->assertSame(8.0, $this->onHand($article->id));

        // The same 2 registered afterwards: Gereed already took them.
        $line = $this->id($this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'article_id' => $article->id, 'quantity_hundredths' => 200])->assertCreated());
        $this->assertSame(8.0, $this->onHand($article->id));

        // 3 instead of 2: only the extra 1 leaves the stock.
        $this->putJson('/api/workorders/'.$id.'/materials/'.$line, ['used_on' => '2026-01-05', 'article_id' => $article->id, 'quantity_hundredths' => 300])->assertOk();
        $this->assertSame(7.0, $this->onHand($article->id));

        // A second line adds fully (the first one already covers Gereed).
        $second = $this->id($this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-06', 'article_id' => $article->id, 'quantity_hundredths' => 100])->assertCreated());
        $this->assertSame(6.0, $this->onHand($article->id));

        // Removing both returns only what went beyond Gereed.
        $this->deleteJson('/api/workorders/'.$id.'/materials/'.$second)->assertNoContent();
        $this->deleteJson('/api/workorders/'.$id.'/materials/'.$line)->assertNoContent();
        $this->assertSame(8.0, $this->onHand($article->id));
    }

    /** Melding: TAK-0185. Bewaking names old double Gereed bookings (from before the fix) with the excess. */
    public function test_bewaking_lists_work_orders_that_gereed_booked_off_twice(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('KBI.20.12');
        $this->receive($article, '10', 100);
        $materials = [['article_id' => $article->id, 'code' => 'KBI.20.12', 'description' => 'Knie', 'quantity_hundredths' => 200, 'unit' => 'st']];
        $id = $this->id($this->postJson('/api/workorders', ['title' => 'Leiding', 'data' => ['materials' => $materials]])->assertCreated());
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->assertTrue($this->doubleBookedCheck()['ok']);

        // The old behaviour: a second booking of the whole plan on the same source.
        $number = WorkOrder::query()->whereKey($id)->value('number');
        $this->assertIsString($number);
        app(StockLedger::class)->book($article->id, -20000, StockMovement::ISSUE, 'gereed:'.$number, 'Werkorder gereed', null, false, $id);

        $result = $this->doubleBookedCheck();
        $this->assertFalse($result['ok']);
        $this->assertSame('waarschuwing', $result['severity'] ?? null);
        $this->assertStringContainsString($number.' KBI.20.12 +2', $result['message'] ?? '');
    }

    public function test_saving_steps_keeps_the_design_and_zones_of_the_plan(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/workorders', [
            'title' => 'Tuin', 'data' => ['zones' => [['name' => 'Zone 1', 'kind' => 'gazon', 'parts' => '3 sproeiers', 'flow_lph' => 900, 'pipe_m' => 12, 'pressure_bar' => 3, 'required_bar' => 2.5, 'ok' => true]]],
        ])->assertCreated());
        $this->putJson('/api/workorders/'.$id, ['data' => ['steps' => [['id' => 'a', 'phase' => 'uitvoering', 'title' => 'Graven', 'hours' => 2]]]])->assertOk()
            ->assertJsonPath('data.zones.0.name', 'Zone 1')->assertJsonPath('data.steps.0.title', 'Graven');
    }

    public function test_stock_panel_shows_planned_used_and_free(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('KBI.20.12');
        $this->receive($article, '10', 100);
        $id = $this->id($this->postJson('/api/workorders', [
            'title' => 'Leiding', 'data' => ['materials' => [['article_id' => $article->id, 'code' => 'KBI.20.12', 'description' => 'Knie', 'quantity_hundredths' => 400, 'unit' => 'st']]],
        ])->assertCreated());
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'article_id' => $article->id, 'quantity_hundredths' => 100])->assertCreated();

        $this->getJson('/api/workorders/'.$id.'/stock')->assertOk()
            ->assertJsonPath('data.0.code', 'KBI.20.12')->assertJsonPath('data.0.planned', '4')->assertJsonPath('data.0.used', '1')
            ->assertJsonPath('data.0.reserved', '3')->assertJsonPath('data.0.on_hand', '9')->assertJsonPath('data.0.free', '6')
            ->assertJsonPath('data.0.booked_off', false);
    }

    public function test_stock_panel_lists_lines_without_stock_article(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/workorders', [
            'title' => 'Verdeler', 'data' => ['materials' => [['code' => 'VAL-MANIFOLD', 'description' => 'Ventielverdeler', 'quantity_hundredths' => 200, 'unit' => 'st']]],
        ])->assertCreated());

        $this->getJson('/api/workorders/'.$id.'/stock')->assertOk()
            ->assertJsonPath('data', [])->assertJsonPath('choose_sub_item', [])
            ->assertJsonPath('not_in_stock.0.code', 'VAL-MANIFOLD')->assertJsonPath('not_in_stock.0.quantity', '2')
            ->assertJsonPath('not_in_stock.0.unit', 'st');
        $this->assertSame(0, DB::table('stock_reservations')->where('work_order_id', $id)->count());
    }

    public function test_invoice_from_booked_hours_and_material(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        app(Settings::class)->set('quoting', ['hourly_rate_cents' => 6000]);
        $article = $this->article('KBI.20.12');
        $this->receive($article, '10', 100);
        $id = $this->id($this->postJson('/api/workorders', ['title' => 'Reparatie'])->assertCreated());
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-05', 'minutes' => 70])->assertCreated();
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'article_id' => $article->id, 'quantity_hundredths' => 200])->assertCreated();
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'description' => 'Losse koppeling', 'quantity_hundredths' => 100])->assertCreated();

        $result = $this->postJson('/api/workorders/'.$id.'/invoice')->assertCreated();
        $this->assertCount(1, $this->arrayOf($result->json('warnings')));
        $invoice = Invoice::query()->whereKey($result->json('invoice_id'))->sole();
        // 2 × € 2,50 + 1,25 uur × € 60 (70 minutes rounded up to a quarter) + the loose part at € 0.
        $this->assertSame(500 + 7500, (int) $invoice->excl_cents);
        $this->assertSame($id, $invoice->work_order_id);
    }

    public function test_delete_and_restore(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/workorders', ['title' => 'Weg'])->assertCreated());
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-05', 'minutes' => 60])->assertCreated();

        $this->actingAs($this->worker());
        $this->deleteJson('/api/workorders/'.$id)->assertConflict()->assertJsonPath('code', 'has_registrations');

        $this->actingAs(User::factory()->admin()->create());
        $number = $this->textOf($this->getJson('/api/workorders/'.$id)->assertOk()->json('number'));
        $this->deleteJson('/api/workorders/'.$id)->assertConflict()->assertJsonPath('code', 'confirm_required');
        $this->deleteJson('/api/workorders/'.$id.'?confirm=WO-0000')->assertConflict()->assertJsonPath('code', 'confirm_required');
        $this->getJson('/api/workorders/'.$id)->assertOk();
        $this->deleteJson('/api/workorders/'.$id.'?confirm='.$number)->assertNoContent();
        $this->getJson('/api/workorders/'.$id)->assertNotFound();
        $this->getJson('/api/workorders-deleted')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->postJson('/api/workorders/'.$id.'/restore')->assertOk()->assertJsonPath('id', $id);
        $this->getJson('/api/workorders/'.$id)->assertOk();
    }

    public function test_timesheet_shows_own_lines_or_everyone_with_planning(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $id = $this->id($this->postJson('/api/workorders', ['title' => 'Aanleg', 'customer' => ['name' => 'Fam. Pieters']])->assertCreated());
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-05', 'minutes' => 120])->assertCreated();
        $worker = $this->worker();
        $this->actingAs($worker);
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-06', 'minutes' => 30])->assertCreated();

        $this->getJson('/api/worklog?from=2026-01-01&to=2026-01-31')->assertOk()->assertJsonPath('hours', 0.5)->assertJsonPath('hour_lines', 1);
        $this->getJson('/api/worklog?from=2026-01-01&to=2026-01-31&user_id='.$admin->id)->assertOk()->assertJsonPath('hours', 0.5);
        $this->actingAs($admin);
        $this->getJson('/api/worklog?from=2026-01-01&to=2026-01-31')->assertOk()->assertJsonPath('hours', 2.5)->assertJsonPath('sheets.0.rows.0.4', 'Fam. Pieters');
        $file = $this->get('/api/worklog.xlsx?from=2026-01-01&to=2026-01-31')->assertOk();
        $this->assertStringStartsWith('PK', (string) $file->getContent());
        $disposition = $file->headers->get('Content-Disposition');
        $this->assertIsString($disposition);
        $this->assertStringContainsString('urenstaat-2026-01-01-2026-01-31.xlsx', $disposition);
    }

    /** The list gives tiles, the unlinked filter and an Excel export. */
    public function test_list_gives_tiles_filters_unlinked_and_exports_to_excel(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $first = $this->id($this->postJson('/api/workorders', ['title' => 'Eerste', 'customer' => ['name' => 'Fam. Jansen']])->assertCreated());
        $this->postJson('/api/workorders', ['title' => 'Tweede', 'customer' => ['name' => 'Fam. Jansen']])->assertCreated();
        $this->putJson('/api/workorders/'.$first, ['status' => 'bezig'])->assertOk();

        $this->getJson('/api/workorders?status=open_all')->assertOk()
            ->assertJsonPath('counts.open', 1)->assertJsonPath('counts.bezig', 1)->assertJsonPath('counts.gereed', 0)->assertJsonPath('counts.unlinked', 2);
        $this->getJson('/api/workorders?unlinked=1')->assertOk()->assertJsonPath('total', 2);

        $export = $this->get('/api/workorders.xlsx?status=open_all');
        $export->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $export->headers->get('Content-Type'));
        $this->assertStringStartsWith('PK', (string) $export->getContent());
    }

    /** Wiping for good: only the administrator, registrations and personal data go, the number stays taken. */
    public function test_purge_wipes_the_work_order_but_keeps_its_number(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $created = $this->postJson('/api/workorders', ['title' => 'Wissen', 'customer' => ['name' => 'Fam. Jansen']])->assertCreated();
        $id = $this->id($created);
        $number = $created->json('number');
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-05', 'minutes' => 60])->assertCreated();

        $this->actingAs($this->worker());
        $this->deleteJson('/api/admin/workorders/'.$id)->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->deleteJson('/api/admin/workorders/'.Str::uuid())->assertNotFound();
        $this->deleteJson('/api/admin/workorders/'.$id)->assertNoContent();
        $this->getJson('/api/workorders/'.$id)->assertNotFound();
        $this->getJson('/api/workorders-deleted')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame(0, DB::table('work_order_hours')->where('work_order_id', $id)->count());
        $this->assertSame('', DB::table('work_orders')->where('id', $id)->value('customer_name'));
        $next = $this->postJson('/api/workorders', ['title' => 'Nieuw'])->assertCreated()->json('number');
        $this->assertNotSame($number, $next);
        $this->postJson('/api/workorders/'.$id.'/restore')->assertNotFound();
    }

    /** Zones and nozzle settings again from the plan, material again from the quote; without them 409. */
    public function test_zones_and_material_can_be_taken_over_again(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/workorders', ['title' => 'Opnieuw'])->assertCreated());
        $this->postJson('/api/workorders/'.$id.'/rezones')->assertConflict()->assertJsonPath('code', 'no_plan');
        $this->postJson('/api/workorders/'.$id.'/rematerials')->assertConflict()->assertJsonPath('code', 'no_quote');

        $planId = $this->planRow();
        $quoteId = $this->quoteRow();
        DB::table('work_orders')->where('id', $id)->update(['plan_id' => $planId, 'quote_id' => $quoteId]);
        $this->mock(PlanSource::class, function (MockInterface $mock): void {
            $mock->shouldReceive('zones')->andReturn([
                'title' => 'Tuin', 'warnings' => ['Druk is krap.'], 'design' => null,
                'zones' => [['name' => 'Zone 1', 'kind' => 'Gazon', 'parts' => '3× Rotor', 'flow_lph' => 900, 'pipe_m' => 12.5, 'pressure_bar' => 3.1, 'required_bar' => 2.8, 'ok' => true]],
                'heads' => [['nr' => 1, 'zone' => 'Zone 1', 'kind' => 'Rotor', 'nozzle' => 'MP2000', 'sector' => '90°', 'arc' => 90, 'r' => 6.5, 'left' => 0, 'left_text' => 'rechts', 'x' => 1.0, 'y' => 2.0]],
            ]);
        });
        $this->mock(QuoteSource::class, function (MockInterface $mock) use ($quoteId): void {
            $mock->shouldReceive('forWorkOrder')->andReturn([
                'id' => $quoteId, 'number' => 'OF-1', 'status' => 'akkoord', 'title' => 'T', 'owner_id' => null, 'customer_id' => null, 'customer' => [],
                'plan_id' => null, 'plan_title' => null, 'internal_note' => null,
                'lines' => [['section' => 'materiaal', 'article_id' => null, 'code' => 'PE-25', 'description' => 'Buis', 'quantity_hundredths' => 5000, 'unit' => 'm']],
            ]);
        });

        $zones = $this->postJson('/api/workorders/'.$id.'/rezones')->assertOk();
        $zones->assertJsonPath('data.zones.0.name', 'Zone 1')->assertJsonPath('data.heads.0.nozzle', 'MP2000')->assertJsonPath('warnings.0', 'Druk is krap.')->assertJsonPath('plan_title', 'Tuin');
        $materials = $this->postJson('/api/workorders/'.$id.'/rematerials')->assertOk();
        $materials->assertJsonPath('data.materials.0.code', 'PE-25')->assertJsonPath('data.zones.0.name', 'Zone 1');
        $this->assertSame(2, $materials->json('revision'));
    }

    /** One work order exports to Excel. */
    public function test_one_work_order_exports_to_excel(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/workorders', ['title' => 'Eerste', 'customer' => ['name' => 'Fam. Jansen']])->assertCreated());

        $export = $this->get('/api/workorders/'.$id.'.xlsx');
        $export->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $export->headers->get('Content-Type'));
        $this->assertStringContainsString('.xlsx', (string) $export->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('PK', (string) $export->getContent());
    }

    /** The head settings of the installer come as their own sheet, as in the old export (TAK-0112). */
    public function test_work_order_export_has_the_sheet_afstelling_koppen(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $head = ['nr' => 1, 'zone' => 'Zone 1', 'kind' => 'Rotor', 'nozzle' => 'MP2000', 'sector' => '90°', 'arc' => 90, 'r' => 6.5, 'left' => 0, 'left_text' => 'rechts', 'x' => 1.0, 'y' => 2.0];
        $id = $this->id($this->postJson('/api/workorders', ['title' => 'Eerste', 'customer' => ['name' => 'Fam. Jansen'], 'data' => ['heads' => [$head]]])->assertCreated());

        $file = tempnam(sys_get_temp_dir(), 'wo');
        $this->assertIsString($file);
        file_put_contents($file, (string) $this->get('/api/workorders/'.$id.'.xlsx')->assertOk()->getContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($file) === true);
        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $zip->close();
        unlink($file);
        $this->assertStringContainsString('Afstelling koppen', $workbook);
    }

    public function test_link_by_name_links_only_an_exact_single_match(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $customer = new Customer;
        $customer->forceFill(['name' => 'Fam. Jansen', 'customer_group' => Customer::PRIVATE])->save();
        $customerId = $customer->id;
        $match = $this->id($this->postJson('/api/workorders', ['title' => 'A', 'customer' => ['name' => 'fam. jansen']])->assertCreated());
        $other = $this->id($this->postJson('/api/workorders', ['title' => 'B', 'customer' => ['name' => 'Onbekend']])->assertCreated());

        $this->postJson('/api/workorders/link-customers')->assertOk()
            ->assertJsonPath('linked', 1)->assertJsonPath('unmatched', 1)->assertJsonPath('unlinked', 1);
        $this->assertSame($customerId, DB::table('work_orders')->where('id', $match)->value('customer_id'));
        $this->assertNull(DB::table('work_orders')->where('id', $other)->value('customer_id'));

        $this->actingAs($this->worker());
        $this->postJson('/api/workorders/link-customers')->assertForbidden();
    }

    public function test_planning_excel_needs_planning_and_lists_the_work_days_in_the_period(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/workorders', ['title' => 'Aanleg'])->assertCreated());
        $this->postJson('/api/workorders/'.$id.'/schedule', ['planned_date' => '2026-03-02', 'start_time' => '08:00', 'end_time' => '12:00', 'days' => 2])->assertOk();

        $export = $this->get('/api/planning.xlsx?from=2026-03-02&to=2026-03-06');
        $export->assertOk();
        $this->assertStringStartsWith('PK', (string) $export->getContent());
        $this->getJson('/api/workorders?from=2026-03-02&to=2026-03-06')->assertOk()->assertJsonPath('data.0.appointment_reason', '');

        $this->actingAs($this->worker());
        $this->get('/api/planning.xlsx?from=2026-03-02&to=2026-03-06')->assertForbidden();
    }

    /** Archiving hides finished work orders from the list; open ones are skipped; only `beheer` may archive. */
    public function test_archive_hides_finished_work_orders_and_skips_open_ones(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $done = $this->id($this->postJson('/api/workorders', ['title' => 'Klaar', 'customer' => ['name' => 'Fam. Jansen']])->assertCreated());
        $open = $this->id($this->postJson('/api/workorders', ['title' => 'Open', 'customer' => ['name' => 'Fam. Jansen']])->assertCreated());
        WorkOrder::query()->whereKey($done)->update(['status' => WorkOrder::DONE]);

        $this->postJson('/api/workorders/archive', ['ids' => [$done, $open]])->assertOk()->assertJson(['changed' => 1, 'skipped' => 1]);
        $this->assertSame([$open], array_column($this->arrayOf($this->getJson('/api/workorders')->json('data')), 'id'));
        $this->assertSame([$done], array_column($this->arrayOf($this->getJson('/api/workorders?archief=alleen')->json('data')), 'id'));
        $this->assertCount(2, $this->arrayOf($this->getJson('/api/workorders?archief=toon')->json('data')));

        $this->postJson('/api/workorders/archive', ['ids' => [$done], 'restore' => true])->assertOk()->assertJson(['changed' => 1]);
        $this->assertCount(2, $this->arrayOf($this->getJson('/api/workorders')->json('data')));

        DB::table('work_orders')->where('id', $done)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->postJson('/api/workorders/archive', ['ids' => [$done]])->assertOk()->assertJson(['changed' => 0]);
        $this->assertNull(DB::table('work_orders')->where('id', $done)->value('archived_at'));

        $this->actingAs($this->worker());
        $this->postJson('/api/workorders/archive', ['ids' => [$open]])->assertForbidden();
    }

    public function test_reopening_an_archived_work_order_takes_it_out_of_the_archive(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/workorders', ['title' => 'Klaar', 'customer' => ['name' => 'Fam. Jansen']])->assertCreated());
        WorkOrder::query()->whereKey($id)->update(['status' => WorkOrder::DONE]);
        $this->postJson('/api/workorders/archive', ['ids' => [$id]])->assertOk()->assertJson(['changed' => 1]);

        $this->putJson('/api/workorders/'.$id, ['status' => 'open'])->assertOk();
        $this->assertSame([$id], array_column($this->arrayOf($this->getJson('/api/workorders')->json('data')), 'id'));
    }

    /**
     * A staff member with work orders but without the right `planning`: own lines only.
     */
    private function worker(): User
    {
        $role = new Role;
        $role->forceFill(['key' => 'uitvoerder-'.Str::lower(Str::random(6)), 'name' => 'Uitvoerder', 'kind' => 'medewerker', 'locked' => false, 'description' => '', 'rights' => ['werkorders.volledig', 'werkorders.uitvoerder']])->save();

        return User::factory()->create(['role_id' => $role->id]);
    }

    /**
     * The Bewaking check "Dubbel afgeboekt materiaal van werkorders".
     *
     * @return array{ok: bool, skip?: bool, severity?: string, message?: string}
     */
    private function doubleBookedCheck(): array
    {
        foreach (app(MonitoringChecks::class)->all() as $check) {
            if ($check['key'] === 'werkorder-dubbel-afgeboekt') {
                return $check['run'](app(MonitoringSettings::class)->config());
            }
        }
        $this->fail('The check werkorder-dubbel-afgeboekt is missing.');
    }

    private function onHand(string $articleId): float
    {
        return (float) StockLevel::query()->where('article_id', $articleId)->sole()->on_hand;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function arrayOf(mixed $value): array
    {
        $this->assertIsArray($value);

        return $value;
    }

    private function textOf(mixed $value): string
    {
        $this->assertIsString($value);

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
}
