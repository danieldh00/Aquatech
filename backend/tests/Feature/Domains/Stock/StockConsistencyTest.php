<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Monitoring\Monitor;
use App\Domains\Monitoring\MonitorIncident;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockConsistency;
use App\Domains\Stock\StockLayer;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockLevel;
use App\Domains\Stock\StockMovement;
use App\Domains\Stock\StockReservation;
use App\Domains\WorkOrders\WorkOrderCostingRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\OrderRows;
use Tests\TestCase;

/**
 * The nightly check whether the stock adds up (Melding: TAK-0543).
 */
final class StockConsistencyTest extends TestCase
{
    use OrderRows, RefreshDatabase, StockTestHelpers;

    private function book(string $articleId, int $pieces, string $kind): void
    {
        app(StockLedger::class)->book($articleId, $pieces * Quantity::SCALE, $kind, 'handmatig', '', null);
    }

    public function test_normal_bookings_opening_stock_and_a_shortage_all_add_up(): void
    {
        $none = ['movements' => [], 'layers' => [], 'reservations' => []];
        $article = $this->article();
        $this->book($article->id, 10, StockMovement::RECEIPT);
        $this->book($article->id, -4, StockMovement::ISSUE);
        $short = $this->article('TEKORT.1');
        $this->book($short->id, -3, StockMovement::ISSUE);
        $this->book($short->id, 5, StockMovement::RECEIPT);
        $this->book($short->id, -4, StockMovement::ISSUE);
        // Stock from before the log: first without any movement, then with one.
        $opening = $this->article('BEGIN.1');
        StockLevel::query()->create(['article_id' => $opening->id, 'on_hand' => '7']);
        $this->assertSame($none, app(StockConsistency::class)->differences());
        $this->book($opening->id, -2, StockMovement::ISSUE);

        $this->assertSame($none, app(StockConsistency::class)->differences());
    }

    public function test_a_level_or_layer_that_was_changed_outside_a_booking_is_found(): void
    {
        $level = $this->article('STAND.1');
        $layer = $this->article('LAAG.1');
        foreach ([$level, $layer] as $article) {
            $this->book($article->id, 10, StockMovement::RECEIPT);
        }
        StockLevel::query()->where('article_id', $level->id)->update(['on_hand' => 8]);
        StockLayer::query()->where('article_id', $layer->id)->update(['remaining' => 6]);

        $found = app(StockConsistency::class)->differences();

        $this->assertSame([['code' => 'STAND.1', 'on_hand' => 8 * Quantity::SCALE, 'expected' => 10 * Quantity::SCALE]], $found['movements']);
        $this->assertSame([
            ['code' => 'LAAG.1', 'on_hand' => 10 * Quantity::SCALE, 'expected' => 6 * Quantity::SCALE],
            ['code' => 'STAND.1', 'on_hand' => 8 * Quantity::SCALE, 'expected' => 10 * Quantity::SCALE],
        ], $found['layers']);
        $this->assertSame('8.0000', StockLevel::query()->where('article_id', $level->id)->value('on_hand'));

        // Bewaking names the articles and what it should be.
        app(Monitor::class)->withUptime(static fn (): ?float => null)->runRound(force: true);
        $message = MonitorIncident::query()->where('check_key', 'voorraad-klopt')->sole()->message;
        $this->assertStringContainsString('Voorraad anders dan de mutaties: STAND.1 8 in plaats van 10.', $message);
        $this->assertStringContainsString('LAAG.1 10 in plaats van 6', $message);
        $this->assertStringNotContainsString('Gereserveerd', $message);
    }

    public function test_a_reservation_of_something_closed_is_found_but_a_gereed_work_order_still_holds_its_material(): void
    {
        $article = $this->article();
        $owners = [];
        foreach (['open' => 'open', 'gereed' => 'gereed', 'definitief' => 'gereed', 'geannuleerd' => 'geannuleerd', 'verwijderd' => 'open'] as $name => $status) {
            $owners[$name] = $this->workOrderRow();
            DB::table('work_orders')->where('id', $owners[$name])->update(['number' => 'WO-'.$name, 'status' => $status, 'deleted_at' => $name === 'verwijderd' ? now() : null]);
            StockReservation::query()->create(['article_id' => $article->id, 'work_order_id' => $owners[$name], 'quantity' => '1']);
        }
        (new WorkOrderCostingRecord)->forceFill(['work_order_id' => $owners['definitief'], 'status' => WorkOrderCostingRecord::FINAL, 'revision' => 1, 'lines' => []])->save();
        foreach (['nieuw', 'verzonden'] as $status) {
            $order = $this->webOrderRow();
            DB::table('web_orders')->where('id', $order)->update(['number' => 'VO-'.$status, 'status' => $status]);
            StockReservation::query()->create(['article_id' => $article->id, 'web_order_id' => $order, 'quantity' => '2']);
        }

        $this->assertSame([
            ['code' => $article->code, 'owner' => 'VO-verzonden', 'quantity' => 2 * Quantity::SCALE],
            ['code' => $article->code, 'owner' => 'WO-definitief', 'quantity' => Quantity::SCALE],
            ['code' => $article->code, 'owner' => 'WO-geannuleerd', 'quantity' => Quantity::SCALE],
            ['code' => $article->code, 'owner' => 'WO-verwijderd', 'quantity' => Quantity::SCALE],
        ], app(StockConsistency::class)->differences()['reservations']);
    }
}
