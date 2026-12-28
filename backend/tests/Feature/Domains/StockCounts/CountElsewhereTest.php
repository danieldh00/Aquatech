<?php

namespace Tests\Feature\Domains\StockCounts;

use App\Domains\Stock\StockLayer;
use App\Domains\Stock\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Orderpick\OrderpickTestHelpers;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\TestCase;

/**
 * Counting outside the count screen (Melding: TAK-0548): 'Voorraad boeken', 'Mutatie boeken', the Excel count and the
 * picker's 'Voorraad klopte niet' also leave goods in the books that are off the shelf for a job or an order.
 */
final class CountElsewhereTest extends TestCase
{
    use OffShelfTestHelpers, OrderpickTestHelpers, RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOffShelf();
    }

    #[TestWith(['boeken'])]
    #[TestWith(['mutatie'])]
    #[TestWith(['excel'])]
    public function test_material_of_a_running_job_is_not_booked_off_twice(string $way): void
    {
        $job = $this->job();
        $this->register($job, 400);
        $this->countThrough($way, '5');
        // Five on the shelf, four with the job: one is really missing.
        $this->assertSame(9.0, $this->onHand());
        $number = DB::table('work_orders')->where('id', $job)->value('number');
        $this->assertIsString($number);
        $note = StockMovement::query()->where('kind', StockMovement::COUNT)->sole()->note;
        $this->assertStringContainsString('plus uit het schap: 4 bij werkorder '.$number, $note);
        $this->assertSame(1, substr_count($note, 'Geteld'), $note);
        $this->later();
        $this->finalizeJob($job);
        $this->assertSame(5.0, $this->onHand());
    }

    #[TestWith(['boeken'])]
    #[TestWith(['mutatie'])]
    #[TestWith(['excel'])]
    public function test_an_order_in_picking_explains_a_shortage_and_never_raises_the_stock(string $way): void
    {
        $order = $this->placeOrder([['code' => 'KOP-25', 'qty' => 3]]);
        $this->postJson("/api/orderpick/orders/{$order}/picking/start")->assertOk();
        $this->countThrough($way, '10');
        $this->assertSame(10.0, $this->onHand());
        $this->later();
        $this->countThrough($way, '6');
        $this->assertSame(9.0, $this->onHand());
        $this->later();
        $this->ship($order, 3);
        $this->assertSame(6.0, $this->onHand());
    }

    #[TestWith(['bulk-book', 'quantity'])]
    #[TestWith(['count-import', 'counted'])]
    public function test_the_check_shows_what_is_added(string $path, string $field): void
    {
        $job = $this->job();
        $this->register($job, 400);
        $body = fn (string $quantity): array => ['kind' => 'telling', 'rows' => [['code' => 'KOP-25', $field => $quantity]]];
        $answer = $this->postJson('/api/stock/'.$path, $body('6'))->assertOk()->assertJsonPath('counts.ongewijzigd', 1);
        $this->assertStringContainsString('Uit het schap maar nog niet afgeboekt, telt mee: 4 bij werkorder', $this->warnings($answer->json('rows.0.warnings')));
        // More than the stock together: the material may still have been on the shelf.
        $answer = $this->postJson('/api/stock/'.$path, $body('10'))->assertOk()->assertJsonPath('counts.wijzigt', 1);
        $this->assertStringContainsString('Samen is dat meer dan de voorraad nu', $this->warnings($answer->json('rows.0.warnings')));
        $this->assertSame(10.0, $this->onHand());
    }

    public function test_several_excel_lines_keep_their_layers_behind_the_goods_of_the_job(): void
    {
        $job = $this->job();
        $this->register($job, 400);
        $this->postJson('/api/stock/count-import', ['rows' => [
            ['code' => 'KOP-25', 'counted' => '2', 'cost_price' => '2,00', 'date' => '01-03-2026'],
            ['code' => 'KOP-25', 'counted' => '3', 'cost_price' => '3,00', 'date' => '15-01-2026'],
        ], 'apply' => true])->assertOk()->assertJsonPath('updated', 1);
        $this->assertSame(9.0, $this->onHand());
        $this->later();
        $this->finalizeJob($job);
        $this->assertSame(5.0, $this->onHand());
        $layers = StockLayer::query()->where('article_id', $this->article->id)->where('remaining', '>', 0)->orderBy('received_at')->get();
        $this->assertSame([[3.0, 300], [2.0, 200]], $layers->map(static fn (StockLayer $layer): array => [(float) $layer->remaining, $layer->unit_cost_cents])->all());
    }

    public function test_the_picker_who_corrects_the_stock_leaves_the_goods_of_a_job_and_of_another_order(): void
    {
        $job = $this->job();
        $this->register($job, 400);
        $other = $this->placeOrder([['code' => 'KOP-25', 'qty' => 2]]);
        $this->postJson("/api/orderpick/orders/{$other}/picking/start")->assertOk();
        $order = $this->placeOrder([['code' => 'KOP-25', 'qty' => 4]]);
        $this->postJson("/api/orderpick/orders/{$order}/picking/start")->assertOk();
        $line = DB::table('web_order_lines')->where('web_order_id', $order)->value('id');
        // Three on the shelf instead of four: one is really missing. The own order is in the counted quantity.
        $this->postJson("/api/orderpick/orders/{$order}/pick", ['shipment_count' => 0, 'lines' => [['line_id' => $line, 'qty' => 3]],
            'backorder' => [['line_id' => $line, 'reason' => 'voorraad_klopte_niet', 'actual_stock' => 3]]])->assertCreated();
        $this->assertSame(6.0, $this->onHand());
        $this->assertSame(9, DB::table('web_order_backorder_log')->where('web_order_id', $order)->value('stock_after'));
        $this->ship($other, 2);
        $this->later();
        $this->finalizeJob($job);
        $this->assertSame(0.0, $this->onHand());
    }

    public function test_the_article_page_lists_what_is_off_the_shelf(): void
    {
        $this->getJson("/api/stock/articles/{$this->article->id}")->assertOk()->assertJsonPath('off_shelf', []);
        $job = $this->job();
        $this->register($job, 400);
        $this->getJson("/api/stock/articles/{$this->article->id}")->assertOk()->assertJsonCount(1, 'off_shelf')
            ->assertJsonPath('off_shelf.0.type', 'job')->assertJsonPath('off_shelf.0.quantity', '4');
    }

    private function countThrough(string $way, string $quantity): void
    {
        match ($way) {
            'boeken' => $this->postJson('/api/stock/bulk-book', ['kind' => 'telling', 'rows' => [['code' => 'KOP-25', 'quantity' => $quantity]], 'apply' => true])->assertOk(),
            'mutatie' => $this->postJson("/api/stock/articles/{$this->article->id}/movements", ['kind' => 'telling', 'quantity' => $quantity])->assertCreated(),
            default => $this->postJson('/api/stock/count-import', ['rows' => [['code' => 'KOP-25', 'counted' => $quantity]], 'apply' => true])->assertOk(),
        };
    }

    private function warnings(mixed $warnings): string
    {
        return is_array($warnings) ? implode(' ', array_filter($warnings, is_string(...))) : '';
    }
}
