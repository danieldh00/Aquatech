<?php

namespace Tests\Feature\Domains\StockCounts;

use App\Domains\Articles\Article;
use App\Domains\Articles\Composition\Compositions;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockLevel;
use App\Domains\StockCounts\StockCountLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Orderpick\OrderpickTestHelpers;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\Support\PdfText;
use Tests\TestCase;
use ZipArchive;

/**
 * Goods that are off the shelf for a job or an order but not booked yet are not missing (Melding: TAK-0520): after the
 * count and the later booking the stock is what really lies on the shelf.
 */
final class OffShelfTest extends TestCase
{
    use OrderpickTestHelpers, RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    private Article $article;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withOnlinePayment();
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false, 'verkooporder-automatisch' => false]])->assertOk();
        $this->article = $this->shopArticle('KOP-25', 400);
        $this->receive($this->article, '10', 100);
    }

    public function test_material_of_a_job_without_final_nacalculatie_is_not_booked_off_twice(): void
    {
        $job = $this->job();
        $this->register($job, 400);
        $count = $this->startCount();
        $this->later();

        $line = $this->counted($count, '6');
        $line->assertJsonPath('expected_at_count', '10')->assertJsonPath('off_shelf_qty', '4')->assertJsonPath('difference', '0')->assertJsonPath('difference_cents', 0)
            ->assertJsonPath('value_counted_cents', 1000)->assertJsonPath('off_shelf.0.type', 'job')->assertJsonPath('off_shelf.0.quantity', '4');
        $this->assertSame(DB::table('work_orders')->where('id', $job)->value('number'), $line->json('off_shelf.0.number'));

        $this->later();
        $this->close($count);
        $this->assertSame(10.0, $this->onHand());
        $this->later();
        $this->finalizeJob($job);
        $this->assertSame(6.0, $this->onHand());
        // The closed count keeps what it was closed with.
        $this->getJson("/api/stock-counts/{$count}/lines")->assertOk()->assertJsonPath('data.0.off_shelf_qty', '4')->assertJsonPath('data.0.difference', '0');
    }

    public function test_a_real_difference_next_to_a_running_job_is_still_booked(): void
    {
        $job = $this->job();
        $this->register($job, 400);
        $count = $this->startCount();
        $this->later();
        $this->counted($count, '5')->assertJsonPath('difference', '-1');
        $this->close($count);
        $this->later();
        $this->finalizeJob($job);
        $this->assertSame(5.0, $this->onHand());
    }

    public function test_a_nacalculatie_made_final_between_counting_and_closing_counts_once(): void
    {
        $job = $this->job();
        $this->register($job, 400);
        $count = $this->startCount();
        $this->later();
        $this->counted($count, '6');
        $this->later();
        $this->finalizeJob($job);
        $this->later();
        $this->close($count);
        $this->assertSame(6.0, $this->onHand());
    }

    public function test_a_final_nacalculatie_before_the_count_is_already_in_the_books(): void
    {
        $job = $this->job();
        $this->register($job, 400);
        $this->finalizeJob($job);
        $this->later();
        $count = $this->startCount();
        $this->later();
        $this->counted($count, '6')->assertJsonPath('off_shelf_qty', '0')->assertJsonPath('difference', '0');
    }

    public function test_the_day_of_use_decides_for_material_registered_after_the_count(): void
    {
        $job = $this->job();
        $count = $this->startCount();
        $this->later();
        $this->counted($count, '6')->assertJsonPath('difference', '-4');
        $this->later();
        // Used after the shelf was counted: still on the shelf at that moment.
        $today = $this->register($job, 300, now('Europe/Amsterdam')->toDateString());
        $this->getJson("/api/stock-counts/{$count}/lines")->assertJsonPath('data.0.difference', '-4');
        $this->deleteJson("/api/workorders/{$job}/materials/{$today}")->assertSuccessful();
        // Used the day before, registered late.
        $this->register($job, 400, now('Europe/Amsterdam')->subDay()->toDateString());
        $this->getJson("/api/stock-counts/{$count}/lines")->assertJsonPath('data.0.difference', '0')->assertJsonPath('data.0.off_shelf_qty', '4');
        $this->close($count);
        $this->later();
        $this->finalizeJob($job);
        $this->assertSame(6.0, $this->onHand());
    }

    public function test_a_finished_job_without_registration_counts_with_its_plan(): void
    {
        $job = $this->job(400);
        $count = $this->startCount();
        $this->later();
        $this->counted($count, '10')->assertJsonPath('off_shelf_qty', '0');
        $this->putJson("/api/workorders/{$job}", ['status' => 'gereed'])->assertOk();
        $this->later();
        $this->counted($count, '6')->assertJsonPath('off_shelf_qty', '4')->assertJsonPath('difference', '0');
        $this->close($count);
        $this->later();
        $this->postJson("/api/workorders/{$job}/costing/finalize", ['revision' => 0])->assertOk();
        $this->assertSame(6.0, $this->onHand());
    }

    public function test_material_of_a_job_cancelled_after_the_count_is_back_on_the_shelf(): void
    {
        $job = $this->job();
        $this->register($job, 400);
        $count = $this->startCount();
        $this->later();
        $this->counted($count, '6');
        $this->later();
        $this->putJson("/api/workorders/{$job}", ['status' => 'geannuleerd'])->assertOk();
        $this->getJson("/api/stock-counts/{$count}/lines")->assertJsonPath('data.0.difference', '0');
        $this->close($count);
        $this->assertSame(10.0, $this->onHand());
    }

    public function test_material_returned_in_full_between_counting_and_closing_is_not_missing(): void
    {
        $job = $this->job();
        $this->register($job, 400);
        $count = $this->startCount();
        $this->later();
        $this->counted($count, '6')->assertJsonPath('difference', '0');
        $this->later();
        $this->register($job, -400);
        $this->getJson("/api/stock-counts/{$count}/lines")->assertJsonPath('data.0.off_shelf_qty', '4')->assertJsonPath('data.0.difference', '0');
        $this->close($count);
        $this->assertSame(10.0, $this->onHand());
    }

    #[TestWith([0])]
    #[TestWith([1])]
    public function test_a_finished_job_registered_after_the_count_keeps_counting(int $daysLater): void
    {
        $job = $this->job(400);
        $this->putJson("/api/workorders/{$job}", ['status' => 'gereed'])->assertOk();
        $count = $this->startCount();
        $this->later();
        $this->counted($count, '6')->assertJsonPath('off_shelf_qty', '4')->assertJsonPath('difference', '0');
        $this->later();
        $this->travel($daysLater)->days();
        $this->register($job, 400);
        $this->getJson("/api/stock-counts/{$count}/lines")->assertJsonPath('data.0.off_shelf_qty', '4')->assertJsonPath('data.0.difference', '0');
        $this->close($count);
        $this->later();
        $this->postJson("/api/workorders/{$job}/costing/finalize", ['revision' => 0])->assertOk();
        $this->assertSame(6.0, $this->onHand());
    }

    public function test_a_return_on_a_finished_job_with_only_a_plan_keeps_the_plan(): void
    {
        $job = $this->job(400);
        $this->putJson("/api/workorders/{$job}", ['status' => 'gereed'])->assertOk();
        $count = $this->startCount();
        $this->later();
        $this->counted($count, '6')->assertJsonPath('difference', '0');
        $this->travel(1)->days();
        $this->register($job, -400);
        $this->close($count);
        $this->assertSame(10.0, $this->onHand());
    }

    public function test_extra_material_for_a_finished_job_taken_after_the_count_was_still_on_the_shelf(): void
    {
        $job = $this->job();
        $this->register($job, 400);
        $this->putJson("/api/workorders/{$job}", ['status' => 'gereed'])->assertOk();
        $count = $this->startCount();
        $this->later();
        $this->counted($count, '6')->assertJsonPath('off_shelf_qty', '4');
        $this->later();
        $this->register($job, 200);
        $this->getJson("/api/stock-counts/{$count}/lines")->assertJsonPath('data.0.off_shelf_qty', '4')->assertJsonPath('data.0.difference', '0');
    }

    public function test_an_order_in_picking_is_not_booked_off_twice(): void
    {
        $order = $this->placeOrder([['code' => 'KOP-25', 'qty' => 3]]);
        $this->postJson("/api/orderpick/orders/{$order}/picking/start")->assertOk();
        $count = $this->startCount();
        $this->later();
        $this->counted($count, '7')->assertJsonPath('off_shelf_qty', '3')->assertJsonPath('off_shelf.0.type', 'order')->assertJsonPath('difference', '0');
        $this->later();
        $this->close($count);
        $this->later();
        $this->ship($order, 3);
        $this->assertSame(7.0, $this->onHand());
    }

    public function test_an_order_shipped_or_cancelled_between_counting_and_closing_counts_once(): void
    {
        $shipped = $this->placeOrder([['code' => 'KOP-25', 'qty' => 3]]);
        $back = $this->placeOrder([['code' => 'KOP-25', 'qty' => 2]]);
        $this->postJson("/api/orderpick/orders/{$shipped}/picking/start")->assertOk();
        $this->postJson("/api/orderpick/orders/{$back}/picking/start")->assertOk();
        $count = $this->startCount();
        $this->later();
        $this->counted($count, '5')->assertJsonPath('off_shelf_qty', '5');
        $this->later();
        $this->ship($shipped, 3);
        $this->postJson("/api/orderpick/orders/{$back}/picking/cancel")->assertOk();
        $this->later();
        $this->close($count);
        $this->assertSame(7.0, $this->onHand());
    }

    /** Picking was started, but the picker had not reached this shelf yet: an order never makes the stock higher. */
    public function test_an_order_in_picking_only_explains_a_shortage(): void
    {
        $order = $this->placeOrder([['code' => 'KOP-25', 'qty' => 3]]);
        $this->postJson("/api/orderpick/orders/{$order}/picking/start")->assertOk();
        $count = $this->startCount();
        $this->later();
        $this->counted($count, '10')->assertJsonPath('off_shelf_qty', '0')->assertJsonPath('difference', '0');
        $this->close($count);
        $this->later();
        $this->ship($order, 3);
        $this->assertSame(7.0, $this->onHand());
    }

    public function test_what_an_order_already_shipped_is_not_off_the_shelf_and_unbooked(): void
    {
        $order = $this->placeOrder([['code' => 'KOP-25', 'qty' => 3]]);
        $this->postJson("/api/orderpick/orders/{$order}/picking/start")->assertOk();
        $this->ship($order, 1);
        $this->later();
        $count = $this->startCount();
        $this->later();
        $this->counted($count, '8')->assertJsonPath('off_shelf_qty', '0')->assertJsonPath('difference', '-1');
    }

    /** Lines added to a shipped order open it again; only the new round is off the shelf and unbooked. */
    public function test_an_order_picked_in_a_new_round_after_a_shipment_is_not_booked_off_twice(): void
    {
        $order = $this->placeOrder([['code' => 'KOP-25', 'qty' => 2]]);
        $this->postJson("/api/orderpick/orders/{$order}/picking/start")->assertOk();
        $this->ship($order, 2);
        $this->later();
        $this->postJson("/api/webshop/orders/{$order}/changes", ['send_confirmation' => false, 'changes' => [['op' => 'add', 'code' => 'KOP-25', 'qty' => 3]]])->assertOk();
        $this->later();
        $this->postJson("/api/orderpick/orders/{$order}/picking/start")->assertOk();
        $count = $this->startCount();
        $this->later();
        // 8 in the books after the first shipment, 3 with the picker, 1 really missing.
        $this->counted($count, '4')->assertJsonPath('expected_at_count', '8')->assertJsonPath('off_shelf_qty', '3')->assertJsonPath('difference', '-1');
        $this->later();
        $this->close($count);
        $this->later();
        $added = DB::table('web_order_lines')->where('web_order_id', $order)->where('qty', 3)->value('id');
        $this->postJson("/api/orderpick/orders/{$order}/pick", ['shipment_count' => 1, 'lines' => [['line_id' => $added, 'qty' => 3]]])->assertSuccessful();
        $this->assertSame(4.0, $this->onHand());
    }

    public function test_the_rest_of_an_order_picked_after_a_part_shipped_without_picking_counts(): void
    {
        $order = $this->placeOrder([['code' => 'KOP-25', 'qty' => 5]]);
        $this->ship($order, 2);
        $this->later();
        $this->postJson("/api/orderpick/orders/{$order}/picking/start")->assertOk();
        $count = $this->startCount();
        $this->later();
        $this->counted($count, '4')->assertJsonPath('off_shelf_qty', '3')->assertJsonPath('difference', '-1');
    }

    public function test_an_uncounted_line_counted_as_zero_keeps_what_is_with_a_job(): void
    {
        $job = $this->job();
        $this->register($job, 400);
        $count = $this->startCount();
        $this->later();
        $this->getJson("/api/stock-counts/{$count}/lines")->assertJsonPath('data.0.off_shelf_qty', '4')->assertJsonPath('data.0.difference', null);
        // The closing window names only what really goes.
        $this->getJson("/api/stock-counts/{$count}")->assertOk()->assertJsonPath('write_off.lines', 1)->assertJsonPath('write_off.largest.0.quantity', '6');
        $this->close($count, 'nul');
        $this->assertSame(4.0, $this->onHand());
        $this->later();
        $this->finalizeJob($job);
        $this->assertSame(0.0, $this->onHand());
    }

    public function test_an_uncounted_line_left_unchanged_books_nothing(): void
    {
        $job = $this->job();
        $this->register($job, 400);
        $count = $this->startCount();
        $this->later();
        $this->close($count, 'ongewijzigd');
        $this->assertSame(10.0, $this->onHand());
    }

    public function test_a_line_counted_before_this_column_existed_is_worked_out_afterwards(): void
    {
        $order = $this->placeOrder([['code' => 'KOP-25', 'qty' => 3]]);
        $this->postJson("/api/orderpick/orders/{$order}/picking/start")->assertOk();
        $count = $this->startCount();
        $this->later();
        $this->counted($count, '7');
        StockCountLine::query()->where('count_id', $count)->update(['off_shelf' => null]);
        $this->getJson("/api/stock-counts/{$count}/lines")->assertJsonPath('data.0.off_shelf_qty', '3')->assertJsonPath('data.0.difference', '0');
    }

    /** A composed product that still has to be made is taken from its parts (ADR 0174). */
    public function test_the_parts_of_a_composed_product_for_a_job_are_off_the_shelf(): void
    {
        $set = $this->shopArticle('SET-1', 2000);
        $this->receive($set, '1', 300);
        app(Compositions::class)->save($set->refresh(), [['article_id' => $this->article->id, 'quantity' => 2 * Quantity::SCALE]]);
        $job = $this->job();
        $this->register($job, 300, article: $set);
        $count = $this->startCount();
        $this->later();
        // Three sets used: the assembled one and two made from four parts.
        $this->counted($count, '6')->assertJsonPath('off_shelf_qty', '4')->assertJsonPath('difference', '0');
        $this->counted($count, '0', 'SET-1')->assertJsonPath('off_shelf_qty', '1')->assertJsonPath('difference', '0');
        $this->close($count);
        $this->later();
        $this->finalizeJob($job);
        $this->assertSame(6.0, $this->onHand());
        $this->assertSame(0.0, $this->onHand($set));
    }

    public function test_the_statement_and_the_report_say_where_the_goods_are(): void
    {
        $job = $this->job();
        $this->register($job, 400);
        $count = $this->startCount();
        $this->later();
        $this->counted($count, '6');

        $number = DB::table('work_orders')->where('id', $job)->value('number');
        $this->assertIsString($number);
        $statement = PdfText::of($this->get("/api/stock-counts/{$count}/statement.pdf")->assertOk()->getContent() ?: '');
        $this->assertStringContainsString('Uit schap', $statement);
        $this->assertStringContainsString('nog niet afgeboekt', $statement);
        $this->getJson("/api/stock-counts/{$count}/report")->assertOk()->assertJsonPath('lines.0.off_shelf.0.number', $number)->assertJsonPath('totals.with_difference', 0);
        $path = (string) tempnam(sys_get_temp_dir(), 'telling');
        file_put_contents($path, $this->get("/api/stock-counts/{$count}/report.xlsx")->assertOk()->getContent() ?: '');
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $lines = '';
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $lines .= (string) $zip->getFromIndex($index);
        }
        $zip->close();
        unlink($path);
        $this->assertStringContainsString('Uit schap, nog niet geboekt', $lines);
        $this->assertStringContainsString('werkorder '.$number.': 4', $lines);
    }

    public function test_the_counter_stays_blind(): void
    {
        $job = $this->job();
        $this->register($job, 400);
        $count = $this->startCount();
        $this->later();
        $line = StockCountLine::query()->where('count_id', $count)->firstOrFail()->id;
        $this->actingAs(User::factory()->withRole('picker')->create());
        $answer = $this->postJson("/api/stock-counts/{$count}/blind-lines/{$line}/count", ['quantity' => '6', 'client_id' => 'scanner-0001'])->assertOk();
        $this->assertStringNotContainsString('off_shelf', (string) $answer->getContent());
        $this->assertStringNotContainsString('off_shelf', (string) $this->getJson("/api/stock-counts/{$count}/blind-lines?location=")->assertOk()->getContent());
    }

    private function later(): void
    {
        $this->travel(1)->minutes();
    }

    private function startCount(): string
    {
        return $this->idOf($this->postJson('/api/stock-counts', ['kind' => 'tussentijds', 'reference_date' => now('Europe/Amsterdam')->toDateString()])->assertCreated());
    }

    /**
     * @return TestResponse<Response>
     */
    private function counted(string $count, string $quantity, string $code = 'KOP-25'): TestResponse
    {
        $line = StockCountLine::query()->where('count_id', $count)->where('code', $code)->firstOrFail()->id;

        return $this->postJson("/api/stock-counts/{$count}/lines/{$line}/count", ['quantity' => $quantity, 'client_id' => (string) Str::uuid7()])->assertOk();
    }

    private function close(string $count, ?string $open = null): void
    {
        $this->postJson("/api/stock-counts/{$count}/close", ['password' => 'password', 'open' => $open, 'accept_recounts' => true])->assertOk();
    }

    private function job(?int $plannedHundredths = null): string
    {
        $materials = $plannedHundredths === null ? [] : [['article_id' => $this->article->id, 'code' => 'KOP-25', 'description' => 'Kop', 'quantity_hundredths' => $plannedHundredths, 'unit' => 'st']];

        return $this->idOf($this->postJson('/api/workorders', ['title' => 'Aanleg', 'data' => ['materials' => $materials]])->assertCreated());
    }

    private function register(string $job, int $hundredths, ?string $day = null, ?Article $article = null): string
    {
        return $this->idOf($this->postJson("/api/workorders/{$job}/materials", [
            'used_on' => $day ?? now('Europe/Amsterdam')->toDateString(), 'article_id' => ($article ?? $this->article)->id, 'quantity_hundredths' => $hundredths,
        ])->assertCreated());
    }

    private function finalizeJob(string $job): void
    {
        $this->putJson("/api/workorders/{$job}", ['status' => 'gereed'])->assertOk();
        $this->postJson("/api/workorders/{$job}/costing/finalize", ['revision' => 0])->assertOk();
    }

    private function ship(string $order, int $quantity): void
    {
        $line = DB::table('web_order_lines')->where('web_order_id', $order)->value('id');
        $this->postJson("/api/orderpick/orders/{$order}/pick", ['shipment_count' => 0, 'lines' => [['line_id' => $line, 'qty' => $quantity]]])->assertSuccessful();
    }

    private function onHand(?Article $article = null): float
    {
        return (float) StockLevel::query()->where('article_id', ($article ?? $this->article)->id)->sole()->on_hand;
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
