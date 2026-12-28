<?php

namespace Tests\Feature\Domains\WorkOrders;

use App\Domains\Archive\ArchiveKind;
use App\Domains\Articles\Article;
use App\Domains\Invoices\GuestRetention;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\PersonData\PersonDataService;
use App\Domains\Klanten\PersonData\PersonSheet;
use App\Domains\Settings\Settings;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockLevel;
use App\Domains\Stock\StockMovement;
use App\Domains\Webshop\GuestOrderData;
use App\Domains\Webshop\WebshopPersonData;
use App\Domains\WorkOrders\Listeners\WorkOrderOnAcceptance;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderBook;
use App\Domains\WorkOrders\WorkOrderCosting;
use App\Domains\WorkOrders\WorkOrderInvoicer;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\TestCase;

/**
 * Material of a job is reserved, booked off and invoiced once, whichever documents it passes (ADR 0170; Melding: TAK-0353,
 * TAK-0356): sales order, quote, work order and nacalculatie.
 */
final class WorkOrderMaterialFlowTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    private Article $article;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false, 'verkooporder-automatisch' => false]])->assertOk();
        app(Settings::class)->set('quoting', ['hourly_rate_cents' => 6000, 'hourly_cost_cents' => 3000]);
        $this->article = $this->shopArticle('KOP-25', 400);
        $this->postJson("/api/stock/articles/{$this->article->id}/movements", ['kind' => 'ontvangst', 'quantity' => '10', 'unit_cost_cents' => 100])->assertCreated();
    }

    public function test_an_order_hands_its_material_over_once_and_a_second_attempt_gives_the_same_work_order(): void
    {
        $order = $this->order(4);
        $this->assertReserved(4.0);

        $made = $this->postJson('/api/workorders', ['order_id' => $order])->assertCreated()
            ->assertJsonPath('web_order_id', $order)->assertJsonPath('order_material', true)
            ->assertJsonPath('customer.name', 'Jan Tuin')->assertJsonPath('customer.phone', '0612345678')
            ->assertJsonPath('data.materials.0.article_id', $this->article->id)->assertJsonPath('data.materials.0.quantity_hundredths', 400)->assertJsonPath('data.materials.0.from_order', true);
        $id = $this->idOf($made);
        $this->assertStringContainsString('Dorpsstraat 1', $this->textOf($made->json('customer.address')));

        // Reserved once: by the work order, no longer by the order.
        $this->assertReserved(4.0);
        $this->assertSame(0, DB::table('stock_reservations')->where('web_order_id', $order)->count());
        $this->assertSame('werkorder', DB::table('web_orders')->where('id', $order)->value('status'));

        $this->postJson('/api/workorders', ['order_id' => $order])->assertOk()->assertJsonPath('id', $id);
        $this->assertSame(1, DB::table('work_orders')->count());
        $this->getJson('/api/webshop/orders/'.$order)->assertOk()->assertJsonPath('work_order.id', $id);

        // The order cannot be picked, cancelled or edited any more.
        $this->postJson('/api/orderpick/orders/'.$order.'/picking/start')->assertStatus(409);
        $this->assertContains($this->postJson('/api/webshop/orders/'.$order.'/cancel')->status(), [409, 422]);
        $this->assertReserved(4.0);

        // The chain links both ways.
        foreach (['kind=order&id='.$order, 'kind=work_order&id='.$id] as $query) {
            $this->assertEqualsCanonicalizing(['order', 'work_order'], array_column($this->listOf($this->getJson('/api/document-chain?'.$query)->assertOk()->json('items')), 'kind'));
        }
    }

    public function test_order_to_nacalculatie_books_off_once_and_invoices_once(): void
    {
        $order = $this->order(4);
        $excl = DB::table('web_orders')->where('id', $order)->value('excl_cents');
        $this->assertIsNumeric($excl);
        $id = $this->idOf($this->postJson('/api/workorders', ['order_id' => $order])->assertCreated());
        // Registering what was planned, and Gereed, move no stock and add nothing to the invoice.
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'article_id' => $this->article->id, 'quantity_hundredths' => 400])->assertCreated();
        $this->assertReserved(4.0);
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->assertSame(10.0, $this->onHand());
        $this->assertReserved(4.0);

        $invoice = DB::table('invoices')->where('work_order_id', $id)->sole();
        $this->assertEqualsWithDelta((int) $excl, $invoice->excl_cents, 1);
        $this->assertSame(1, DB::table('invoices')->count());
        $this->assertIsString($invoice->id);
        $this->postJson('/api/invoices/'.$invoice->id.'/finalize')->assertOk();
        $this->assertSame(10.0, $this->onHand());
        // A second invoice, by the work order or by marking the order paid, is not made.
        $this->postJson('/api/workorders/'.$id.'/invoice')->assertConflict()->assertJsonPath('code', 'already_invoiced');

        $this->finalize($id, 0)->assertOk()->assertJsonPath('status', 'definitief');
        $this->assertSame(6.0, $this->onHand());
        $this->assertReserved(0.0);
        $this->finalize($id, 1)->assertOk();
        $this->assertSame(6.0, $this->onHand());
        $this->assertSame(1, DB::table('stock_movements')->where('work_order_id', $id)->count());
        $this->assertSame(1, DB::table('invoices')->count());
    }

    public function test_cancelling_or_deleting_the_work_order_gives_the_order_its_material_back_once(): void
    {
        $order = $this->order(4);
        $id = $this->idOf($this->postJson('/api/workorders', ['order_id' => $order])->assertCreated());
        $this->putJson('/api/workorders/'.$id, ['status' => 'geannuleerd'])->assertOk()->assertJsonPath('order_material', false);
        $this->assertSame('nieuw', DB::table('web_orders')->where('id', $order)->value('status'));
        $this->assertReserved(4.0);
        $this->assertSame(0, DB::table('stock_reservations')->where('work_order_id', $id)->count());

        // Open again: the material moves back to the work order.
        $this->putJson('/api/workorders/'.$id, ['status' => 'open'])->assertOk()->assertJsonPath('order_material', true)->assertJsonCount(1, 'data.materials');
        $this->assertReserved(4.0);
        $this->deleteJson('/api/workorders/'.$id)->assertNoContent();
        $this->assertSame('nieuw', DB::table('web_orders')->where('id', $order)->value('status'));
        $this->assertReserved(4.0);
        $this->postJson('/api/workorders/'.$id.'/restore')->assertOk();
        $this->assertReserved(4.0);
        $this->assertSame('werkorder', DB::table('web_orders')->where('id', $order)->value('status'));

        // With an invoice the order cannot come back: its material would be invoiced twice.
        $this->postJson('/api/workorders/'.$id.'/invoice')->assertCreated();
        $this->putJson('/api/workorders/'.$id, ['status' => 'geannuleerd'])->assertConflict()->assertJsonPath('code', 'order_invoiced');
        $this->deleteJson('/api/workorders/'.$id)->assertConflict();
    }

    public function test_an_order_that_is_being_picked_keeps_its_material(): void
    {
        $order = $this->order(4);
        DB::table('web_orders')->where('id', $order)->update(['picking_started_at' => now()]);
        $id = $this->idOf($this->postJson('/api/workorders', ['order_id' => $order])->assertCreated()
            ->assertJsonPath('order_material', false)->assertJsonCount(0, 'data.materials')->assertJsonPath('web_order_id', $order));
        $this->assertReserved(4.0);
        $this->assertSame('nieuw', DB::table('web_orders')->where('id', $order)->value('status'));
        // The invoice of the work order holds nothing of the order.
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-05', 'minutes' => 60])->assertCreated();
        $this->postJson('/api/workorders/'.$id.'/invoice')->assertCreated();
        $this->assertSame(6000, $this->invoiced($id));
    }

    public function test_material_the_linked_order_delivers_is_not_reserved_booked_or_invoiced_again(): void
    {
        $order = $this->order(4);
        DB::table('web_orders')->where('id', $order)->update(['picking_started_at' => now()]);
        $id = $this->idOf($this->postJson('/api/workorders', ['order_id' => $order])->assertCreated());
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'article_id' => $this->article->id, 'quantity_hundredths' => 400])->assertCreated();
        $this->assertReserved(4.0);
        // Two more than the order delivers: only those are of the work order.
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'article_id' => $this->article->id, 'quantity_hundredths' => 200])->assertCreated();
        $this->assertReserved(6.0);
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->assertSame(800, $this->invoiced($id));
        $this->finalize($id, 0)->assertOk()->assertJsonPath('lines.0.actual_hundredths', 200)->assertJsonPath('cost.materials_cents', 200);
        $this->assertSame(8.0, $this->onHand());
        $this->assertReserved(4.0);
    }

    public function test_planned_material_is_not_billed_when_the_linked_order_delivers_what_was_registered(): void
    {
        foreach ([1000 => 0, 1100 => 400] as $registered => $billed) {
            $order = $this->order(10);
            DB::table('web_orders')->where('id', $order)->update(['picking_started_at' => now()]);
            $id = $this->idOf($this->postJson('/api/workorders', ['order_id' => $order, 'data' => ['materials' => [$this->planned(1000)]]])->assertCreated());
            $this->putJson('/api/workorders/'.$id, ['data' => ['materials' => [$this->planned(1000)], 'other_costs' => [['description' => 'Parkeren', 'quantity_hundredths' => 100, 'unit_price_cents' => 500, 'vat_rate' => 21]]]])->assertOk();
            $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'article_id' => $this->article->id, 'quantity_hundredths' => $registered])->assertCreated();
            $this->postJson('/api/workorders/'.$id.'/invoice')->assertCreated();
            $this->assertSame($billed + 500, $this->invoiced($id), (string) $registered);
        }
    }

    public function test_an_order_with_only_a_cancelled_work_order_gets_a_new_one(): void
    {
        $order = $this->order(4);
        $first = $this->idOf($this->postJson('/api/workorders', ['order_id' => $order])->assertCreated());
        $this->getJson('/api/webshop/orders/'.$order)->assertOk()->assertJsonPath('work_order.id', $first)->assertJsonPath('work_order.cancelled', false);
        $this->putJson('/api/workorders/'.$first, ['status' => 'geannuleerd'])->assertOk();
        $this->getJson('/api/webshop/orders/'.$order)->assertOk()->assertJsonPath('work_order.id', $first)->assertJsonPath('work_order.cancelled', true);
        $this->getJson('/api/workorder-sources/orders')->assertOk()->assertJsonPath('data.0.id', $order);

        $second = $this->idOf($this->postJson('/api/workorders', ['order_id' => $order])->assertCreated()->assertJsonPath('order_material', true)->assertJsonCount(1, 'data.materials'));
        $this->assertNotSame($first, $second);
        $this->assertReserved(4.0);
        $this->getJson('/api/webshop/orders/'.$order)->assertOk()->assertJsonPath('work_order.id', $second)->assertJsonPath('work_order.cancelled', false);
        $this->postJson('/api/workorders', ['order_id' => $order])->assertOk()->assertJsonPath('id', $second);

        // The cancelled one cannot come back next to it; deleting and restoring it as cancelled can.
        $this->putJson('/api/workorders/'.$first, ['status' => 'open'])->assertConflict()->assertJsonPath('code', 'has_work_order');
        $this->deleteJson('/api/workorders/'.$first)->assertNoContent();
        $this->postJson('/api/workorders/'.$first.'/restore')->assertOk()->assertJsonPath('status', 'geannuleerd');
        $this->putJson('/api/workorders/'.$second, ['status' => 'geannuleerd'])->assertOk();
        $this->putJson('/api/workorders/'.$first, ['status' => 'open'])->assertOk()->assertJsonPath('order_material', true);
        $this->assertReserved(4.0);
    }

    public function test_a_quote_with_only_a_cancelled_work_order_gets_a_new_one_by_hand(): void
    {
        $quote = $this->acceptedQuote();
        $first = $this->idOf($this->postJson('/api/workorders', ['quote_id' => $quote])->assertCreated());
        $this->putJson('/api/workorders/'.$first, ['status' => 'geannuleerd'])->assertOk();
        $this->getJson('/api/workorder-sources/quotes')->assertOk()->assertJsonPath('data.0.id', $quote);
        // Accepting again does not bring back by itself what was cancelled.
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => true]])->assertOk();
        app(WorkOrderOnAcceptance::class)->create($quote, null, false);
        $this->assertSame(1, DB::table('work_orders')->count());
        $this->postJson('/api/workorders', ['quote_id' => $quote])->assertCreated();
        $this->putJson('/api/workorders/'.$first, ['status' => 'open'])->assertConflict()->assertJsonPath('code', 'has_work_order');
    }

    public function test_an_order_via_a_work_order_gets_no_shipment_and_an_order_with_a_shipment_keeps_its_material(): void
    {
        $order = $this->order(2);
        $id = $this->idOf($this->postJson('/api/workorders', ['order_id' => $order])->assertCreated());
        $shipment = ['web_order_id' => $order, 'transport_mode' => 'eigen'];
        $this->postJson('/api/webshop/sales-shipments', $shipment)->assertUnprocessable()->assertJsonValidationErrors('web_order_id');
        $this->assertSame(0, DB::table('sales_shipments')->count());

        $this->putJson('/api/workorders/'.$id, ['status' => 'geannuleerd'])->assertOk();
        $this->postJson('/api/webshop/sales-shipments', $shipment)->assertCreated();
        $this->postJson('/api/workorders', ['order_id' => $order])->assertCreated()->assertJsonPath('order_material', false);
        $this->assertSame('nieuw', DB::table('web_orders')->where('id', $order)->value('status'));
    }

    public function test_the_order_gets_its_reservation_back_when_there_is_no_stock_to_spare(): void
    {
        foreach (['cancel', 'delete', 'purge'] as $how) {
            $order = $this->order(10);
            $id = $this->idOf($this->postJson('/api/workorders', ['order_id' => $order])->assertCreated());
            match ($how) {
                'cancel' => $this->putJson('/api/workorders/'.$id, ['status' => 'geannuleerd'])->assertOk()->assertJsonCount(0, 'data.materials'),
                'delete' => $this->deleteJson('/api/workorders/'.$id)->assertSuccessful(),
                'purge' => app(WorkOrderBook::class)->purge($id, null),
            };
            $this->assertSame(10.0, (float) DB::table('stock_reservations')->where('web_order_id', $order)->sum('quantity'), $how);
            $this->assertReserved(10.0);
            DB::table('stock_reservations')->delete();
        }
    }

    public function test_a_cancelled_work_order_is_not_invoiced(): void
    {
        $order = $this->order(4);
        $id = $this->idOf($this->postJson('/api/workorders', ['order_id' => $order])->assertCreated());
        $before = WorkOrder::query()->findOrFail($id);
        $this->putJson('/api/workorders/'.$id, ['status' => 'geannuleerd'])->assertOk();
        $this->postJson('/api/workorders/'.$id.'/invoice')->assertConflict()->assertJsonPath('code', 'cancelled');
        // A request that read the work order before it was cancelled uses the row as it is now.
        $this->assertNull(app(WorkOrderInvoicer::class)->draftOnDone($before, null));
        $this->assertSame(0, DB::table('invoices')->count());
    }

    public function test_purging_after_the_final_nacalculatie_does_not_give_the_order_its_material_back(): void
    {
        $this->putJson('/api/admin/modules', ['flags' => ['facturen' => false]])->assertOk();
        $order = $this->order(4);
        $id = $this->idOf($this->postJson('/api/workorders', ['order_id' => $order])->assertCreated());
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->finalize($id, 0)->assertOk();
        app(WorkOrderBook::class)->purge($id, null);
        $this->assertSame('werkorder', DB::table('web_orders')->where('id', $order)->value('status'));
        $this->assertReserved(0.0);
        $this->assertSame(6.0, $this->onHand());
    }

    public function test_a_work_order_next_to_an_order_of_the_same_quote_is_only_the_labour(): void
    {
        $quote = $this->acceptedQuote();
        $order = $this->orderFromOldQuote($quote);
        $this->assertIsString($order);
        $this->assertReserved(2.0);
        $id = $this->idOf($this->postJson('/api/workorders', ['order_id' => $order])->assertCreated()
            ->assertJsonPath('quote_id', $quote)->assertJsonPath('web_order_id', $order)->assertJsonCount(0, 'data.materials'));
        $this->assertReserved(2.0);
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->finalize($id, 0)->assertOk();
        $this->assertSame(10.0, $this->onHand());
        $this->assertSame(['Aanleg'], DB::table('invoice_lines')->pluck('description')->all());
        $this->postJson('/api/workorders', ['quote_id' => $quote])->assertConflict()->assertJsonPath('code', 'has_work_order');
    }

    public function test_only_the_final_nacalculatie_books_off_and_a_correction_only_the_difference(): void
    {
        $id = $this->idOf($this->postJson('/api/workorders', ['title' => 'Leiding', 'data' => ['materials' => [$this->planned(400)]]])->assertCreated());
        $this->assertReserved(4.0);
        $line = $this->idOf($this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'article_id' => $this->article->id, 'quantity_hundredths' => 600])->assertCreated());
        $this->assertSame(10.0, $this->onHand());
        $this->assertReserved(6.0);
        $this->finalize($id, 0)->assertConflict()->assertJsonPath('code', 'costing_not_done');
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->assertSame(10.0, $this->onHand());
        $this->assertReserved(6.0);

        // A concept moves nothing.
        $lines = [['key' => 'a:'.$this->article->id, 'kind' => 'materiaal', 'actual_hundredths' => 500]];
        $this->putJson('/api/workorders/'.$id.'/costing', ['revision' => 0, 'lines' => $lines])->assertOk()->assertJsonPath('status', 'concept')->assertJsonPath('lines.0.actual_hundredths', 500);
        $this->assertSame(10.0, $this->onHand());
        $this->finalize($id, 0)->assertConflict()->assertJsonPath('code', 'costing_changed');
        $this->finalize($id, 1)->assertOk();
        $this->assertSame(5.0, $this->onHand());
        $this->assertReserved(0.0);

        // After final nobody registers; the correction books the difference, both ways.
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'article_id' => $this->article->id, 'quantity_hundredths' => 100])->assertConflict()->assertJsonPath('code', 'costing_final');
        $this->deleteJson('/api/workorders/'.$id.'/materials/'.$line)->assertConflict();
        $this->putJson('/api/workorders/'.$id, ['status' => 'bezig'])->assertConflict()->assertJsonPath('code', 'costing_final');
        $lines[0]['actual_hundredths'] = 700;
        $this->finalize($id, 2, $lines)->assertOk();
        $this->assertSame(3.0, $this->onHand());
        $lines[0]['actual_hundredths'] = 200;
        $this->finalize($id, 3, $lines)->assertOk();
        $this->assertSame(8.0, $this->onHand());
        $this->finalize($id, 4, $lines)->assertOk();
        $this->assertSame(8.0, $this->onHand());

        // Deleting may not leave the booking behind.
        $number = $this->textOf(WorkOrder::query()->whereKey($id)->value('number'));
        $this->deleteJson('/api/workorders/'.$id.'?confirm='.$number)->assertConflict()->assertJsonPath('code', 'costing_booked');
        $this->finalize($id, 5, [])->assertOk();
        $this->assertSame(10.0, $this->onHand());
        $this->deleteJson('/api/workorders/'.$id.'?confirm='.$number)->assertNoContent();
        $this->assertSame(10.0, $this->onHand());
    }

    public function test_what_a_work_order_booked_before_this_rule_is_not_booked_again(): void
    {
        $id = $this->idOf($this->postJson('/api/workorders', ['title' => 'Leiding', 'data' => ['materials' => [$this->planned(400)]]])->assertCreated());
        $number = $this->textOf(WorkOrder::query()->whereKey($id)->value('number'));
        // The old behaviour: 1 by registering, 3 at Gereed.
        app(StockLedger::class)->book($this->article->id, -10000, StockMovement::ISSUE, 'verbruik:'.Str::uuid(), 'Verbruik', null, false, $id);
        app(StockLedger::class)->book($this->article->id, -30000, StockMovement::ISSUE, 'gereed:'.$number, 'Werkorder gereed', null, false, $id);
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->assertSame(6.0, $this->onHand());
        $this->assertReserved(0.0);
        $this->finalize($id, 0)->assertOk();
        $this->assertSame(6.0, $this->onHand());
    }

    public function test_what_was_booked_twice_comes_back_only_after_a_choice_and_not_when_it_was_corrected_by_hand(): void
    {
        foreach (['none' => 6.0, 'by hand' => 6.0, 'by hand, back anyway' => 10.0] as $case => $left) {
            DB::table('stock_levels')->where('article_id', $this->article->id)->update(['on_hand' => 10]);
            $id = $this->idOf($this->postJson('/api/workorders', ['title' => 'Leiding', 'data' => ['materials' => [$this->planned(400)]]])->assertCreated());
            $number = $this->textOf(WorkOrder::query()->whereKey($id)->value('number'));
            // Gereed booked the plan off twice.
            foreach ([1, 2] as $ignored) {
                app(StockLedger::class)->book($this->article->id, -40000, StockMovement::ISSUE, 'gereed:'.$number, 'Werkorder gereed', null, false, $id);
            }
            $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
            if ($case !== 'none') {
                $this->travel(1)->minutes();
                app(StockLedger::class)->book($this->article->id, 40000, StockMovement::CORRECTION, 'handmatig', 'Dubbel afgeboekt', null);
            }
            $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->assertJsonCount(1, 'returns')
                ->assertJsonPath('returns.0.code', 'KOP-25')->assertJsonPath('returns.0.quantity_hundredths', 400)->assertJsonPath('returns.0.corrected', $case !== 'none');
            $before = $this->onHand();
            $refused = $this->finalize($id, 0)->assertConflict()->assertJsonPath('code', 'costing_returns');
            $this->assertStringContainsString('KOP-25 4 st', $this->textOf($refused->json('message')));
            $this->assertSame($before, $this->onHand());

            $this->postJson('/api/workorders/'.$id.'/costing/finalize', ['revision' => 0, 'returns' => [['article_id' => $this->article->id, 'book' => $case !== 'by hand']]])
                ->assertOk()->assertJsonCount(0, 'returns');
            $this->assertSame($left, $this->onHand(), $case);
            // The work order took exactly what it used, so a later correction books only its own difference.
            $line = $this->listOf($this->getJson('/api/workorders/'.$id.'/costing')->json('lines.0'));
            $this->finalize($id, 1, [['key' => $line['key'], 'kind' => 'materiaal', 'article_id' => $this->article->id, 'actual_hundredths' => 300]])->assertOk();
            $this->assertSame($left + 1, $this->onHand(), $case);
            $this->travelBack();
        }
    }

    public function test_a_text_line_leaves_stock_after_choosing_an_article_in_the_nacalculatie(): void
    {
        $id = $this->idOf($this->postJson('/api/workorders', ['title' => 'Leiding'])->assertCreated());
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'description' => 'Koppeling 25', 'quantity_hundredths' => 200])->assertCreated();
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $costing = $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->assertJsonPath('lines.0.article_id', null)->assertJsonPath('cost.complete', false);
        $line = ['key' => $costing->json('lines.0.key'), 'kind' => 'materiaal', 'actual_hundredths' => 200, 'article_id' => $this->article->id];
        $manual = ['key' => 'm:1', 'kind' => 'materiaal', 'actual_hundredths' => 100, 'article_id' => $this->article->id];

        $this->finalize($id, 0, [[...$line, 'article_id' => (string) Str::uuid()]])->assertUnprocessable()->assertJsonPath('code', 'costing_article');
        $this->assertSame(10.0, $this->onHand());
        $this->finalize($id, 0, [$line, $manual])->assertOk()->assertJsonPath('lines.0.code', 'KOP-25')->assertJsonPath('lines.1.description', $this->article->name)->assertJsonPath('cost.materials_cents', 300);
        $this->assertSame(7.0, $this->onHand());
    }

    public function test_an_empty_work_order_invoices_hours_material_and_other_costs(): void
    {
        $id = $this->idOf($this->postJson('/api/workorders', ['title' => 'Reparatie', 'data' => [
            'materials' => [$this->planned(200), ['description' => 'Bus lijm', 'quantity_hundredths' => 100, 'unit' => 'st', 'unit_price_cents' => 750, 'vat_rate' => 21]],
            'other_costs' => [['description' => 'Parkeren', 'quantity_hundredths' => 200, 'unit_price_cents' => 450, 'vat_rate' => 21]],
        ]])->assertCreated()->assertJsonPath('data.other_costs.0.description', 'Parkeren'));
        // 3 registered replaces the 2 planned; the text line was not registered and stays as planned.
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'article_id' => $this->article->id, 'quantity_hundredths' => 300])->assertCreated();
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-05', 'minutes' => 100])->assertCreated();
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();

        // 3 x 4,00 + 7,50 + 1,75 h x 60,00 + 2 x 4,50.
        $this->assertSame(1200 + 750 + 10500 + 900, $this->invoiced($id));
        $this->assertSame(1, DB::table('invoices')->count());
        $this->finalize($id, 0)->assertOk();
        $this->assertSame(7.0, $this->onHand());
    }

    public function test_whoever_does_not_see_project_amounts_cannot_see_or_change_prices(): void
    {
        $id = $this->idOf($this->postJson('/api/workorders', ['title' => 'Reparatie', 'data' => [
            'materials' => [['id' => 'l1', 'description' => 'Lijm', 'quantity_hundredths' => 100, 'unit' => 'st', 'unit_price_cents' => 750, 'vat_rate' => 9]],
            'other_costs' => [['description' => 'Parkeren', 'quantity_hundredths' => 100, 'unit_price_cents' => 450, 'vat_rate' => 21]],
        ]])->assertCreated());
        $this->actingAs(User::factory()->withRights('werkorders.volledig')->create());
        $body = $this->getJson('/api/workorders/'.$id)->assertOk()->getContent();
        $this->assertStringNotContainsString('_cents', (string) $body);
        $this->putJson('/api/workorders/'.$id, ['data' => [
            'materials' => [['id' => 'l1', 'description' => 'Lijm', 'quantity_hundredths' => 200, 'unit' => 'st', 'unit_price_cents' => 1]], 'other_costs' => [],
        ]])->assertOk();
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'description' => 'Tape', 'quantity_hundredths' => 100, 'unit_price_cents' => 99999, 'vat_rate' => 21])->assertCreated();
        $this->assertNull(DB::table('work_order_materials')->value('unit_price_cents'));

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/workorders/'.$id)->assertOk()->assertJsonPath('data.materials.0.unit_price_cents', 750)->assertJsonPath('data.materials.0.vat_rate', 9)
            ->assertJsonPath('data.materials.0.quantity_hundredths', 200)->assertJsonPath('data.other_costs.0.unit_price_cents', 450);
    }

    public function test_sources_and_the_order_need_their_own_rights(): void
    {
        $order = $this->order(1);
        $quote = $this->acceptedQuote();
        $this->getJson('/api/workorder-sources/orders')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $order)->assertJsonPath('data.0.customer_name', 'Jan Tuin');
        $this->getJson('/api/workorder-sources/orders?q=bestaatniet')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/workorder-sources/quotes?q=jan')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $quote);
        $this->getJson('/api/workorder-sources/quotes?q='.str_repeat('x', 101))->assertUnprocessable();
        $this->postJson('/api/workorders', ['order_id' => 'x'])->assertUnprocessable();
        $this->postJson('/api/workorders', ['order_id' => (string) Str::uuid()])->assertNotFound()->assertJsonPath('code', 'order_not_found');

        // Only the own quotes without `offertes.alle`; no orders without the right to see them.
        $this->actingAs(User::factory()->withRights('werkorders.volledig', 'offertes.inzien')->create());
        $this->getJson('/api/workorder-sources/quotes')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/workorder-sources/orders')->assertForbidden();
        $this->postJson('/api/workorders', ['order_id' => $order])->assertForbidden();
        $this->actingAs(User::factory()->withRights('werkorders.volledig')->create());
        $this->getJson('/api/workorder-sources/quotes')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/workorders', ['order_id' => $order])->assertCreated();
        $this->postJson('/api/workorders', ['quote_id' => $quote])->assertCreated();
        $this->getJson('/api/workorder-sources/orders')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/workorder-sources/quotes')->assertOk()->assertJsonCount(0, 'data');

        $foreign = $this->order(1);
        DB::table('web_orders')->where('id', $foreign)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->postJson('/api/workorders', ['order_id' => $foreign])->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/workorder-sources/orders')->assertUnauthorized();
    }

    public function test_an_order_made_from_a_quote_asks_the_rights_on_that_quote(): void
    {
        $quote = $this->acceptedQuote();
        $order = $this->order(1);
        DB::table('web_orders')->where('id', $order)->update(['quote_id' => $quote]);

        foreach ([['werkorders.volledig', 'verkooporders.inzien'], ['werkorders.volledig', 'verkooporders.inzien', 'offertes.inzien']] as $rights) {
            $this->actingAs(User::factory()->withRights(...$rights)->create());
            $this->postJson('/api/workorders', ['order_id' => $order])->assertConflict()->assertJsonPath('code', 'order_from_quote');
        }
        $this->assertSame(0, DB::table('work_orders')->count());

        $this->actingAs(User::factory()->withRights('werkorders.volledig', 'verkooporders.inzien', 'offertes.inzien', 'offertes.alle')->create());
        $this->postJson('/api/workorders', ['order_id' => $order])->assertCreated()->assertJsonPath('quote_id', $quote);
    }

    public function test_a_quantity_the_order_booked_off_at_once_is_not_booked_again(): void
    {
        // The quote line only has a code; the order finds the article with it.
        $quote = $this->acceptedQuote('2,5', false);
        $this->assertSame(0, DB::table('quote_lines')->where('quote_id', $quote)->whereNotNull('article_id')->count());
        $order = $this->orderFromOldQuote($quote);
        $this->assertSame(7.5, $this->onHand());
        $id = $this->idOf($this->postJson('/api/workorders', ['order_id' => $order])->assertCreated());
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'article_id' => $this->article->id, 'quantity_hundredths' => 250])->assertCreated();
        $this->assertReserved(0.0);
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->assertJsonPath('cost.materials_cents', 0);
        $this->finalize($id, 0)->assertOk();
        $this->assertSame(7.5, $this->onHand());
    }

    public function test_an_order_is_closed_once_its_work_order_is_done(): void
    {
        $order = $this->order(4);
        $customer = Customer::query()->sole();
        $id = $this->idOf($this->postJson('/api/workorders', ['order_id' => $order])->assertCreated());
        $data = app(WebshopPersonData::class);
        $guests = app(GuestOrderData::class);
        $archivable = static fn (): bool => ArchiveKind::archivable(ArchiveKind::WEB_ORDERS)->whereKey($order)->exists();
        DB::table('web_orders')->where('id', $order)->update(['created_at' => now()->subDays(800)]);

        $this->assertCount(1, $data->blockers($customer));
        $this->assertFalse($archivable());
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->assertSame([], $data->blockers($customer));
        $this->assertTrue($archivable());
        // A new article code no longer changes the lines of the finished order.
        $this->postJson('/api/articles/'.$this->article->id.'/change-code', ['code' => 'KOP-26'])->assertOk();
        $this->assertSame('KOP-25', DB::table('web_order_lines')->where('web_order_id', $order)->value('code'));

        // The same for an order of a guest, also for the retention period.
        DB::table('web_orders')->where('id', $order)->update(['customer_id' => null, 'email' => 'gast@example.nl']);
        $this->assertSame([], $guests->blockers('gast@example.nl'));
        $this->assertSame(1, $guests->retention(730)->count());
        DB::table('work_orders')->where('id', $id)->update(['status' => 'bezig']);
        $this->assertCount(1, $guests->blockers('gast@example.nl'));
        $this->assertSame(0, $guests->retention(730)->count());

        // Without its work order nothing is left to do either.
        DB::table('work_orders')->where('id', $id)->update(['deleted_at' => now()]);
        $this->assertSame([], $guests->blockers('gast@example.nl'));
        $this->assertTrue($archivable());
    }

    public function test_a_discount_line_on_the_quote_does_not_block_the_final_nacalculatie(): void
    {
        $quote = $this->idOf($this->postJson('/api/quotes', ['title' => 'Aanleg', 'customer' => ['name' => 'Jan Tuin'], 'lines' => [
            ['description' => 'Aanleg', 'quantity' => '1', 'unit' => 'uur', 'unit_price_cents' => 5500, 'vat_rate' => 21, 'section' => 'arbeid'],
            ['description' => 'Korting', 'quantity' => '1', 'unit_price_cents' => -500, 'vat_rate' => 21, 'section' => 'overig'],
            ['description' => 'Afvoer', 'quantity' => '1', 'unit_price_cents' => 700, 'vat_rate' => 21, 'section' => 'overig'],
        ]])->assertCreated());
        $this->postJson('/api/quotes/'.$quote.'/status', ['status' => 'akkoord'])->assertOk();
        $id = $this->idOf($this->postJson('/api/workorders', ['quote_id' => $quote])->assertCreated());
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();

        // The discount lowers the revenue; it is not a cost below zero, which the screen could not send back.
        $costing = $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->assertJsonPath('revenue_cents', 5700)->assertJsonPath('cost.other_cents', 700);
        $lines = array_map(static fn (mixed $line): array => array_intersect_key(is_array($line) ? $line : [], array_flip(['key', 'kind', 'actual_hundredths', 'unit_cost_cents'])), array_values($this->listOf($costing->json('lines'))));
        $this->finalize($id, 0, $lines)->assertOk();
    }

    public function test_the_expected_revenue_is_what_the_invoice_becomes_and_costs_the_same_queries_for_more_work_orders(): void
    {
        $own = fn (): string => $this->idOf($this->postJson('/api/workorders', ['title' => 'Reparatie', 'data' => [
            'materials' => [$this->planned(250)], 'steps' => [['title' => 'Aanleg', 'hours' => 1.5]], 'other_costs' => [['description' => 'Afvoer', 'quantity_hundredths' => 100, 'unit_price_cents' => 750, 'vat_rate' => 21]],
        ]])->assertCreated());
        $registered = function () use ($own): string {
            $id = $own();
            $this->postJson('/api/workorders/'.$id.'/materials', ['article_id' => $this->article->id, 'used_on' => '2026-12-22', 'quantity_hundredths' => 300])->assertCreated();
            $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-12-22', 'minutes' => 70])->assertCreated();

            return $id;
        };
        $kinds = [
            $own, $registered,
            fn (): string => $this->idOf($this->postJson('/api/workorders', ['order_id' => $this->order(1)])->assertCreated()),
            fn (): string => $this->idOf($this->postJson('/api/workorders', ['quote_id' => $this->acceptedQuote()])->assertCreated()),
            function (): string {
                $quote = $this->acceptedQuote();
                $this->orderFromOldQuote($quote);

                return $this->idOf($this->postJson('/api/workorders', ['quote_id' => $quote])->assertCreated());
            },
        ];
        $first = array_map(static fn (callable $make): string => $make(), $kinds);
        $second = array_map(static fn (callable $make): string => $make(), $kinds);
        // Approved Meerwerk is in it too, without the discount of the quote.
        $this->postJson('/api/workorders/'.$first[3].'/extras', ['kind' => 'artikel', 'article_id' => $this->article->id, 'quantity_hundredths' => 100])->assertCreated();
        DB::table('quotes')->update(['discount_bp' => 1000]);

        $costing = app(WorkOrderCosting::class);
        /** @param list<string> $ids */
        $ask = static function (array $ids) use ($costing): array {
            $workOrders = array_values(WorkOrder::query()->select(WorkOrder::COLUMNS)->whereIn('id', $ids)->get()->all());
            DB::flushQueryLog();
            DB::enableQueryLog();
            $revenue = array_map(static fn (array $found): int => $found['revenue_cents'], $costing->forMany($workOrders));
            DB::disableQueryLog();

            return [$revenue, count(DB::getQueryLog())];
        };
        // The settings are read once per request: the first time does not count.
        $ask($first);
        [, $few] = $ask($first);
        [$revenue, $many] = $ask([...$first, ...$second]);
        $this->assertSame($few, $many);

        foreach ([...$first, ...$second] as $id) {
            $this->postJson('/api/workorders/'.$id.'/invoice')->assertCreated();
            $this->assertSame($this->invoiced($id), $revenue[$id]);
        }
    }

    public function test_a_work_order_whose_quote_is_gone_still_has_a_result(): void
    {
        $id = $this->idOf($this->postJson('/api/workorders', ['title' => 'Aanleg'])->assertCreated());
        DB::table('work_orders')->where('id', $id)->update(['data' => json_encode(['posts' => [['id' => 'p1', 'title' => 'Aanleg zone 1']]])]);
        $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->assertJsonPath('revenue_cents', 0);
    }

    public function test_after_a_restore_from_backup_either_the_order_or_the_work_order_has_the_material(): void
    {
        $order = $this->order(4);
        $id = $this->idOf($this->postJson('/api/workorders', ['order_id' => $order])->assertCreated());
        $backup = (array) DB::table('work_orders')->where('id', $id)->sole(['status', 'order_material', 'data', 'deleted_at']);
        $status = static fn (): mixed => DB::table('web_orders')->where('id', $order)->value('status');
        $restore = static function (array $row) use ($id): void {
            foreach (['status', 'order_material', 'data', 'deleted_at'] as $column) {
                DB::table('work_orders')->where('id', $id)->update([$column => $row[$column]]);
            }
            app(WorkOrderBook::class)->reconcileRestored($id);
        };

        // Cancelled since the backup, so the order is new again: the restored work order takes its material once more.
        $this->putJson('/api/workorders/'.$id, ['status' => 'geannuleerd'])->assertOk();
        $cancelled = (array) DB::table('work_orders')->where('id', $id)->sole(['status', 'order_material', 'data', 'deleted_at']);
        $this->assertSame('nieuw', $status());
        $restore($backup);
        $this->assertSame('werkorder', $status());
        $this->assertReserved(4.0);

        // The other way round: a cancelled work order comes back over a live one, so the order gets its material back.
        $restore($cancelled);
        $this->assertSame('nieuw', $status());
        $this->assertReserved(4.0);

        // The order was picked meanwhile: it keeps its material and the work order holds no line of it.
        DB::table('web_orders')->where('id', $order)->update(['picking_started_at' => now()]);
        $restore($backup);
        $this->assertSame('nieuw', $status());
        $restored = WorkOrder::query()->findOrFail($id);
        $this->assertFalse($restored->order_material);
        $this->assertSame([], $restored->data['materials']);
        $this->assertReserved(4.0);
    }

    public function test_a_guest_with_only_a_work_order_made_by_hand_is_erased_and_logged(): void
    {
        $id = $this->idOf($this->postJson('/api/workorders', ['title' => 'Reparatie', 'customer' => ['name' => 'Jan Tuin', 'email' => 'hand@example.nl']])->assertCreated());
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();

        $this->postJson('/api/customers/guest-anonymize', ['email' => 'hand@example.nl', 'confirm' => 'hand@example.nl', 'password' => 'password'])
            ->assertOk()->assertJsonPath('counts.work_orders', 1);
        $this->assertNotSame('Jan Tuin', DB::table('work_orders')->where('id', $id)->value('customer_name'));
        $this->assertSame(1, DB::table('audit_log')->where('event', 'klanten.guest_erased')->count());
    }

    public function test_the_work_order_of_a_guest_order_is_exported_and_erased_with_the_guest(): void
    {
        $make = function (string $email): string {
            $order = $this->order(1);
            $id = $this->idOf($this->postJson('/api/workorders', ['order_id' => $order, 'site_notes' => 'Achterom'])->assertCreated());
            DB::table('web_orders')->where('id', $order)->update(['customer_id' => null, 'email' => $email, 'created_at' => now()->subDays(800)]);
            DB::table('work_orders')->where('id', $id)->update(['customer_id' => null, 'internal_note' => 'Bel Jan Tuin', 'customer' => json_encode(['name' => 'Jan Tuin', 'email' => $email, 'address' => 'Dorpsstraat 1'])]);

            return $id;
        };
        $id = $make('gast@example.nl');
        $old = $make('oud@example.nl');
        // The e-mail address was changed on the work order: it is still found through its order.
        DB::table('work_orders')->where('id', $id)->update(['customer' => json_encode(['name' => 'Jan Tuin', 'email' => 'ander@example.nl', 'address' => 'Dorpsstraat 1'])]);
        $service = app(PersonDataService::class);
        $row = static fn (string $workOrder): string => json_encode(DB::table('work_orders')->where('id', $workOrder)->sole(), JSON_THROW_ON_ERROR);

        $sheets = array_column(array_map(static fn (PersonSheet $sheet): array => ['name' => $sheet->name, 'rows' => $sheet->rows], $service->guestSheets('gast@example.nl')), 'rows', 'name');
        $this->assertCount(1, $sheets['Gastwerkorders']);
        $this->assertContains('Bel Jan Tuin', $sheets['Gastwerkorders'][0]);
        $this->assertStringContainsString('Werkorder nog niet gereed', implode(' ', $service->guestBlockers('gast@example.nl')));

        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->putJson('/api/workorders/'.$old, ['status' => 'gereed'])->assertOk();
        $this->assertSame([], $service->guestBlockers('gast@example.nl'));
        $counts = $service->anonymizeGuest('gast@example.nl');
        // Its draft invoice has the changed e-mail address too, and is found through the work order.
        $this->assertSame([1, 1], [$counts['work_orders'], $counts['invoices']]);
        $this->assertStringNotContainsString('Tuin', $row($id));
        $this->assertStringNotContainsString('example.nl', $row($id));
        $this->assertStringNotContainsString('Dorpsstraat', $row($id));
        $this->assertStringContainsString('Jan Tuin', $row($old));

        // A shipped order whose work order still has to be carried out waits, as a whole.
        DB::table('web_orders')->where('email', 'oud@example.nl')->update(['status' => 'verzonden']);
        DB::table('work_orders')->where('id', $old)->update(['status' => 'gepland']);
        app(GuestRetention::class)->run(730);
        $this->assertStringContainsString('Jan Tuin', $row($old));
        $this->assertSame(1, DB::table('web_orders')->where('email', 'oud@example.nl')->count());
        DB::table('work_orders')->where('id', $old)->update(['status' => 'gereed']);

        // The retention period reaches the other one, with the draft invoice made for it.
        $counts = app(GuestRetention::class)->run(730);
        $this->assertSame([1, 1], [$counts['work_orders'], $counts['invoices']]);
        $this->assertStringNotContainsString('Tuin', $row($old));
        $this->assertSame(0, DB::table('invoices')->where('customer_name', 'Jan Tuin')->count());
    }

    public function test_an_article_with_a_new_number_is_billed_once(): void
    {
        $id = $this->idOf($this->postJson('/api/workorders', ['title' => 'Koppen', 'data' => ['materials' => [$this->planned(400)]]])->assertCreated());
        $this->postJson('/api/articles/'.$this->article->id.'/change-code', ['code' => 'KOP-25N'])->assertOk();
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'article_id' => $this->article->id, 'quantity_hundredths' => 400])->assertCreated();
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();

        $this->assertSame(['KOP-25N' => 400], DB::table('invoice_lines')->pluck('quantity_hundredths', 'code')->all());
    }

    public function test_only_a_return_is_taken_off_the_planned_material(): void
    {
        $id = $this->idOf($this->postJson('/api/workorders', ['title' => 'Koppen', 'data' => ['materials' => [$this->planned(400)]]])->assertCreated());
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'article_id' => $this->article->id, 'quantity_hundredths' => -100])->assertCreated();
        $this->assertReserved(3.0);
        $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->assertJsonPath('lines.0.planned_hundredths', 400)->assertJsonPath('lines.0.actual_hundredths', 300);
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->assertSame([300], DB::table('invoice_lines')->pluck('quantity_hundredths')->all());
        $this->finalize($id, 0)->assertOk();
        $this->assertSame(7.0, $this->onHand());

        // More back than planned is nothing used, never less than nothing.
        $other = $this->idOf($this->postJson('/api/workorders', ['title' => 'Koppen', 'data' => ['materials' => [$this->planned(100)]]])->assertCreated());
        $this->postJson('/api/workorders/'.$other.'/materials', ['used_on' => '2026-01-05', 'article_id' => $this->article->id, 'quantity_hundredths' => -200])->assertCreated();
        $this->getJson('/api/workorders/'.$other.'/costing')->assertOk()->assertJsonPath('lines.0.actual_hundredths', 0);
        $this->assertReserved(0.0);
    }

    public function test_the_screen_says_what_was_booked_after_the_draft_invoice(): void
    {
        $this->travelTo('2026-01-05 12:00:00');
        $id = $this->idOf($this->postJson('/api/workorders', ['title' => 'Reparatie'])->assertCreated());
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-05', 'minutes' => 60])->assertCreated();
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->getJson('/api/workorders/'.$id)->assertOk()->assertJsonPath('invoices.0.status', 'concept')->assertJsonPath('invoices.0.later', null);

        $this->travel(1)->hours();
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-05', 'minutes' => 240])->assertCreated();
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'article_id' => $this->article->id, 'quantity_hundredths' => 100])->assertCreated();
        $this->postJson('/api/workorders/'.$id.'/extras', ['kind' => 'uren', 'quantity_hundredths' => 200, 'description' => 'Extra sleuf'])->assertCreated();
        $invoice = $this->textOf($this->getJson('/api/workorders/'.$id)->assertOk()
            ->assertJsonPath('invoices.0.later', ['hours_hundredths' => 400, 'materials' => 1, 'extra_hours_hundredths' => 200])->json('invoices.0.id'));
        // The draft itself never changes silently.
        $this->assertSame([100], DB::table('invoice_lines')->pluck('quantity_hundredths')->all());

        // Deleted and made again it holds everything.
        $this->deleteJson('/api/invoices/'.$invoice)->assertSuccessful();
        $this->travel(1)->hours();
        $this->postJson('/api/workorders/'.$id.'/invoice')->assertCreated();
        $this->getJson('/api/workorders/'.$id)->assertOk()->assertJsonCount(1, 'invoices')->assertJsonPath('invoices.0.later', null);
    }

    public function test_a_finished_work_order_stays_out_of_the_archive_until_its_material_is_booked_off(): void
    {
        $id = $this->idOf($this->postJson('/api/workorders', ['title' => 'Koppen', 'data' => ['materials' => [$this->planned(400)]]])->assertCreated());
        $without = $this->idOf($this->postJson('/api/workorders', ['title' => 'Zonder materiaal'])->assertCreated());
        foreach ([$id, $without] as $each) {
            $this->putJson('/api/workorders/'.$each, ['status' => 'gereed'])->assertOk();
        }
        $this->postJson('/api/workorders/archive', ['ids' => [$id]])->assertOk()->assertExactJson(['changed' => 0, 'skipped' => 1, 'held_back' => 1]);
        $this->postJson('/api/admin/archive/preview', ['kinds' => ['werkorders', 'plannen']])->assertOk()->assertJsonPath('total', 1)->assertJsonPath('kinds.0.held_back', 1)->assertJsonPath('kinds.1.held_back', 0);
        $this->postJson('/api/admin/archive/apply', ['kinds' => ['werkorders']])->assertOk()->assertJsonPath('total', 1)->assertJsonPath('kinds.0.held_back', 1);
        $this->assertSame([$without], WorkOrder::query()->whereNotNull('archived_at')->pluck('id')->all());

        $this->finalize($id, 0)->assertOk();
        $this->postJson('/api/workorders/archive', ['ids' => [$id]])->assertOk()->assertExactJson(['changed' => 1, 'skipped' => 0, 'held_back' => 0]);
    }

    public function test_a_work_order_from_before_the_posts_can_be_invoiced(): void
    {
        $id = $this->idOf($this->postJson('/api/workorders', ['title' => 'Oud', 'data' => ['steps' => [['title' => 'Werk', 'hours' => 2]]]])->assertCreated());
        DB::table('work_orders')->where('id', $id)->update(['data' => DB::raw("(data::jsonb - 'posts')::text::json")]);
        $this->postJson('/api/workorders/'.$id.'/invoice')->assertCreated();
        $this->assertSame(12000, $this->invoiced($id));
    }

    private function order(int $quantity): string
    {
        $customer = $this->customer('particulier', ['name' => 'Jan Tuin', 'email' => Str::random(8).'@example.nl', 'phone' => '0612345678', 'address' => "Dorpsstraat 1\n8071AA Nunspeet"])->id;

        return $this->idOf($this->postJson('/api/webshop/manual-orders', [
            'customer_id' => $customer, 'shipping_method' => 'ophalen', 'source' => 'balie', 'send_confirmation' => false, 'lines' => [['code' => 'KOP-25', 'qty' => $quantity]],
        ])->assertCreated());
    }

    private function acceptedQuote(string $quantity = '2', bool $linked = true): string
    {
        $quote = $this->idOf($this->postJson('/api/quotes', [
            'title' => 'Beregening', 'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com'],
            'lines' => [
                ['article_id' => $linked ? $this->article->id : null, 'code' => 'KOP-25', 'description' => 'Kop', 'quantity' => $quantity, 'unit' => 'st', 'unit_price_cents' => 400, 'vat_rate' => 21, 'section' => 'materiaal'],
                ['description' => 'Aanleg', 'quantity' => '1', 'unit' => 'uur', 'unit_price_cents' => 5500, 'vat_rate' => 21, 'section' => 'arbeid'],
            ],
        ])->assertCreated());
        $this->postJson('/api/quotes/'.$quote.'/status', ['status' => 'akkoord'])->assertOk();

        return $quote;
    }

    /**
     * @return array<string, mixed>
     */
    private function planned(int $hundredths): array
    {
        return ['article_id' => $this->article->id, 'code' => 'KOP-25', 'description' => 'Kop', 'quantity_hundredths' => $hundredths, 'unit' => 'st'];
    }

    /**
     * @param  list<array<string, mixed>>|null  $lines
     * @return TestResponse<Response>
     */
    private function finalize(string $id, int $revision, ?array $lines = null): TestResponse
    {
        return $this->postJson('/api/workorders/'.$id.'/costing/finalize', ['revision' => $revision, ...($lines === null ? [] : ['lines' => $lines])]);
    }

    private function invoiced(string $id): int
    {
        return (int) DB::table('invoices')->where('work_order_id', $id)->sum('excl_cents');
    }

    private function onHand(): float
    {
        return (float) StockLevel::query()->where('article_id', $this->article->id)->sole()->on_hand;
    }

    private function assertReserved(float $quantity): void
    {
        $this->assertSame($quantity, (float) DB::table('stock_reservations')->where('article_id', $this->article->id)->sum('quantity'));
    }

    private function textOf(mixed $value): string
    {
        $this->assertIsString($value);

        return $value;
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
     * @param  TestResponse<covariant Response>  $response
     */
    private function idOf(TestResponse $response): string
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
