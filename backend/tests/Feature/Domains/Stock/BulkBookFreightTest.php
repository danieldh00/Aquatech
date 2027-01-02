<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Articles\Article;
use App\Domains\Stock\CostLayers;
use App\Domains\Stock\StockLayer;
use App\Domains\Stock\StockMovement;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * "Transportkosten per eenheid" in the Excel file of "Voorraad boeken" (Melding: TAK-0679): with a receipt, and afterwards
 * on receipts that are booked already.
 */
final class BulkBookFreightTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers;

    public function test_a_receipt_takes_the_freight_of_the_file_into_the_cost_price_and_the_stock_value(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('999', 81);
        $plain = $this->article('998', 200);
        $rows = [['999', '1000', '0,81', '0,1044'], ['998', '5', '2,00', '']];

        $check = $this->send('ontvangst', $rows)->assertOk()->assertJsonPath('counts.wijzigt', 2)
            ->assertJsonPath('totals.freight_cents', 10440)->assertJsonPath('totals.value_difference_cents', 81000 + 10440 + 1000);
        $check->assertJsonFragment(['label' => 'Transportkosten per eenheid', 'from' => 'leeg', 'to' => '€ 0,1044']);
        $this->assertSame(0, StockLayer::query()->count());

        $this->send('ontvangst', $rows, true)->assertOk()->assertJsonPath('updated', 2);

        $this->assertSame([10440, CostLayers::MANUAL], $this->freightOf($article));
        $this->assertSame([null, ''], $this->freightOf($plain));
        $this->assertSame(10, $article->refresh()->transport_cost_cents);
        $this->assertSame(81, $article->cost_price_cents);
        $this->getJson('/api/stock')->assertOk()->assertJsonPath('kpis.value_cents', 92440);
    }

    public function test_the_same_file_puts_freight_on_booked_receipts_without_moving_stock_and_never_twice(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('999', 81);
        $this->send('ontvangst', [['999', '100', '0,81', '']], true)->assertOk();
        $rows = [['999', '100', '0,81', '0,10']];

        // Reading the file as a receipt again would double the stock: the check says so.
        $warning = $this->send('ontvangst', $rows)->assertOk()->json('rows.0.warnings.0');
        $this->assertIsString($warning);
        $this->assertStringContainsString('al een ontvangst van 100', $warning);
        $check = $this->send('transport', $rows)->assertOk()->assertJsonPath('counts.wijzigt', 1)->assertJsonPath('totals.value_difference_cents', 1000)->assertJsonPath('totals.freight_cents', 1000);
        $this->assertSame('leeg', $check->json('rows.0.changes.0.from'));
        $this->assertSame('€ 0,10', $check->json('rows.0.changes.0.to'));
        $this->assertSame([null, ''], $this->freightOf($article));

        $this->send('transport', $rows, true)->assertOk()->assertJsonPath('updated', 1);
        $this->send('transport', $rows, true)->assertOk()->assertJsonPath('updated', 0)->assertJsonPath('unchanged', 1);

        $this->assertSame([1000, CostLayers::MANUAL], $this->freightOf($article));
        $this->assertSame(1, StockMovement::query()->count());
        $this->getJson("/api/stock/articles/{$article->id}")->assertOk()->assertJsonPath('on_hand', '100');
        $this->assertSame([10, 81, 250], [$article->refresh()->transport_cost_cents, $article->cost_price_cents, $article->sale_price_cents]);
        $this->getJson('/api/stock')->assertOk()->assertJsonPath('kpis.value_cents', 9100);
    }

    public function test_an_article_that_was_received_twice_follows_the_booking_of_the_file(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $twice = $this->article('A', 100);
        $this->article('B', 100);
        $this->article('C', 100);
        $this->send('ontvangst', [['A', '10', '1,00', ''], ['B', '5', '1,00', '']], true, 'eerste-levering')->assertOk();
        $this->travel(1)->minutes();
        $this->send('ontvangst', [['A', '10', '1,00', ''], ['C', '7', '1,00', '']], true, 'tweede-levering')->assertOk();

        $this->send('transport', [['A', '10', '1,00', '0,20'], ['B', '5', '1,00', '0,20']], true)->assertOk()->assertJsonPath('updated', 2);
        $this->assertSame([200, null], $this->freightPerReceipt($twice));
        $this->send('transport', [['A', '10', '1,00', '0,30'], ['C', '7', '1,00', '0,30']], true)->assertOk()->assertJsonPath('updated', 2);
        $this->assertSame([200, 300], $this->freightPerReceipt($twice));

        // On its own the line fits both, so nothing is guessed; without a quantity neither.
        $this->send('transport', [['A', '10', '1,00', '0,40']])->assertOk()->assertJsonPath('counts.fout', 1);
        $this->send('transport', [['A', '', '1,00', '0,40']])->assertOk()->assertJsonPath('counts.fout', 1);
        $this->send('transport', [['B', '', '1,00', '0,40']])->assertOk()->assertJsonPath('counts.wijzigt', 1);
        $this->send('transport', [['B', '', '1,00', '0,20'], ['C', '', '1,00', '']])->assertOk()->assertJsonPath('counts.overgeslagen', 2);
    }

    public function test_a_downloaded_file_with_only_quantities_keeps_the_exact_estimate(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('999', 81);
        $this->send('ontvangst', [['999', '1000', '0,81', '0,1044']], true)->assertOk();

        $sheet = (new XlsxReader)->read((string) $this->get('/api/stock/book-sheet?articles[]='.$article->id)->assertOk()->getContent());
        $column = array_search('Transportkosten per eenheid', $sheet['headers'], true);
        $this->assertIsInt($column);
        $filled = str_replace('.', ',', (string) $sheet['rows'][0]['cells'][$column]);
        $this->assertSame('0,1044', $filled, 'not rounded to whole cents');

        $this->travel(1)->minutes();
        $check = $this->send('ontvangst', [['999', '500', '0,81', $filled]])->assertOk()->assertJsonPath('totals.freight_cents', 0)->assertJsonPath('totals.value_difference_cents', 40500 + 5220);
        $this->assertSame(['Voorraad'], $check->json('rows.0.changes.*.label'));
        $this->send('ontvangst', [['999', '500', '0,81', $filled]], true)->assertOk();
        $last = StockLayer::query()->orderByDesc('received_at')->orderByDesc('id')->firstOrFail();
        $this->assertSame([5220, CostLayers::ESTIMATED], [$last->freight_cents, $last->freight_source]);

        // An amount typed by hand that only differs after the cents still counts, and is shown.
        $typed = $this->send('ontvangst', [['999', '500', '0,81', '0,10']])->assertOk()->assertJsonPath('totals.freight_cents', 5000);
        $this->assertSame(['label' => 'Transportkosten per eenheid', 'from' => '€ 0,1044', 'to' => '€ 0,10'], $typed->json('rows.0.changes.1'));
    }

    public function test_the_same_file_as_freight_afterwards_keeps_an_estimate_of_odd_cents(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('999', 81);
        $this->send('ontvangst', [['999', '1000', '0,81', '0,1044']], true)->assertOk();
        StockLayer::query()->where('article_id', $article->id)->update(['freight_cents' => 10443]);
        $this->travel(1)->minutes();
        $this->send('ontvangst', [['999', '2000', '0,81', '0,1044']], true)->assertOk();
        $this->assertSame([10443, 20886], $this->freightPerReceipt($article));

        $this->send('transport', [['999', '2000', '0,81', '0,1044']])->assertOk()->assertJsonPath('counts.ongewijzigd', 1);
    }

    public function test_a_transport_cost_changed_by_hand_on_the_article_is_in_the_file_and_booked(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('999', 100);
        $this->send('ontvangst', [['999', '10', '1,00', '0,10']], true)->assertOk();
        $article->refresh()->forceFill(['transport_cost_cents' => 25])->save();

        $sheet = (new XlsxReader)->read((string) $this->get('/api/stock/book-sheet?articles[]='.$article->id)->assertOk()->getContent());
        $column = array_search('Transportkosten per eenheid', $sheet['headers'], true);
        $this->assertIsInt($column);
        $this->assertEquals(0.25, $sheet['rows'][0]['cells'][$column]);
        $this->travel(1)->minutes();
        $this->send('ontvangst', [['999', '20', '1,00', '0,25']], true)->assertOk();
        $this->assertSame([100, 500], $this->freightPerReceipt($article));
    }

    public function test_half_a_cent_is_rounded_up(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->article('999', 81);
        $this->send('ontvangst', [['999', '150', '0,81', '0,0029']])->assertOk()->assertJsonPath('totals.freight_cents', 44);
    }

    public function test_a_freight_invoice_stays_and_a_later_one_replaces_the_amount_of_the_file(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('999', 100);
        $rows = [['999', '10', '1,00', '0,50']];
        $this->send('ontvangst', $rows, true)->assertOk();
        $this->assertSame([500, CostLayers::MANUAL], $this->freightOf($article));

        $layer = StockLayer::query()->value('id');
        $this->postJson('/api/stock/freight/invoices', ['amount_cents' => 300, 'carrier' => 'Vervoerder', 'invoice_number' => 'V1', 'invoice_date' => now()->toDateString(), 'layer_ids' => [$layer]])->assertCreated();
        $this->assertSame([300, CostLayers::INVOICE], $this->freightOf($article));

        $this->send('transport', $rows, true)->assertOk()->assertJsonPath('updated', 0)->assertJsonPath('unchanged', 1);
        $this->assertSame([300, CostLayers::INVOICE], $this->freightOf($article));
    }

    public function test_what_cannot_be_right_is_an_error_and_nothing_is_written(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('999', 100);
        $this->article('998', 100);
        $this->send('ontvangst', [['999', '10', '1,00', 'veel']])->assertOk()->assertJsonPath('counts.fout', 1);
        $this->send('ontvangst', [['999', '10', '1,00', '-1']])->assertOk()->assertJsonPath('counts.fout', 1);
        $this->send('ontvangst', [['999', '10', '1,00', '999999999']])->assertOk()->assertJsonPath('counts.fout', 1);
        $this->send('ontvangst', [['999', '10', '1,00', '']], true)->assertOk();

        $this->send('transport', [['999', '11', '1,00', '0,10'], ['998', '10', '1,00', '0,10'], ['999', '10', '1,00', '0,10']])
            ->assertOk()->assertJsonPath('counts.fout', 3);
        $this->send('transport', [['999', '11', '1,00', '0,10']], true)->assertConflict();
        $this->assertSame([null, ''], $this->freightOf($article));
    }

    public function test_adding_freight_needs_the_right_for_corrections_and_for_purchase_prices(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $this->send('transport', [['999', '1', '', '1']])->assertForbidden();
    }

    /**
     * @param  list<list<string>>  $rows  code, quantity, purchase price, freight per unit
     * @return TestResponse<Response>
     */
    private function send(string $kind, array $rows, bool $apply = false, ?string $batch = null): TestResponse
    {
        $bytes = (new XlsxWriter)->build([['name' => 'Voorraad boeken', 'header' => ['Artikelcode', 'Aantal', 'Inkoopprijs', 'Transportkosten per eenheid', 'Kostprijs (alleen info)', 'Waarde (alleen info)'],
            'rows' => array_map(static fn (array $row): array => [...$row, '99', '99'], $rows)]]);

        return $this->post('/api/stock/bulk-book', ['kind' => $kind, 'file' => UploadedFile::fake()->createWithContent('boeken.xlsx', $bytes), ...($apply ? ['apply' => '1'] : []), ...($batch === null ? [] : ['batch' => $batch])], ['Accept' => 'application/json']);
    }

    /**
     * @return array{int|null, string}
     */
    private function freightOf(Article $article): array
    {
        $layer = StockLayer::query()->where('article_id', $article->id)->firstOrFail();

        return [$layer->freight_cents, $layer->freight_source];
    }

    /**
     * @return list<int|null>
     */
    private function freightPerReceipt(Article $article): array
    {
        return array_values(StockLayer::query()->where('article_id', $article->id)->orderBy('received_at')->get()->map(static fn (StockLayer $layer): ?int => $layer->freight_cents)->all());
    }
}
