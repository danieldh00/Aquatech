<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Audit\AuditEntry;
use App\Domains\Stock\CountSheet;
use App\Domains\Stock\StockLayer;
use App\Domains\Stock\StockMovement;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Support\ExcelSaved;
use Tests\TestCase;

final class CountImportTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers;

    public function test_rows_are_validated(): void
    {
        $this->actingAs(User::factory()->staff()->create());

        $this->postJson('/api/stock/count-import', [])->assertUnprocessable()->assertJsonValidationErrors('rows');
        $this->postJson('/api/stock/count-import', ['rows' => 'geen lijst'])->assertUnprocessable()->assertJsonValidationErrors('rows');
    }

    public function test_preview_books_nothing_and_reports_per_article(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $this->article('A.1');
        $this->article('B.1');

        $this->postJson('/api/stock/count-import', ['rows' => [
            ['code' => 'a.1', 'counted' => '4', 'cost_price' => '1,25'],
            ['code' => 'B.1', 'counted' => 'veel'],
            ['code' => 'ONBEKEND', 'counted' => '1'],
        ]])->assertOk()
            ->assertJsonPath('counts.wijzigt', 1)->assertJsonPath('counts.fout', 2)
            ->assertJsonPath('rows.0.code', 'A.1')->assertJsonPath('rows.0.status', 'wijzigt');
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_apply_refuses_errors_unless_skipped_and_books_the_good_articles(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $first = $this->article('A.1', 100);
        $this->article('B.1');
        $rows = [
            ['code' => 'A.1', 'counted' => '4', 'cost_price' => '1,25'],
            ['code' => 'B.1', 'counted' => '-1'],
        ];

        $this->postJson('/api/stock/count-import', ['rows' => $rows, 'apply' => true])->assertStatus(409)->assertJsonPath('code', 'has_errors');
        $this->assertSame(0, StockMovement::query()->count());

        $this->postJson('/api/stock/count-import', ['rows' => $rows, 'apply' => true, 'skip_errors' => true])
            ->assertOk()->assertJsonPath('updated', 1)->assertJsonPath('skipped', 1);
        $this->getJson("/api/stock/articles/{$first->id}")->assertOk()->assertJsonPath('on_hand', '4')->assertJsonPath('value_cents', 500);
        $this->assertSame(125, $first->refresh()->cost_price_cents);
        $this->assertTrue(AuditEntry::query()->where('event', 'stock.count_import')->where('user_id', $user->id)->exists());
    }

    public function test_several_lines_of_one_article_replace_the_layers(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        // Another price than any line, so the price of the last line is seen to arrive.
        $article = $this->article('A.1', 300);
        $this->receive($article, '1');

        $this->postJson('/api/stock/count-import', ['rows' => [
            ['code' => 'A.1', 'counted' => '2', 'cost_price' => '2,00', 'date' => '01-03-2026'],
            ['code' => 'A.1', 'counted' => '3', 'cost_price' => '1,00', 'date' => '2026-01-15'],
        ], 'apply' => true])->assertOk()->assertJsonPath('updated', 1);

        $this->getJson("/api/stock/articles/{$article->id}")->assertOk()->assertJsonPath('on_hand', '5')->assertJsonPath('value_cents', 700)
            ->assertJsonPath('layers.0.unit_cost_cents', 100)->assertJsonPath('layers.1.unit_cost_cents', 200);
        $this->assertSame(2, StockLayer::query()->where('article_id', $article->id)->where('remaining', '>', 0)->count());
        $this->assertSame(100, $article->refresh()->cost_price_cents);
    }

    public function test_a_code_and_an_old_number_of_one_article_are_one_article(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article('A.1', 100);
        $article->aliases()->create(['alias' => 'OUD-1', 'kind' => 'oud']);

        $this->postJson('/api/stock/count-import', ['rows' => [
            ['code' => 'A.1', 'counted' => '2'],
            ['code' => 'oud-1', 'counted' => '3'],
        ]])->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.code', 'A.1');

        $this->postJson('/api/stock/count-import', ['rows' => [
            ['code' => 'A.1', 'counted' => '2'],
            ['code' => 'oud-1', 'counted' => '3'],
        ], 'apply' => true])->assertOk()->assertJsonPath('updated', 1);

        $this->assertSame(1, StockMovement::query()->where('article_id', $article->id)->count());
        $this->getJson("/api/stock/articles/{$article->id}")->assertOk()->assertJsonPath('on_hand', '5');
    }

    public function test_a_price_with_a_point_and_three_digits_gets_a_warning(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->article('A.1');

        $this->postJson('/api/stock/count-import', ['rows' => [
            ['code' => 'A.1', 'counted' => '1', 'cost_price' => '1.234'],
        ]])->assertOk()->assertJsonPath('rows.0.status', 'wijzigt')->assertJsonCount(1, 'rows.0.warnings');
    }

    public function test_xlsx_file_is_checked_and_booked(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('A.1');
        $this->article('B.1');

        $file = $this->sheet([['A.1', 'Artikel', '4', '1,25', '46000'], ['B.1', 'Artikel', '', '', '']]);
        $this->post('/api/stock/count-import', ['file' => $file], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('counts.wijzigt', 1)->assertJsonPath('counts.overgeslagen', 1)->assertJsonPath('rows.0.code', 'A.1');
        $this->assertSame(0, StockMovement::query()->count());

        $this->post('/api/stock/count-import', ['file' => $this->sheet([['A.1', 'Artikel', '4', '1,25', '46000']]), 'apply' => '1'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('updated', 1);
        $this->assertSame(1, StockMovement::query()->where('article_id', $article->id)->count());
    }

    public function test_xlsx_without_the_columns_or_not_an_xlsx_is_422(): void
    {
        $this->actingAs(User::factory()->staff()->create());

        $other = (new XlsxWriter)->build([['name' => 'Blad', 'header' => ['Naam'], 'rows' => [['x']]]]);
        $this->post('/api/stock/count-import', ['file' => UploadedFile::fake()->createWithContent('a.xlsx', $other)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->post('/api/stock/count-import', ['file' => UploadedFile::fake()->createWithContent('a.xlsx', 'geen zip')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_excel_date_serial_becomes_a_date(): void
    {
        $bytes = (new XlsxWriter)->build([['name' => 'V', 'header' => ['Artikelcode', 'Geteld aantal', 'Inkoopdatum'], 'rows' => [['A.1', '2', '46000'], ['A.2', '3', '12-03-2026']]]]);

        $rows = app(CountSheet::class)->rows($bytes);

        $this->assertSame('2025-12-09', $rows[0]['date']);
        $this->assertSame('12-03-2026', $rows[1]['date']);
    }

    /**
     * @param  list<list<string>>  $rows  Artikelcode, Omschrijving, Geteld aantal, Inkoopprijs, Inkoopdatum
     */
    private function sheet(array $rows): UploadedFile
    {
        $bytes = (new XlsxWriter)->build([['name' => 'Voorraad', 'header' => ['Artikelcode', 'Omschrijving', 'Geteld aantal', 'Inkoopprijs', 'Inkoopdatum'], 'rows' => $rows]]);

        return UploadedFile::fake()->createWithContent('telling.xlsx', $bytes);
    }

    public function test_the_preview_gives_the_value_difference_and_an_error_file(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $first = $this->article('A.1', 100);
        $this->receive($first, '10');
        $this->article('B.1', null);
        $rows = [
            ['code' => 'A.1', 'counted' => '8', 'cost_price' => '', 'date' => '', 'note' => ''],
            ['code' => 'B.1', 'counted' => '3', 'cost_price' => '', 'date' => '', 'note' => ''],
            ['code' => 'ONBEKEND', 'counted' => '1', 'cost_price' => '', 'date' => '', 'note' => ''],
        ];

        $this->postJson('/api/stock/count-import', ['rows' => $rows])->assertOk()
            ->assertJsonPath('rows.0.value_difference_cents', -200)
            ->assertJsonPath('rows.1.value_difference_cents', null)
            ->assertJsonPath('totals.value_difference_cents', -200)
            ->assertJsonPath('totals.without_price', 1);

        $file = $this->post('/api/stock/count-import', ['rows' => $rows, 'errors_file' => true], ['Accept' => 'application/json'])->assertOk();
        $table = (new XlsxReader)->read((string) $file->getContent());
        $this->assertSame(['Regel', 'Artikelcode', 'Naam', 'Fout'], $table['headers']);
        $this->assertCount(1, $table['rows']);
        $this->assertSame('ONBEKEND', $table['rows'][0]['cells'][1]);
    }

    public function test_the_unit_price_heading_of_the_voorraad_export_is_read_as_the_purchase_price(): void
    {
        $bytes = (new XlsxWriter)->build([['name' => 'Telling', 'header' => ['Artikelcode', 'Geteld aantal', 'Inkoopprijs per eenheid (excl. btw)'], 'rows' => [['A.1', '4', '1,25']]]]);

        $this->assertSame('1,25', app(CountSheet::class)->rows($bytes)[0]['cost_price']);
    }

    public function test_numbers_saved_again_by_excel_are_rounded(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->article('A.1', 100);

        $bytes = ExcelSaved::again((new XlsxWriter)->build([['name' => 'V', 'header' => ['Artikelcode', 'Geteld aantal', 'Inkoopprijs'], 'rows' => [['A.1', 2.3, 1.12]]]]));

        $this->post('/api/stock/count-import', ['file' => UploadedFile::fake()->createWithContent('telling.xlsx', $bytes)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('counts.fout', 0)->assertJsonPath('rows.0.changes.0.to', '2.3 (verschil +2.3)');
    }

    public function test_a_sheet_of_more_than_a_thousand_articles_is_read(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->article('A.1', 100);
        $rows = array_fill(0, 1500, ['A.1', 'Artikel', '', '', '']);

        $this->post('/api/stock/count-import', ['file' => $this->sheet($rows)], ['Accept' => 'application/json'])->assertOk();
        $this->post('/api/stock/bulk-book', ['kind' => 'telling', 'file' => $this->sheet($rows)], ['Accept' => 'application/json'])->assertOk();
        $this->post('/api/stock/count-import', ['file' => $this->sheet(array_fill(0, 5001, ['A.1', 'Artikel', '', '', '']))], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_the_outcome_of_a_formula_is_rounded(): void
    {
        $bytes = (new XlsxWriter)->build([['name' => 'V', 'header' => ['Artikelcode', 'Geteld aantal', 'Inkoopprijs'], 'rows' => [['A.1', 2, 10 / 3]]]]);

        $this->assertSame('3.3333', app(CountSheet::class)->rows($bytes)[0]['cost_price']);
    }

    public function test_a_count_of_an_article_that_was_booked_since_the_list_was_made_gets_a_warning(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $moved = $this->article('A.1', 100);
        $this->receive($moved, '2');
        $quiet = $this->article('B.1', 100);
        $this->receive($quiet, '5');
        $bytes = (new XlsxWriter)->build([['name' => 'Telling', 'header' => ['Code', 'Voorraad nu', 'Geteld aantal'], 'rows' => [['A.1', 5, 5], ['B.1', 5, 4]]]]);

        $this->post('/api/stock/count-import', ['file' => UploadedFile::fake()->createWithContent('telling.xlsx', $bytes)], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('rows.0.status', 'wijzigt')->assertJsonPath('rows.0.warnings.0', 'De voorraad was 5 toen de lijst werd gemaakt en is nu 2. Er is dus geboekt na het maken van de lijst: controleer of het getelde aantal nog klopt.')
            ->assertJsonPath('rows.1.status', 'wijzigt')->assertJsonPath('rows.1.warnings', []);
        $this->postJson('/api/stock/count-import', ['rows' => [['code' => 'A.1', 'counted' => '2', 'expected' => '5']]])->assertOk()->assertJsonPath('rows.0.warnings', []);
        $this->postJson('/api/stock/count-import', ['rows' => [['code' => 'A.1', 'counted' => '1', 'expected' => 5]]])->assertOk()->assertJsonCount(1, 'rows.0.warnings');
    }
}
