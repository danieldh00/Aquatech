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
        $this->actingAs(User::factory()->admin()->create());
        $this->receive($known, '10', 400);
        $this->receive($unknown, '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 3], ['code' => 'SPR-2', 'qty' => 2]]);
        $notShipped = $this->placeOrder([['code' => 'SPR-1', 'qty' => 1]]);
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', [
            'lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 3], ['line_id' => $this->lineId($order, 'SPR-2'), 'qty' => 2]], 'shipment_count' => 0,
        ])->assertCreated();
        $this->assertNotSame('', $notShipped);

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
}
