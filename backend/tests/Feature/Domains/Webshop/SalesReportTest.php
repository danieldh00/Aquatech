<?php

namespace Tests\Feature\Domains\Webshop;

use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Domains\Orderpick\OrderpickTestHelpers;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\TestCase;

/**
 * The sales report of the webshop: revenue excl. VAT of shipped lines, the FIFO purchase value, profit and margin, and
 * "unknown" when the purchase price is not known (never guessed). Only with `beheer`.
 */
final class SalesReportTest extends TestCase
{
    use OrderpickTestHelpers, RefreshDatabase, StockTestHelpers, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withOnlinePayment();
    }

    public function test_report_needs_beheer_and_a_sane_period(): void
    {
        $this->getJson('/api/webshop/report')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/webshop/report')->assertForbidden();
        $this->getJson('/api/webshop/report.xlsx')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/webshop/report?from=2026-12-10&to=2026-12-01')->assertUnprocessable()->assertJsonValidationErrors(['to']);
        $this->getJson('/api/webshop/report?from=2020-01-01&to=2026-12-01')->assertUnprocessable()->assertJsonValidationErrors(['to']);
        $this->getJson('/api/webshop/report?interval=hour')->assertUnprocessable()->assertJsonValidationErrors(['interval']);
    }

    public function test_shipped_lines_count_with_their_fifo_purchase_price(): void
    {
        $known = $this->shopArticle('SPR-1', 1000);
        $unknown = $this->shopArticle('SPR-2', 500);
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->receive($known, '10', 400);
        $this->receive($unknown, '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 3], ['code' => 'SPR-2', 'qty' => 2]]);
        $notShipped = $this->placeOrder([['code' => 'SPR-1', 'qty' => 1]]);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', [
            'lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 3], ['line_id' => $this->lineId($order, 'SPR-2'), 'qty' => 2]], 'shipment_count' => 0,
        ])->assertCreated();
        $this->assertNotSame('', $notShipped);
        $this->actingAs(User::factory()->admin()->create());

        $today = now('Europe/Amsterdam')->format('Y-m-d');
        $report = $this->getJson('/api/webshop/report?from='.$today.'&to='.$today)->assertOk()->json();

        $this->assertSame(1, $report['totals']['orders']);
        // 3 x 10,00 + 2 x 5,00 excl. VAT.
        $this->assertSame(4000, $report['totals']['revenue_cents']);
        // Only SPR-1 has a purchase price: 3 x 4,00 against 30,00 revenue.
        $this->assertSame(1200, $report['totals']['cost_cents']);
        $this->assertSame(1800, $report['totals']['profit_cents']);
        $this->assertSame(60.0, $report['totals']['margin_pct']);
        $this->assertEquals(2, $report['totals']['unknown_qty']);
        $this->assertCount(1, $report['series']);
        $this->assertSame('SPR-1', $report['items'][0]['code']);
        $this->assertSame('Zonder categorie', $report['categories'][0]['name']);

        $file = $this->get('/api/webshop/report.xlsx?from='.$today.'&to='.$today)->assertOk();
        $table = (new XlsxReader)->read($file->getContent());
        $this->assertSame(['Onderdeel', 'Waarde'], $table['headers']);

        // Another period has no sales.
        $empty = $this->getJson('/api/webshop/report?from=2020-01-01&to=2020-02-01')->assertOk()->json();
        $this->assertSame(0, $empty['totals']['revenue_cents']);
        $this->assertNull($empty['totals']['margin_pct']);
    }

    /**
     * A shipped order of 3 pieces (purchase 4,00, sale 10,00 each) of which 1 piece is returned and completed.
     */
    private function returnedOrder(bool $restock): void
    {
        $article = $this->shopArticle('SPR-1', 1000);
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->receive($article, '10', 400);
        $customer = $this->customer();
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 3]], ['customer_id' => $customer->id, 'payment_method' => 'rekening']);
        $line = $this->lineId($order, 'SPR-1');
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $line, 'qty' => 3]], 'shipment_count' => 0])->assertCreated();
        $return = $this->postJson('/api/shop/orders/'.$order.'/returns', [
            'customer_id' => $customer->id, 'lines' => [['line_id' => $line, 'qty' => 1]], 'reason' => 'verkeerd',
        ], $this->shopHeaders())->assertCreated()->json('return.id');
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/webshop/returns/'.$return.'/decision', ['approve' => true, 'lines' => [['line_id' => $line, 'qty' => 1]]])->assertOk();
        $this->postJson('/api/webshop/returns/'.$return.'/complete', ['restock' => $restock])->assertOk();
    }

    public function test_a_return_without_restock_lowers_the_profit_by_its_revenue(): void
    {
        $this->returnedOrder(false);
        $today = now('Europe/Amsterdam')->format('Y-m-d');
        $totals = $this->getJson('/api/webshop/report?from='.$today.'&to='.$today)->assertOk()->json('totals');

        // 3 x 10,00 sold, 1 returned: revenue 20,00, the purchase value of 3 pieces stays (the piece is gone), profit 8,00.
        $this->assertSame(2000, $totals['revenue_cents']);
        $this->assertSame(1200, $totals['cost_cents']);
        $this->assertSame(800, $totals['profit_cents']);
        $this->assertSame(40.0, $totals['margin_pct']);
        $this->assertSame(1, $totals['return_lines']);
    }

    public function test_a_restocked_return_gives_its_purchase_value_back(): void
    {
        $this->returnedOrder(true);
        $today = now('Europe/Amsterdam')->format('Y-m-d');
        $totals = $this->getJson('/api/webshop/report?from='.$today.'&to='.$today)->assertOk()->json('totals');

        // Revenue 20,00 and purchase value of 2 pieces (8,00): profit 12,00.
        $this->assertSame(2000, $totals['revenue_cents']);
        $this->assertSame(800, $totals['cost_cents']);
        $this->assertSame(1200, $totals['profit_cents']);
        $this->assertSame(60.0, $totals['margin_pct']);
    }
}
