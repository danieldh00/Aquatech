<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Article;
use App\Domains\Stock\StockMovement;
use App\Domains\Webshop\Report\SalesReport;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Orderpick\OrderpickTestHelpers;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\ShopCustomerSession;
use Tests\TestCase;

/**
 * The sales report of the webshop: revenue excl. VAT of shipped lines, the FIFO purchase value, profit and margin, and
 * "unknown" when the purchase price is not known (never guessed). Only with `beheer`.
 */
final class SalesReportTest extends TestCase
{
    use OrderpickTestHelpers, RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withOnlinePayment();
    }

    /** A value that must be a string (narrows mixed JSON for the static analysis). */
    private function text(mixed $value): string
    {
        $this->assertIsString($value);

        return $value;
    }

    public function test_report_needs_beheer_and_a_sane_period(): void
    {
        $this->getJson('/api/webshop/report')->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('voorraad.volledig', 'offertes.volledig')->create());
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
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', [
            'lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 3], ['line_id' => $this->lineId($order, 'SPR-2'), 'qty' => 2]], 'shipment_count' => 0,
        ])->assertCreated();
        $this->assertNotSame('', $notShipped);
        $this->actingAs(User::factory()->admin()->create());

        $today = $this->today();
        $this->getJson('/api/webshop/report?from='.$today.'&to='.$today)->assertOk()
            ->assertJsonPath('totals.orders', 1)
            // 3 x 10,00 + 2 x 5,00 excl. VAT.
            ->assertJsonPath('totals.revenue_cents', 4000)
            // Only SPR-1 has a purchase price: 3 x 4,00 against 30,00 revenue.
            ->assertJsonPath('totals.cost_cents', 1200)
            ->assertJsonPath('totals.profit_cents', 1800)
            ->assertJsonPath('totals.margin_pct', 60)
            ->assertJsonPath('totals.unknown_qty', 2)
            ->assertJsonCount(1, 'series')
            ->assertJsonPath('items.0.code', 'SPR-1')
            ->assertJsonPath('categories.0.name', 'Zonder categorie');

        // The dashboard tiles use the same figures: profit in cents, margin in basis points, unknown pieces in the hint.
        $tiles = [];
        foreach ((array) $this->getJson('/api/kpis')->assertOk()->json('kpis') as $tile) {
            $this->assertIsArray($tile);
            $tiles[$this->text($tile['key'])] = $tile;
        }
        $this->assertSame(1800, $tiles['winst']['value']);
        $this->assertStringContainsString('2 webshopstuks zonder inkoopprijs', $this->text($tiles['winst']['detail']));
        $this->assertSame(6000, $tiles['marge']['value']);

        $file = $this->get('/api/webshop/report.xlsx?from='.$today.'&to='.$today)->assertOk();
        $table = (new XlsxReader)->read((string) $file->getContent());
        $this->assertSame(['Onderdeel', 'Waarde'], $table['headers']);

        // Another period has no sales.
        $this->getJson('/api/webshop/report?from=2020-01-01&to=2020-02-01')->assertOk()
            ->assertJsonPath('totals.revenue_cents', 0)
            ->assertJsonPath('totals.margin_pct', null);
    }

    public function test_a_long_period_adds_up_without_keeping_every_line_in_memory(): void
    {
        $article = $this->shopArticle('SPR-1', 1000);
        $this->actingAs(User::factory()->admin()->create());
        $this->receive($article, '10', 400);
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]]);
        $copy = static fn (string $table, string $fresh): string => 'INSERT INTO '.$table.' SELECT (jsonb_populate_record(original, '.$fresh.')).* FROM '.$table.' AS original';
        // The same order 2,500 times, each shipped on its own: more than one round of reading.
        DB::statement($copy('web_orders', "jsonb_build_object('id', md5('o' || n)::uuid, 'number', 'KOPIE-' || n)").', generate_series(1, 2500) AS n WHERE original.id = ?', [$order]);
        DB::statement($copy('web_order_lines', "jsonb_build_object('id', md5('l' || n)::uuid, 'web_order_id', md5('o' || n)::uuid)").', generate_series(1, 2500) AS n WHERE original.web_order_id = ?', [$order]);
        DB::statement("INSERT INTO web_order_shipments (id, tenant_id, web_order_id, number, shipped_by_name, carrier, created_at, updated_at) SELECT md5('s' || n)::uuid, tenant_id, md5('o' || n)::uuid, 1, 'Picker', 'dpd', now(), now() FROM web_orders, generate_series(1, 2500) AS n WHERE web_orders.id = ?", [$order]);
        DB::statement("INSERT INTO web_order_shipment_lines (id, tenant_id, shipment_id, web_order_line_id, qty) SELECT md5('r' || n)::uuid, tenant_id, md5('s' || n)::uuid, md5('l' || n)::uuid, 2 FROM web_orders, generate_series(1, 2500) AS n WHERE web_orders.id = ?", [$order]);

        $today = $this->today();
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $report = app(SalesReport::class)->build($today, $today, null);

        $this->assertSame([2500, 5000000, 5000.0], [$report['totals']['orders'], $report['totals']['revenue_cents'], $report['totals']['qty']]);
        $this->assertSame(5000000, $report['categories'][0]['revenue_cents']);
        $this->assertLessThan(12 * 1024 * 1024, memory_get_peak_usage() - $before);
    }

    /**
     * Melding: report day boundaries are Amsterdam days. 23:30 UTC is 00:30 the next day in Amsterdam, so a shipment then
     * belongs to the next day, in the report and in the dashboard tiles.
     */
    public function test_a_shipment_just_after_amsterdam_midnight_counts_for_the_amsterdam_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-16 23:30:00', 'UTC'));
        $article = $this->shopArticle('SPR-1', 1000);
        $this->actingAs(User::factory()->admin()->create());
        $this->receive($article, '10', 400);
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 3]]);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 3]], 'shipment_count' => 0])->assertCreated();
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/webshop/report?from=2026-12-17&to=2026-12-17')->assertOk()
            ->assertJsonPath('totals.revenue_cents', 3000)
            ->assertJsonPath('series.0.start', '2026-12-17');
        $this->getJson('/api/webshop/report?from=2026-12-16&to=2026-12-16')->assertOk()
            ->assertJsonPath('totals.revenue_cents', 0);
    }

    private function today(): string
    {
        return CarbonImmutable::now('Europe/Amsterdam')->format('Y-m-d');
    }

    /**
     * A shipped order of 3 pieces (purchase 4,00, sale 10,00 each) of which 1 piece is returned and completed.
     */
    private function returnedOrder(bool $restock, bool $stockManaged = true): Article
    {
        $article = $this->shopArticle('SPR-1', 1000, $stockManaged ? [] : ['stock_managed' => false, 'cost_price_cents' => 380, 'transport_cost_cents' => 20]);
        $this->actingAs(User::factory()->admin()->create());
        if ($stockManaged) {
            $this->receive($article, '10', 400);
        }
        $customer = $this->customer();
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 3]], ['customer_id' => $customer->id, 'payment_method' => 'rekening']);
        $line = $this->lineId($order, 'SPR-1');
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $line, 'qty' => 3]], 'shipment_count' => 0])->assertCreated();
        $return = $this->postJson('/api/shop/orders/'.$order.'/returns', [
            'customer_id' => $customer->id, 'lines' => [['line_id' => $line, 'qty' => 1]], 'reason' => 'verkeerd',
        ], ShopCustomerSession::headers($this->shopHeaders(), $customer->id))->assertCreated()->json('return.id');
        self::assertIsString($return);
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/webshop/returns/'.$return.'/decision', ['approve' => true, 'lines' => [['line_id' => $line, 'qty' => 1]]])->assertOk();
        $this->postJson('/api/webshop/returns/'.$return.'/complete', ['restock' => $restock])->assertOk();

        return $article;
    }

    /**
     * An article without stock keeping (Melding: TAK-0446) has no movements: the report uses its cost price (3,80 plus 0,20
     * freight), and a return books no stock for pieces that never left it.
     */
    public function test_an_article_without_stock_keeping_counts_with_its_cost_price_and_never_comes_back_on_stock(): void
    {
        $article = $this->returnedOrder(true, false);
        $today = $this->today();

        // The same figures as an article with stock: revenue 20,00, purchase value of 2 pieces 8,00.
        $this->getJson('/api/webshop/report?from='.$today.'&to='.$today)->assertOk()
            ->assertJsonPath('totals.revenue_cents', 2000)
            ->assertJsonPath('totals.cost_cents', 800)
            ->assertJsonPath('totals.profit_cents', 1200)
            ->assertJsonPath('totals.unknown_qty', 0);
        $this->assertFalse(StockMovement::query()->where('article_id', $article->id)->exists());

        // Without a purchase price nothing is guessed.
        $article->forceFill(['cost_price_cents' => null])->save();
        $this->getJson('/api/webshop/report?from='.$today.'&to='.$today)->assertOk()
            ->assertJsonPath('totals.cost_cents', 0)
            ->assertJsonPath('totals.profit_cents', 0)
            ->assertJsonPath('totals.unknown_qty', 3);
    }

    public function test_a_return_without_restock_of_an_article_without_stock_keeping_keeps_its_cost(): void
    {
        $this->returnedOrder(false, false);
        $today = $this->today();

        $this->getJson('/api/webshop/report?from='.$today.'&to='.$today)->assertOk()
            ->assertJsonPath('totals.cost_cents', 1200)
            ->assertJsonPath('totals.profit_cents', 800);
    }

    public function test_a_return_without_restock_lowers_the_profit_by_its_revenue(): void
    {
        $this->returnedOrder(false);
        $today = $this->today();

        // 3 x 10,00 sold, 1 returned: revenue 20,00, the purchase value of 3 pieces stays (the piece is gone), profit 8,00.
        $this->getJson('/api/webshop/report?from='.$today.'&to='.$today)->assertOk()
            ->assertJsonPath('totals.revenue_cents', 2000)
            ->assertJsonPath('totals.cost_cents', 1200)
            ->assertJsonPath('totals.profit_cents', 800)
            ->assertJsonPath('totals.margin_pct', 40)
            ->assertJsonPath('totals.return_lines', 1);
    }

    public function test_a_restocked_return_gives_its_purchase_value_back(): void
    {
        $this->returnedOrder(true);
        $today = $this->today();

        // Revenue 20,00 and purchase value of 2 pieces (8,00): profit 12,00.
        $this->getJson('/api/webshop/report?from='.$today.'&to='.$today)->assertOk()
            ->assertJsonPath('totals.revenue_cents', 2000)
            ->assertJsonPath('totals.cost_cents', 800)
            ->assertJsonPath('totals.profit_cents', 1200)
            ->assertJsonPath('totals.margin_pct', 60);
    }
}
