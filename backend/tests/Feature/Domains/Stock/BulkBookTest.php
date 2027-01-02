<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\Category;
use App\Domains\Audit\AuditEntry;
use App\Domains\Stock\StockLevel;
use App\Domains\Stock\StockMovement;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * "Voorraad boeken" (Melding: TAK-0322): many articles at once from the page and from the filled-in Excel file.
 */
final class BulkBookTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers;

    public function test_guest_and_wrong_role_are_refused(): void
    {
        $this->getJson('/api/stock/book-lines')->assertUnauthorized();
        $this->getJson('/api/stock/book-sheet')->assertUnauthorized();
        $this->postJson('/api/stock/bulk-book', [])->assertUnauthorized();

        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson('/api/stock/book-lines')->assertForbidden();
        $this->postJson('/api/stock/bulk-book', [])->assertForbidden();
    }

    public function test_the_filter_is_validated_and_empty_gives_no_lines(): void
    {
        $this->actingAs(User::factory()->staff()->create());

        $this->getJson('/api/stock/book-lines')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/stock/book-lines?categories[]=geen-uuid')->assertUnprocessable()->assertJsonValidationErrors('categories.0');
        $this->getJson('/api/stock/book-lines?categories[]='.Str::uuid7())->assertUnprocessable()->assertJsonValidationErrors('categories');
        $this->getJson('/api/stock/book-lines?supplier='.Str::uuid7())->assertUnprocessable()->assertJsonValidationErrors('supplier');
        $this->getJson('/api/stock/book-lines?articles[]='.Str::uuid7())->assertUnprocessable()->assertJsonValidationErrors('articles');
    }

    public function test_lines_of_a_category_with_its_subcategories_and_of_selected_articles(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        [$top, $child, $other] = $this->categories();
        $a = $this->article('A.1', 250, ['category_id' => $child->id, 'transport_cost_cents' => 30]);
        $this->article('B.1', 100, ['category_id' => $other->id]);
        $this->article('C.1', 100, ['category_id' => $top->id, 'archived_at' => now()]);
        $this->receive($a, '5');

        $lines = $this->getJson('/api/stock/book-lines?categories[]='.$top->id)->assertOk()->assertJsonCount(1, 'data');
        $lines->assertJsonPath('data.0.code', 'A.1')->assertJsonPath('data.0.on_hand', '5')->assertJsonPath('data.0.landed_cents', 280);

        $this->getJson('/api/stock/book-lines?articles[]='.$a->id)->assertOk()->assertJsonCount(1, 'data');
    }

    /** Melding: TAK-0675: the page and its Excel file gave only the sub-articles that carry the category themselves. */
    public function test_a_category_holds_the_sub_articles_without_a_category_of_their_own(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        [$top, $child, $other] = $this->categories();
        $group = $this->article('106', null, ['is_group' => true, 'category_id' => $child->id]);
        $this->article('106.1', 100, ['group_id' => $group->id]);
        $this->article('106.2', 100, ['group_id' => $group->id, 'category_id' => $other->id]);
        $this->article('107.1', 100);

        $this->assertSame(['106.1'], $this->getJson('/api/stock/book-lines?categories[]='.$child->id)->assertOk()->json('data.*.code'));
        $this->assertSame(['106.1'], $this->getJson('/api/stock/book-lines?categories[]='.$top->id)->assertOk()->json('data.*.code'));
        $this->assertSame(['106.2'], $this->getJson('/api/stock/book-lines?categories[]='.$other->id)->assertOk()->json('data.*.code'));
        $sheet = (new XlsxReader)->read((string) $this->get('/api/stock/book-sheet?categories[]='.$child->id)->assertOk()->getContent());
        $this->assertSame(['106.1'], array_map(static fn (array $row): string => $row['cells'][0], $sheet['rows']));
    }

    public function test_a_receipt_books_one_movement_per_article_at_the_entered_price(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $first = $this->article('14-1', 100);
        $second = $this->article('14-2', 100);
        $this->article('14-3', 100);
        $rows = [
            ['code' => '14-1', 'quantity' => '50', 'cost_price' => '1,12'],
            ['code' => '14-2', 'quantity' => '40', 'cost_price' => '1,18'],
            ['code' => '14-3', 'quantity' => '', 'cost_price' => '1,00'],
        ];

        $this->postJson('/api/stock/bulk-book', ['kind' => 'ontvangst', 'rows' => $rows])->assertOk()
            ->assertJsonPath('counts.wijzigt', 2)->assertJsonPath('counts.overgeslagen', 1)->assertJsonPath('totals.value_difference_cents', 5600 + 4720);
        $this->assertSame(0, StockMovement::query()->count());

        $this->postJson('/api/stock/bulk-book', ['kind' => 'ontvangst', 'note' => 'pakbon 12', 'rows' => $rows, 'apply' => true])->assertOk()->assertJsonPath('updated', 2);

        $this->getJson("/api/stock/articles/{$first->id}")->assertOk()->assertJsonPath('on_hand', '50')->assertJsonPath('value_cents', 5600);
        $this->assertSame(112, $first->refresh()->cost_price_cents);
        $this->assertSame(118, $second->refresh()->cost_price_cents);
        $movement = StockMovement::query()->where('article_id', $first->id)->firstOrFail();
        $this->assertSame('ontvangst', $movement->kind);
        $this->assertSame('pakbon 12', $movement->note);
        $this->assertSame(2, StockMovement::query()->count());
        $this->assertTrue(AuditEntry::query()->where('event', 'stock.bulk_booked')->where('user_id', $user->id)->exists());
    }

    /** Melding: TAK-0333. The same batch key again (after a broken request) books each article once. */
    public function test_the_same_batch_key_books_each_article_once(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $first = $this->article('14-1', 100);
        $second = $this->article('14-2', 100);
        $batch = (string) Str::uuid7();
        $one = ['code' => '14-1', 'quantity' => '5', 'cost_price' => ''];
        $two = ['code' => '14-2', 'quantity' => '3', 'cost_price' => ''];

        // The first request broke after article one.
        $this->postJson('/api/stock/bulk-book', ['kind' => 'ontvangst', 'rows' => [$one], 'apply' => true, 'batch' => $batch])->assertOk()
            ->assertJsonPath('updated', 1)->assertJsonPath('booked.0.code', '14-1')->assertJsonCount(0, 'already_booked');

        // The user sends the whole list again.
        $this->postJson('/api/stock/bulk-book', ['kind' => 'ontvangst', 'rows' => [$one, $two], 'apply' => true, 'batch' => $batch])->assertOk()
            ->assertJsonPath('updated', 1)->assertJsonPath('booked.0.code', '14-2')->assertJsonPath('already_booked.0.code', '14-1');
        $this->postJson('/api/stock/bulk-book', ['kind' => 'ontvangst', 'rows' => [$one, $two], 'apply' => true, 'batch' => $batch])->assertOk()
            ->assertJsonPath('updated', 0)->assertJsonCount(2, 'already_booked');

        $this->assertSame(5.0, $this->onHand($first->id));
        $this->assertSame(3.0, $this->onHand($second->id));
        $this->assertSame('bulk-boeken:'.$batch, StockMovement::query()->where('article_id', $first->id)->value('source'));

        // Another key is a new booking.
        $this->postJson('/api/stock/bulk-book', ['kind' => 'ontvangst', 'rows' => [$one], 'apply' => true, 'batch' => (string) Str::uuid7()])->assertOk()->assertJsonPath('updated', 1);
        $this->assertSame(10.0, $this->onHand($first->id));
        $this->postJson('/api/stock/bulk-book', ['kind' => 'ontvangst', 'rows' => [$one], 'apply' => true, 'batch' => 'x y'])->assertUnprocessable()->assertJsonValidationErrors('batch');
    }

    /** Melding: TAK-0689. A line that only changes other fields is booked, but there is no receipt to keep files with. */
    public function test_the_answer_counts_only_receipts_that_were_really_booked(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->article('A.1', 100);
        $this->article('B.1', 100);
        $batch = (string) Str::uuid7();
        $book = fn (UploadedFile $file) => $this->post('/api/stock/bulk-book', ['kind' => 'ontvangst', 'file' => $file, 'apply' => '1', 'batch' => $batch], ['Accept' => 'application/json'])->assertOk();

        $book($this->sheet([['A.1', '', '', '', '5', '', '', '']]))->assertJsonPath('updated', 1)->assertJsonPath('receipts', 0);

        $mixed = [['A.1', '', '', '', '6', '', '', ''], ['B.1', '3', '', '', '', '', '', '']];
        $book($this->sheet($mixed))->assertJsonPath('updated', 2)->assertJsonPath('receipts', 1);
        // Sent again after a lost answer: the receipt is there, so its files can still be kept.
        $book($this->sheet([['B.1', '3', '', '', '', '', '', '']]))->assertJsonPath('updated', 0)->assertJsonPath('receipts', 1);
    }

    private function onHand(string $articleId): float
    {
        $onHand = StockLevel::query()->where('article_id', $articleId)->value('on_hand');

        return is_numeric($onHand) ? (float) $onHand : 0.0;
    }

    public function test_a_write_off_needs_a_reason_and_takes_stock_away_fifo(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('A.1', 100);
        $this->receive($article, '10', 100);
        $rows = [['code' => 'A.1', 'quantity' => '4', 'cost_price' => '9,99']];

        $this->postJson('/api/stock/bulk-book', ['kind' => 'afboeken', 'rows' => $rows])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson('/api/stock/bulk-book', ['kind' => 'afboeken', 'reason' => 'breuk/verlies', 'note' => 'val', 'rows' => $rows, 'apply' => true])->assertOk()->assertJsonPath('updated', 1);

        $this->getJson("/api/stock/articles/{$article->id}")->assertOk()->assertJsonPath('on_hand', '6')->assertJsonPath('value_cents', 600);
        $this->assertSame(100, $article->refresh()->cost_price_cents);
        $movement = StockMovement::query()->where('kind', 'correctie')->firstOrFail();
        $this->assertSame('-4', rtrim(rtrim((string) $movement->quantity, '0'), '.'));
        $this->assertSame('Afboeken: breuk/verlies — val', $movement->note);
    }

    public function test_a_count_sets_the_stock_to_the_counted_quantity(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article('A.1', 100);
        $this->receive($article, '10');

        $this->postJson('/api/stock/bulk-book', ['kind' => 'telling', 'rows' => [['code' => 'A.1', 'quantity' => '7']], 'apply' => true])->assertOk()->assertJsonPath('updated', 1);
        $this->getJson("/api/stock/articles/{$article->id}")->assertOk()->assertJsonPath('on_hand', '7');

        $this->postJson('/api/stock/bulk-book', ['kind' => 'telling', 'rows' => [['code' => 'A.1', 'quantity' => '7']]])->assertOk()->assertJsonPath('counts.ongewijzigd', 1);
    }

    public function test_a_count_uses_the_stock_at_booking_time_not_at_the_check(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article('A.1', 100);
        $this->receive($article, '10');
        $plan = $this->postJson('/api/stock/bulk-book', ['kind' => 'telling', 'rows' => [['code' => 'A.1', 'quantity' => '7']]])->assertOk();
        $plan->assertJsonPath('counts.wijzigt', 1);

        $this->receive($article, '5');
        $this->postJson('/api/stock/bulk-book', ['kind' => 'telling', 'rows' => [['code' => 'A.1', 'quantity' => '7']], 'apply' => true])->assertOk();

        $this->getJson("/api/stock/articles/{$article->id}")->assertOk()->assertJsonPath('on_hand', '7');
    }

    public function test_errors_are_reported_per_article_and_block_unless_skipped(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $good = $this->article('A.1');
        $this->article('B.1');
        $rows = [
            ['code' => 'A.1', 'quantity' => '2'],
            ['code' => 'B.1', 'quantity' => 'veel'],
            ['code' => 'ONBEKEND', 'quantity' => '1'],
            ['code' => 'a.1', 'quantity' => '3'],
        ];

        $this->postJson('/api/stock/bulk-book', ['kind' => 'ontvangst', 'rows' => $rows])->assertOk()
            ->assertJsonPath('counts.wijzigt', 1)->assertJsonPath('counts.fout', 3);
        $this->postJson('/api/stock/bulk-book', ['kind' => 'ontvangst', 'rows' => $rows, 'apply' => true])->assertStatus(409)->assertJsonPath('code', 'has_errors');
        $this->assertSame(0, StockMovement::query()->count());

        $this->postJson('/api/stock/bulk-book', ['kind' => 'ontvangst', 'rows' => $rows, 'apply' => true, 'skip_errors' => true])->assertOk()->assertJsonPath('updated', 1);
        $this->getJson("/api/stock/articles/{$good->id}")->assertOk()->assertJsonPath('on_hand', '2');
    }

    public function test_an_article_group_and_a_negative_quantity_are_refused(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $this->article('G.1', null, ['is_group' => true]);
        $this->article('A.1');

        $this->postJson('/api/stock/bulk-book', ['kind' => 'ontvangst', 'rows' => [['code' => 'G.1', 'quantity' => '1'], ['code' => 'A.1', 'quantity' => '-2']]])->assertOk()
            ->assertJsonPath('counts.fout', 2);
    }

    public function test_the_excel_download_lists_the_articles_and_reads_back_in_unchanged(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        [, $child] = $this->categories();
        $article = $this->article('A.1', 250, ['category_id' => $child->id, 'transport_cost_cents' => 30]);
        $this->article('B.1', 100);
        $this->receive($article, '4');
        $this->link($article, 'Bosta', 'FAB-1', 10);

        $response = $this->get('/api/stock/book-sheet?categories[]='.$child->id)->assertOk();
        $table = (new XlsxReader)->read((string) $response->getContent());
        $this->assertSame(['Artikelcode', 'Omschrijving', 'Eenheid', 'Op voorraad (alleen info)', 'Aantal', 'Inkoopprijs', 'Transportkosten per eenheid', 'Kostprijs (alleen info)', 'Waarde (alleen info)', 'Leverancierscode', 'Minimum voorraad', 'Maximum voorraad', 'Bestellen per', 'Leverancier', 'Hoofdproduct'], $table['headers']);
        $this->assertCount(1, $table['rows']);
        $cells = $table['rows'][0]['cells'];
        $this->assertSame('A.1', $cells[0]);
        $this->assertSame('FAB-1', $cells[9]);
        $this->assertSame('Bosta', $cells[13]);
        $this->assertSame('', $cells[14] ?? '');

        $this->post('/api/stock/bulk-book', ['kind' => 'ontvangst', 'file' => UploadedFile::fake()->createWithContent('boeken.xlsx', (string) $response->getContent())], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('counts.wijzigt', 0)->assertJsonPath('counts.fout', 0)->assertJsonPath('counts.overgeslagen', 1);
    }

    public function test_the_excel_shows_only_the_own_name_and_the_group_in_its_own_narrow_column(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        [, $child] = $this->categories();
        $group = $this->article('106', null, ['is_group' => true, 'name' => 'Unidelta PE eindkap tyleen koppeling', 'category_id' => $child->id]);
        $this->article('1063', 100, ['group_id' => $group->id, 'name' => 'Unidelta PE eindkap 25 mm tyleen koppeling', 'category_id' => $child->id]);
        $this->article('1062', 100, ['name' => 'Los artikel', 'category_id' => $child->id]);
        $article = $this->article('1061', 100, ['group_id' => $group->id, 'name' => 'Unidelta PE eindkap 16 mm tyleen koppeling', 'category_id' => $child->id]);

        $bytes = (string) $this->get('/api/stock/book-sheet?categories[]='.$child->id)->assertOk()->getContent();
        $table = (new XlsxReader)->read($bytes);
        $this->assertSame([
            ['1061', 'Unidelta PE eindkap 16 mm tyleen koppeling', 'Unidelta PE eindkap tyleen koppeling'],
            ['1063', 'Unidelta PE eindkap 25 mm tyleen koppeling', 'Unidelta PE eindkap tyleen koppeling'],
            ['1062', 'Los artikel', ''],
        ], array_map(static fn (array $row): array => [$row['cells'][0] ?? '', $row['cells'][1] ?? '', $row['cells'][14] ?? ''], $table['rows']));

        // The same file with Aantal filled in still books the stock.
        $rows = array_map(static function (array $row): array {
            $cells = array_pad($row['cells'], 15, '');
            $cells[4] = $cells[0] === '1061' ? '7' : '';

            return array_values($cells);
        }, $table['rows']);
        $filled = (new XlsxWriter)->build([['name' => 'Voorraad boeken', 'header' => $table['headers'], 'rows' => $rows]]);
        $this->post('/api/stock/bulk-book', ['kind' => 'ontvangst', 'apply' => '1', 'file' => UploadedFile::fake()->createWithContent('boeken.xlsx', $filled)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('updated', 1);
        $this->getJson("/api/stock/articles/{$article->id}")->assertOk()->assertJsonPath('on_hand', '7');
    }

    public function test_the_filled_in_file_books_stock_and_updates_the_article_fields(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('A.1', 100);
        $link = $this->link($article, 'Bosta', 'OUD', 1);
        $empty = $this->article('B.1', 100);
        $this->link($empty, 'Bosta', 'KEEP', 5);

        $file = $this->sheet([
            ['A.1', '25', '2,10', 'NIEUW-1', '5', '40', '10', 'Bosta'],
            ['B.1', '', '', '', '', '', '', ''],
        ]);
        $this->post('/api/stock/bulk-book', ['kind' => 'ontvangst', 'file' => $file], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('counts.wijzigt', 1)->assertJsonPath('counts.overgeslagen', 1);
        $this->assertSame(0, StockMovement::query()->count());

        $this->post('/api/stock/bulk-book', ['kind' => 'ontvangst', 'file' => $file, 'apply' => '1'], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('updated', 1);

        $this->getJson("/api/stock/articles/{$article->id}")->assertOk()->assertJsonPath('on_hand', '25');
        $this->assertSame(210, $article->refresh()->cost_price_cents);
        $level = StockLevel::query()->where('article_id', $article->id)->firstOrFail();
        $this->assertSame('5', rtrim(rtrim((string) $level->min_qty, '0'), '.'));
        $this->assertSame('40', rtrim(rtrim((string) $level->reorder_qty, '0'), '.'));
        $link->refresh();
        $this->assertSame('NIEUW-1', $link->supplier_sku);
        $this->assertSame(10, $link->order_qty);
        $this->assertSame('KEEP', ArticleSupplier::query()->where('article_id', $empty->id)->firstOrFail()->supplier_sku);
    }

    public function test_the_fields_need_a_linked_supplier_and_an_empty_cell_changes_nothing(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->article('A.1');

        $this->post('/api/stock/bulk-book', ['kind' => 'ontvangst', 'file' => $this->sheet([['A.1', '', '', 'FAB', '', '', '', '']])], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('counts.fout', 1);
        $this->post('/api/stock/bulk-book', ['kind' => 'ontvangst', 'file' => $this->sheet([['A.1', '', '', '', '', '', 'x', '']])], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('counts.fout', 1);
    }

    public function test_the_supplier_column_picks_that_suppliers_line(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('A.1');
        $first = $this->link($article, 'Bosta', 'B-1', 1);
        $second = $this->link($article, 'Unidelta', 'U-1', 1);

        $this->post('/api/stock/bulk-book', ['kind' => 'ontvangst', 'file' => $this->sheet([['A.1', '', '', 'U-2', '', '', '100', 'unidelta']]), 'apply' => '1'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('updated', 1);

        $this->assertSame('B-1', $first->refresh()->supplier_sku);
        $this->assertSame('U-2', $second->refresh()->supplier_sku);
        $this->assertSame(100, $second->order_qty);
    }

    public function test_an_old_column_fabrikantcode_never_changes_the_code_of_the_supplier_and_says_so(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('A.1');
        $link = $this->link($article, 'Bosta', 'B-1', 1);
        $this->link($this->article('A.2'), 'Bosta', 'B-2', 1);
        $post = fn (UploadedFile $file, string $apply = '0') => $this->post('/api/stock/bulk-book', ['kind' => 'ontvangst', 'file' => $file, 'apply' => $apply], ['Accept' => 'application/json'])->assertOk();

        // As it was downloaded before the name changed: the same code is no news.
        $old = $this->sheet([['A.1', '3', '', 'FAB-9', '', '', '', 'Bosta'], ['A.2', '3', '', 'B-2', '', '', '', 'Bosta']], 'Fabrikantcode');
        $post($old)->assertJsonPath('rows.0.warnings', ['Fabrikantcode "FAB-9" is niet gelezen. Is dit de code van de leverancier? Noem de kolom dan Leverancierscode. De Fabrikantcode zelf vul je in bij het artikel.'])
            ->assertJsonPath('rows.1.warnings', []);
        $post($old, '1')->assertJsonPath('updated', 2);
        $this->assertSame('B-1', $link->refresh()->supplier_sku);
        $this->assertSame('', $article->refresh()->manufacturer_code);

        $post($this->sheet([['A.1', '', '', 'B-3', '', '', '', '']], 'Artikelnummer leverancier'), '1')->assertJsonPath('updated', 1);
        $this->assertSame('B-3', $link->refresh()->supplier_sku);
    }

    public function test_a_file_without_the_code_column_is_422(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $bytes = (new XlsxWriter)->build([['name' => 'Blad', 'header' => ['Naam'], 'rows' => [['x']]]]);

        $this->post('/api/stock/bulk-book', ['kind' => 'ontvangst', 'file' => UploadedFile::fake()->createWithContent('a.xlsx', $bytes)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    /**
     * @param  list<list<string>>  $rows  Artikelcode, Aantal, Inkoopprijs, Leverancierscode, Minimum voorraad, Maximum voorraad, Bestellen per, Leverancier
     */
    private function sheet(array $rows, string $codeHeading = 'Leverancierscode'): UploadedFile
    {
        $bytes = (new XlsxWriter)->build([['name' => 'Voorraad boeken', 'header' => ['Artikelcode', 'Aantal', 'Inkoopprijs', $codeHeading, 'Minimum voorraad', 'Maximum voorraad', 'Bestellen per', 'Leverancier'], 'rows' => $rows]]);

        return UploadedFile::fake()->createWithContent('boeken.xlsx', $bytes);
    }

    private function link(Article $article, string $supplierName, string $sku, int $orderQty): ArticleSupplier
    {
        $supplier = Supplier::query()->where('name', $supplierName)->first() ?? (new Supplier)->forceFill(['name' => $supplierName]);
        $supplier->save();
        $link = new ArticleSupplier;
        $link->forceFill(['article_id' => $article->id, 'supplier_id' => $supplier->id, 'supplier_sku' => $sku, 'order_qty' => $orderQty, 'preferred' => ! ArticleSupplier::query()->where('article_id', $article->id)->exists()])->save();

        return $link;
    }

    /**
     * @return array{Category, Category, Category}
     */
    private function categories(): array
    {
        $top = new Category;
        $top->forceFill(['name' => 'Beregening', 'level' => 1])->save();
        $child = new Category;
        $child->forceFill(['name' => 'Sproeiers', 'level' => 2, 'parent_id' => $top->id])->save();
        $other = new Category;
        $other->forceFill(['name' => 'Pompen', 'level' => 1])->save();

        return [$top, $child, $other];
    }

    public function test_the_filter_may_be_sent_in_the_body_for_a_large_selection(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $ids = array_map(fn (int $number): string => $this->article('A.'.$number)->id, range(1, 200));

        $this->postJson('/api/stock/book-lines', ['articles' => $ids])->assertOk()->assertJsonCount(200, 'data');
        $this->assertCount(200, (new XlsxReader)->read((string) $this->postJson('/api/stock/book-sheet', ['articles' => $ids])->assertOk()->getContent())['rows']);
    }

    public function test_a_supplier_that_is_no_longer_linked_only_stops_a_changed_supplier_field(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('A.1');

        $this->post('/api/stock/bulk-book', ['kind' => 'ontvangst', 'file' => $this->sheet([['A.1', '5', '', '', '', '', '', 'Bosta']]), 'apply' => '1'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('updated', 1);
        $this->assertSame(5.0, $this->onHand($article->id));
        $this->post('/api/stock/bulk-book', ['kind' => 'ontvangst', 'file' => $this->sheet([['A.1', '5', '', 'FAB', '', '', '', 'Bosta']])], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('counts.fout', 1);
    }
}
