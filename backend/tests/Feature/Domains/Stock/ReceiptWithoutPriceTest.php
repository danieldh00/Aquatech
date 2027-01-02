<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Articles\ArticleSupplier;
use App\Domains\Stock\StockMovement;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Support\WorkbookText;
use Tests\TestCase;

/**
 * One picker who also books receipts (Melding: TAK-0350): the goods come in at the current purchase price, which that
 * person neither sees nor sends. Every other picker cannot book at all.
 */
final class ReceiptWithoutPriceTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers;

    private const array JSON = ['Accept' => 'application/json'];

    public function test_a_receipt_goes_in_at_the_current_purchase_price_and_shows_no_price(): void
    {
        $article = $this->article('A.1', 210);
        $this->receiver();

        // A price that is sent along anyway does nothing.
        $response = $this->postJson("/api/stock/articles/{$article->id}/movements", ['kind' => 'ontvangst', 'quantity' => '4', 'unit_cost_cents' => 1])->assertCreated();
        $this->assertStringNotContainsString('cost', (string) $response->getContent());
        $this->postJson('/api/stock/bulk-book', ['kind' => 'ontvangst', 'rows' => [['code' => 'A.1', 'quantity' => '3', 'cost_price' => '0,01']], 'apply' => true])->assertOk()->assertJsonPath('updated', 1);

        $this->assertSame([210, 210], DB::table('stock_layers')->where('article_id', $article->id)->pluck('unit_cost_cents')->all());
        $this->assertSame(210, $article->refresh()->cost_price_cents);
        foreach (['/api/stock', "/api/stock/articles/{$article->id}", '/api/stock/book-lines?articles[]='.$article->id, '/api/stock/movements'] as $uri) {
            $this->assertDoesNotMatchRegularExpression('/cost|landed|value_cents|price/', (string) $this->getJson($uri)->assertOk()->getContent(), $uri);
        }
    }

    public function test_a_picker_without_the_extra_right_cannot_book(): void
    {
        $article = $this->article('A.1', 210);
        $this->actingAs(User::factory()->withRole('picker')->create());

        $this->postJson("/api/stock/articles/{$article->id}/movements", ['kind' => 'ontvangst', 'quantity' => '4'])->assertForbidden();
        $this->postJson('/api/stock/bulk-book', ['kind' => 'ontvangst', 'rows' => [['code' => 'A.1', 'quantity' => '3']], 'apply' => true])->assertForbidden();
        $this->getJson('/api/orderpick/receipts')->assertForbidden();
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_correcting_and_counting_take_the_extra_action(): void
    {
        $article = $this->article('A.1', 210);
        $this->receiver();
        foreach (['correctie', 'telling'] as $kind) {
            $this->postJson("/api/stock/articles/{$article->id}/movements", ['kind' => $kind, 'quantity' => '4', 'note' => 'Geteld'])->assertForbidden();
        }
        $this->postJson('/api/stock/bulk-book', ['kind' => 'telling', 'rows' => [['code' => 'A.1', 'quantity' => '3']]])->assertForbidden();
        $this->postJson('/api/stock/count-import', ['rows' => [['code' => 'A.1', 'quantity' => '3']]])->assertForbidden();

        $this->actingAs(User::factory()->withRights('voorraad.correctie')->create());
        $layers = $this->postJson('/api/stock/count-import', ['rows' => [['code' => 'A.1', 'counted' => '3'], ['code' => 'A.1', 'counted' => '2']]])->assertOk();
        $this->assertStringNotContainsString('2,10', (string) $layers->getContent());
        $this->postJson('/api/stock/count-import', ['rows' => [['code' => 'A.1', 'counted' => '3', 'cost_price' => '0,01']], 'apply' => true])->assertOk();
        $this->assertSame([210], DB::table('stock_layers')->where('article_id', $article->id)->pluck('unit_cost_cents')->all());
    }

    public function test_the_files_have_no_columns_with_money_and_a_file_with_them_is_refused(): void
    {
        $this->article('A.1', 210);
        $this->actingAs(User::factory()->staff()->create());

        foreach (['/api/stock/book-sheet', '/api/stock/count-sheet', '/api/stock/export', '/api/stock/movements/export', '/api/articles/export'] as $uri) {
            $texts = WorkbookText::header((string) $this->get($uri)->assertOk()->getContent());
            $this->assertNotSame([], $texts, $uri);
            $this->assertSame([], array_values((array) preg_grep('/prijs|kosten|waarde|marge|factor|korting/i', $texts)), $uri);
        }
        // The own file reads back in.
        $own = (string) $this->get('/api/stock/book-sheet')->assertOk()->getContent();
        $this->post('/api/stock/bulk-book', ['kind' => 'ontvangst', 'file' => UploadedFile::fake()->createWithContent('a.xlsx', $own)], self::JSON)->assertOk();

        $priced = (new XlsxWriter)->build([['name' => 'Blad', 'header' => ['Artikelcode', 'Aantal', 'Inkoopprijs', 'Datum'], 'rows' => [['A.1', '5', '1,00', '']]]]);
        foreach (['/api/stock/bulk-book' => ['kind' => 'ontvangst'], '/api/stock/count-import' => [], '/api/articles/import' => []] as $uri => $fields) {
            $answer = (string) $this->post($uri, [...$fields, 'apply' => '1', 'file' => UploadedFile::fake()->createWithContent('a.xlsx', $priced)], self::JSON)->assertUnprocessable()->getContent();
            $this->assertStringContainsString('Dit bestand heeft kolommen met prijzen of waarden: Inkoopprijs.', $answer, $uri);
        }
        $this->assertSame(0, StockMovement::query()->count());

        $this->actingAs(User::factory()->admin()->create());
        $this->post('/api/stock/bulk-book', ['kind' => 'ontvangst', 'file' => UploadedFile::fake()->createWithContent('a.xlsx', $priced)], self::JSON)->assertOk();
    }

    public function test_the_article_import_refuses_every_heading_it_reads_as_a_price(): void
    {
        $article = $this->article('A.1', 210);
        $before = DB::table('articles')->where('id', $article->id)->first();
        $this->actingAs(User::factory()->staff()->create());

        foreach (['Transport' => '9,99', 'Modus' => 'factor', 'Kostpr.ijs' => '9,99', 'Verkooppr ijs' => '9,99', 'Fac tor' => '3'] as $heading => $value) {
            $file = (new XlsxWriter)->build([['name' => 'Blad', 'header' => ['Code', $heading], 'rows' => [['A.1', $value]]]]);
            $answer = (string) $this->post('/api/articles/import', ['apply' => '1', 'file' => UploadedFile::fake()->createWithContent('a.xlsx', $file)], self::JSON)->assertUnprocessable()->getContent();
            $this->assertStringContainsString($heading, $answer);
        }
        $this->assertEquals($before, DB::table('articles')->where('id', $article->id)->first());
    }

    public function test_the_file_of_a_receipt_does_not_change_the_supplier_line(): void
    {
        $article = $this->article('A.1', 210);
        $supplier = new Supplier;
        $supplier->forceFill(['name' => 'Bosta'])->save();
        $link = new ArticleSupplier;
        $link->forceFill(['article_id' => $article->id, 'supplier_id' => $supplier->id, 'supplier_sku' => 'OUD', 'order_qty' => 5, 'preferred' => true])->save();
        $file = (new XlsxWriter)->build([['name' => 'Blad', 'header' => ['Artikelcode', 'Aantal', 'Leverancierscode', 'Bestellen per', 'Leverancier'], 'rows' => [['A.1', '2', 'NIEUW', '99', 'Bosta']]]]);
        $book = fn () => $this->post('/api/stock/bulk-book', ['kind' => 'ontvangst', 'apply' => '1', 'file' => UploadedFile::fake()->createWithContent('a.xlsx', $file)], self::JSON)->assertOk()->assertJsonPath('updated', 1);

        $this->receiver();
        $book();
        $this->assertSame('OUD', $link->refresh()->supplier_sku);
        $this->assertEquals(5, $link->order_qty);

        $this->actingAs(User::factory()->admin()->create());
        $book();
        $this->assertSame('NIEUW', $link->refresh()->supplier_sku);
    }

    private function receiver(): void
    {
        $this->actingAs(User::factory()->withRole('picker')->withRightChanges(['voorraad.bewerken'])->create());
    }
}
