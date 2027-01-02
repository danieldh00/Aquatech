<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\ArticleSupplierPack;
use App\Domains\Articles\Brand;
use App\Domains\Articles\Transfer\ArticleImport;
use App\Domains\Stock\StockLevel;
use App\Domains\Webshop\ShopArticleTerms;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\ExcelSaved;
use Tests\TestCase;

/**
 * The article file with every field to fill in (Melding: TAK-0674): brand, Fabrikantcode, order quantity, minimum and maximum stock,
 * the sheet "Leveranciers", the selection of the export, and that every exported row reads back.
 */
final class ArticleFileTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    /**
     * @param  array<string, mixed>  $values
     */
    private function article(string $code, array $values = []): Article
    {
        $article = new Article;
        $article->forceFill(['code' => $code, 'name' => 'Artikel '.$code, 'unit' => 'st', 'vat_rate' => 21, 'cost_price_cents' => 1000, 'sale_price_cents' => 1500, ...$values])->save();

        return $article;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function link(Article $article, string $supplierId, array $values = []): ArticleSupplier
    {
        $link = new ArticleSupplier;
        $link->forceFill(['article_id' => $article->id, 'supplier_id' => $supplierId, ...$values])->save();

        return $link;
    }

    /**
     * @param  list<array<string, string>>  $articles
     * @param  list<array<string, string>>  $suppliers
     */
    private function file(array $articles, array $suppliers = []): UploadedFile
    {
        $sheets = [];
        foreach (['Artikelen' => $articles, 'Leveranciers' => $suppliers] as $name => $rows) {
            if ($rows !== []) {
                $header = array_keys(array_merge(...$rows));
                $sheets[] = ['name' => $name, 'header' => $header, 'rows' => array_map(static fn (array $row): array => array_map(static fn (string $key): string => $row[$key] ?? '', $header), $rows)];
            }
        }

        return $this->upload((new XlsxWriter)->build($sheets));
    }

    private function upload(string $bytes): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('artikelen.xlsx', $bytes);
    }

    /**
     * @return TestResponse<Response>
     */
    private function import(UploadedFile $file, bool $apply = false): TestResponse
    {
        return $this->postJson('/api/articles/import', ['file' => $file, ...($apply ? ['apply' => true] : [])]);
    }

    private function export(string $query = ''): string
    {
        return (string) $this->get('/api/articles/export'.$query)->assertOk()->getContent();
    }

    /**
     * @return list<array<string, string>> the rows of a sheet by heading
     */
    private function sheet(string $bytes, string $name): array
    {
        $table = (new XlsxReader)->read($bytes, 5000, $name);

        return array_map(static fn (array $row): array => array_combine($table['headers'], $row['cells']), $table['rows']);
    }

    public function test_the_new_columns_and_suppliers_are_saved_in_one_import(): void
    {
        $this->category();
        $article = $this->article('UNI.1');
        $this->article('UNI.2');
        Brand::query()->create(['code' => 'UNI', 'name' => 'Unidelta']);
        $first = $this->supplier('Eerste BV');
        $second = $this->supplier('Tweede BV');
        $this->actingAs(User::factory()->admin()->create());
        $file = fn (): UploadedFile => $this->file([
            ['Code' => 'UNI.1', 'Merk' => 'unidelta', 'Fabrikantcode' => '1001020', 'Bestellen per webshop' => '5', 'Minimum voorraad' => '10', 'Maximum voorraad' => '50,5'],
            ['Code' => 'NIEUW.1', 'Naam' => 'Nieuw', 'Eenheid' => 'st', 'Categorie' => 'Beregening > Sproeiers', 'Merk' => 'Unidelta', 'Inkoopprijs (€)' => '3,20'],
        ], [
            ['Code' => 'UNI.1', 'Leverancier' => 'eerste bv', 'Leverancierscode' => '601020', 'Inkoopprijs (€)' => '8,50', 'Bestellen per inkoop' => '10', 'Levertijd (dagen)' => '3 tot 5'],
            ['Code' => 'UNI.1', 'Leverancier' => 'Tweede BV', 'Leverancierscode' => '272-8010020', 'Voorkeur' => 'ja'],
            ['Code' => 'UNI.2', 'Leverancier' => '', 'Leverancierscode' => ''],
            ['Code' => 'NIEUW.1', 'Leverancier' => 'Eerste BV'],
        ]);

        $preview = $this->import($file())->assertOk()->assertJsonPath('counts', ['nieuw' => 1, 'wijzigt' => 1, 'ongewijzigd' => 0, 'fout' => 0]);
        $this->assertSame([], $preview->json('unknown'));
        $this->assertSame(0, ArticleSupplier::query()->count());
        $this->assertSame('', $article->refresh()->manufacturer_code);

        $this->import($file(), true)->assertOk()->assertJsonPath('updated', 1)->assertJsonPath('created', 1)->assertJsonPath('failed', []);

        $this->assertSame('1001020', $article->refresh()->manufacturer_code);
        $terms = ShopArticleTerms::query()->where('article_id', $article->id)->firstOrFail();
        $this->assertSame(['Unidelta', 5, 5, false], [$terms->brand, $terms->pack_size, $terms->min_qty, $terms->published]);
        $level = StockLevel::query()->where('article_id', $article->id)->firstOrFail();
        $this->assertSame(['10.0000', '50.5000', '0.0000'], [$level->min_qty, $level->reorder_qty, $level->on_hand]);
        $linkOf = static fn (string $supplierId): ArticleSupplier => ArticleSupplier::query()->where('article_id', $article->id)->where('supplier_id', $supplierId)->firstOrFail();
        [$one, $two] = [$linkOf($first->id), $linkOf($second->id)];
        $this->assertSame(['601020', 850, 10, 3, 5, false], [$one->supplier_sku, $one->cost_price_cents, $one->order_qty, $one->lead_days_min, $one->lead_days, $one->preferred]);
        // Without a price of its own it takes the purchase price of the article.
        $this->assertSame(['272-8010020', 1000, 1, null, true], [$two->supplier_sku, $two->cost_price_cents, $two->order_qty, $two->lead_days, $two->preferred]);
        $new = Article::query()->where('code', 'NIEUW.1')->firstOrFail();
        $link = ArticleSupplier::query()->where('article_id', $new->id)->firstOrFail();
        $this->assertSame([320, true], [$link->cost_price_cents, $link->preferred]);

        $this->import($file())->assertOk()->assertJsonPath('counts', ['nieuw' => 0, 'wijzigt' => 0, 'ongewijzigd' => 2, 'fout' => 0]);
    }

    public function test_an_empty_cell_or_missing_row_changes_nothing_and_packs_stay(): void
    {
        $article = $this->article('A.1');
        $one = $this->supplier('Een');
        $two = $this->supplier('Twee');
        $link = $this->link($article, $one->id, ['supplier_sku' => 'S1', 'cost_price_cents' => 900, 'order_qty' => 4, 'lead_days' => 7, 'lead_days_min' => 7, 'preferred' => true, 'supplier_note' => 'Let op']);
        (new ArticleSupplierPack)->forceFill(['article_supplier_id' => $link->id, 'name' => 'Doos', 'qty' => 12, 'sort' => 0])->save();
        $this->link($article, $two->id, ['supplier_sku' => 'S2', 'preferred' => false]);
        $this->actingAs(User::factory()->admin()->create());

        $this->import($this->file([['Code' => 'A.1', 'Merk' => '']], [['Code' => 'A.1', 'Leverancier' => 'Een', 'Leverancierscode' => '', 'Inkoopprijs (€)' => '9,50']]), true)->assertOk()->assertJsonPath('updated', 1);

        $link->refresh();
        $this->assertSame(['S1', 950, 4, 7, true, 'Let op'], [$link->supplier_sku, $link->cost_price_cents, $link->order_qty, $link->lead_days, $link->preferred, $link->supplier_note]);
        $this->assertSame(1, $link->packs()->count());
        $this->assertSame(2, ArticleSupplier::query()->where('article_id', $article->id)->count());

        // Only the sheet of the suppliers, and another preferred one.
        $this->import($this->file([], [['Code' => 'a.1', 'Leverancier' => 'Twee', 'Voorkeur' => 'ja']]), true)->assertOk()->assertJsonPath('updated', 1);
        $this->assertSame([$two->id], ArticleSupplier::query()->where('article_id', $article->id)->where('preferred', true)->pluck('supplier_id')->all());
    }

    public function test_what_is_wrong_is_named_in_the_check_and_nothing_is_created(): void
    {
        $this->article('A.1');
        $this->article('A.2', ['manufacturer_code' => '00 77']);
        $this->article('A.3');
        $this->article('G.1', ['is_group' => true, 'options' => [['name' => 'Maat', 'values' => ['1']]]]);
        $this->supplier('Een');
        $this->supplier('Oud')->forceFill(['archived_at' => now()])->save();
        $this->actingAs(User::factory()->admin()->create());

        $cases = [
            ['Merk', 'Onbekend', 'bestaat niet'], ['Fabrikantcode', '77', 'ander artikel'], ['Bestellen per webshop', '0', 'heel aantal'], ['Bestellen per webshop', '10000', 'heel aantal'],
            ['Minimum voorraad', '-1', 'Ongeldige waarde'], ['Maximum voorraad', 'veel', 'Ongeldige waarde'],
        ];
        foreach ($cases as [$column, $value, $message]) {
            $this->assertStringContainsString($message, json_encode($this->import($this->file([['Code' => 'A.1', $column => $value]]))->assertOk()->assertJsonPath('counts.fout', 1)->json('rows.0.problems'), JSON_THROW_ON_ERROR), $column);
        }
        $this->import($this->file([['Code' => 'A.1', 'Fabrikantcode' => '5'], ['Code' => 'A.3', 'Fabrikantcode' => '05']]))->assertOk()->assertJsonPath('counts.fout', 1);
        $this->import($this->file([['Code' => 'G.1', 'Fabrikantcode' => '5', 'Minimum voorraad' => '5']]))->assertOk()->assertJsonCount(2, 'rows.0.problems');

        $suppliers = [
            [['Leverancier' => 'Nieuw'], 'bestaat niet of is gearchiveerd'], [['Leverancier' => 'Oud'], 'bestaat niet of is gearchiveerd'],
            [['Leverancier' => '', 'Leverancierscode' => '12'], 'Kies een leverancier'], [['Leverancier' => 'Een', 'Levertijd (dagen)' => '46145'], 'Ongeldige Levertijd'], [['Leverancier' => 'Een', 'Levertijd (dagen)' => '5-3'], 'Ongeldige Levertijd'],
            [['Leverancier' => 'Een', 'Bestellen per inkoop' => '1,5'], 'heel aantal'], [['Leverancier' => 'Een', 'Inkoopprijs (€)' => '1,234'], 'Ongeldige waarde'], [['Leverancier' => 'Een', 'Voorkeur' => 'misschien'], 'Ongeldige waarde'],
            [['Code' => 'WEG.1', 'Leverancier' => 'Een'], 'bestaat niet'], [['Code' => 'G.1', 'Leverancier' => 'Een'], 'geen leveranciers'],
        ];
        foreach ($suppliers as [$row, $message]) {
            $problems = json_encode($this->import($this->file([], [['Code' => 'A.1', ...$row]]))->assertOk()->assertJsonPath('counts.fout', 1)->json('rows.0.problems'), JSON_THROW_ON_ERROR);
            $this->assertStringContainsString('Leveranciers regel 2: ', $problems);
            $this->assertStringContainsString($message, $problems);
        }
        // Twice the same supplier, and a wrong supplier row keeps the article itself from being written too.
        $double = [['Code' => 'A.1', 'Leverancier' => 'Een', 'Voorkeur' => 'ja'], ['Code' => 'A.1', 'Leverancier' => 'een', 'Voorkeur' => 'ja']];
        $this->import($this->file([['Code' => 'A.1', 'Naam' => 'Anders']], $double), true)->assertStatus(409);
        $this->postJson('/api/articles/import', ['file' => $this->file([['Code' => 'A.1', 'Naam' => 'Anders']], $double), 'apply' => true, 'skip_errors' => true])->assertOk()->assertJsonPath('updated', 0);

        $this->assertSame('Artikel A.1', Article::query()->where('code', 'A.1')->value('name'));
        $this->assertSame(0, ArticleSupplier::query()->count());
        $this->assertSame(0, Brand::query()->count());
    }

    public function test_two_preferred_suppliers_for_one_article_are_refused(): void
    {
        $article = $this->article('A.1');
        $this->link($article, $this->supplier('Een')->id, ['preferred' => true]);
        $this->supplier('Twee');
        $this->actingAs(User::factory()->admin()->create());

        $rows = fn (string $old): UploadedFile => $this->file([], [['Code' => 'A.1', 'Leverancier' => 'Een', 'Voorkeur' => $old], ['Code' => 'A.1', 'Leverancier' => 'Twee', 'Voorkeur' => 'ja']]);
        $this->import($rows('ja'))->assertOk()->assertJsonPath('counts.fout', 1);
        $this->import($rows('nee'), true)->assertOk()->assertJsonPath('updated', 1);
        $this->assertSame(1, ArticleSupplier::query()->where('article_id', $article->id)->where('preferred', true)->count());
    }

    public function test_every_exported_row_reads_back_unchanged(): void
    {
        $category = $this->category();
        $group = $this->article('G.1', ['is_group' => true, 'category_id' => $category->id, 'cost_price_cents' => null, 'sale_price_cents' => null, 'options' => [['name' => 'Maat', 'values' => ['1', '2']]]]);
        $sub = $this->article('G.1.1', ['group_id' => $group->id, 'category_id' => $category->id, 'sub_values' => ['1'], 'manufacturer_code' => '0012', 'description' => "Regel een\r\nRegel twee "]);
        $this->article('OUD.1', ['archived_at' => now()]);
        // No longer fits the rules of today: the unit is gone and the category is archived.
        $this->article('STROEF.1', ['unit' => 'bestaatniet', 'category_id' => $category->id]);
        $category->forceFill(['archived_at' => now()])->save();
        (new ShopArticleTerms)->forceFill(['article_id' => $group->id, 'brand' => 'Los merk'])->save();
        (new ShopArticleTerms)->forceFill(['article_id' => $sub->id, 'pack_size' => 6, 'min_qty' => 12])->save();
        (new StockLevel)->forceFill(['article_id' => $sub->id, 'min_qty' => '2.5000', 'reorder_qty' => '7.0000', 'on_hand' => '3.0000'])->save();
        $gone = $this->supplier('Gestopt');
        $this->link($sub, $gone->id, ['supplier_sku' => '601020', 'cost_price_cents' => 1235, 'lead_days' => 60, 'lead_days_min' => 50, 'preferred' => true]);
        $this->link($sub, $this->supplier('Twee')->id, ['preferred' => false, 'lead_days' => 3, 'lead_days_min' => 3]);
        $gone->forceFill(['archived_at' => now()])->save();
        $this->actingAs(User::factory()->admin()->create());

        $bytes = ExcelSaved::again($this->export());
        $this->assertSame(['Artikelen', 'Leveranciers', 'Keuzes'], (new XlsxReader)->sheetNames($bytes));
        $rows = array_column($this->sheet($bytes, 'Artikelen'), null, 'Code');
        $this->assertSame(['Los merk', '', '', ''], [$rows['G.1']['Merk'], $rows['G.1']['Fabrikantcode'], $rows['G.1']['Bestellen per webshop'], $rows['G.1']['Minimum voorraad']]);
        $this->assertSame(['0012', '6', '2.5', '7'], [$rows['G.1.1']['Fabrikantcode'], $rows['G.1.1']['Bestellen per webshop'], $rows['G.1.1']['Minimum voorraad'], $rows['G.1.1']['Maximum voorraad']]);
        $suppliers = $this->sheet($bytes, 'Leveranciers');
        $this->assertSame([['G.1.1', 'Gestopt', '601020', '12.35', '50 tot 60', 'ja'], ['G.1.1', 'Twee', '', '', '3', 'nee'], ['STROEF.1', '', '', '', '', '']],
            array_map(static fn (array $row): array => [$row['Code'], $row['Leverancier'], $row['Leverancierscode'], $row['Inkoopprijs (€)'], $row['Levertijd (dagen)'], $row['Voorkeur']], $suppliers));

        $preview = $this->import($this->upload($bytes))->assertOk();
        $preview->assertJsonPath('counts', ['nieuw' => 0, 'wijzigt' => 0, 'ongewijzigd' => 4, 'fout' => 0])->assertJsonPath('unknown', []);

        // An archived article only reads back; changing it stays refused.
        $this->import($this->file([['Code' => 'OUD.1', 'Merk' => 'Los merk']]))->assertOk()->assertJsonPath('counts.fout', 1);
    }

    public function test_the_export_takes_a_selection_by_term_brand_or_category(): void
    {
        $category = $this->category();
        $group = $this->article('G.1', ['is_group' => true, 'name' => 'Koppeling', 'options' => [['name' => 'Maat', 'values' => ['1', '2']]]]);
        $this->article('G.1.1', ['group_id' => $group->id, 'sub_values' => ['1'], 'name' => 'Knie']);
        $this->article('G.1.2', ['group_id' => $group->id, 'sub_values' => ['2'], 'name' => 'Bocht']);
        $this->article('NAAM.1', ['name' => 'Unidelta kraan']);
        $linked = $this->article('LINK.1');
        $this->link($linked, $this->supplier('Unidelta Nederland')->id, ['supplier_sku' => 'X-55']);
        $this->article('CAT.1', ['category_id' => $category->id]);
        $this->article('OUD.1', ['name' => 'Unidelta oud', 'archived_at' => now()]);
        (new ShopArticleTerms)->forceFill(['article_id' => $group->id, 'brand' => 'Unidelta'])->save();
        $this->actingAs(User::factory()->admin()->create());
        $codes = fn (string $query): array => array_column($this->sheet($this->export($query), 'Artikelen'), 'Code');

        $this->assertSame(['G.1', 'G.1.1', 'G.1.2', 'LINK.1', 'NAAM.1'], $codes('?search=unidelta'));
        $this->assertSame(['G.1', 'G.1.1', 'G.1.2'], $codes('?brand=UNIDELTA'));
        $this->assertSame(['G.1', 'G.1.1'], $codes('?search=knie'));
        $this->assertSame(['LINK.1'], $codes('?search=x-55'));
        $this->assertSame(['CAT.1'], $codes('?category_id='.$category->parent_id));
        // A sub-article without a category of its own has the one of its group, in the export and in the list.
        $group->forceFill(['category_id' => $category->id])->save();
        $this->assertSame(['CAT.1', 'G.1', 'G.1.1', 'G.1.2'], $codes('?category_id='.$category->parent_id));
        $this->assertSame(['G.1.1'], array_column((array) $this->getJson('/api/articles?q=knie&category='.$category->parent_id)->assertOk()->json('data'), 'code'));
        $this->assertSame([], $codes('?search=100%25'));
        $this->assertCount(7, $codes(''));
        $this->getJson('/api/articles/export?category_id=01a2d5d1-7f35-7d43-8a5c-f2f874ae764d')->assertUnprocessable();
        $this->getJson('/api/articles/export/choices')->assertOk()->assertExactJson(['brands' => ['Unidelta']]);
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson('/api/articles/export/choices')->assertForbidden();
    }

    public function test_without_the_right_for_purchase_prices_there_is_no_supplier_sheet_in_or_out(): void
    {
        $article = $this->article('A.1');
        $this->link($article, $this->supplier('Geheim BV')->id, ['supplier_sku' => 'S-1', 'cost_price_cents' => 123]);
        $this->actingAs(User::factory()->withRights('artikelen.bewerken', 'artikelen.importexport')->create());

        $bytes = $this->export();
        $this->assertSame(['Artikelen', 'Keuzes'], (new XlsxReader)->sheetNames($bytes));
        $this->assertStringNotContainsString('Geheim', json_encode([...$this->sheet($bytes, 'Artikelen'), ...$this->sheet($bytes, 'Keuzes')], JSON_THROW_ON_ERROR));
        $this->import($this->upload($bytes))->assertOk()->assertJsonPath('counts.ongewijzigd', 1);

        $this->import($this->file([], [['Code' => 'A.1', 'Leverancier' => 'Geheim BV', 'Leverancierscode' => 'S-2']]), true)->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertSame('S-1', ArticleSupplier::query()->value('supplier_sku'));
    }

    public function test_a_code_of_one_kind_never_fills_another(): void
    {
        $article = $this->article('A.1', ['ean' => '8712345678906', 'manufacturer_code' => 'F1']);
        $link = $this->link($article, $this->supplier('Een')->id, ['supplier_sku' => 'L1', 'preferred' => true]);
        $this->actingAs(User::factory()->admin()->create());

        $preview = $this->import($this->file([['Code' => 'A.1', 'Leverancierscode' => 'X', 'Artikelnr. leverancier' => 'Y']], [['Code' => 'A.1', 'Leverancier' => 'Een', 'Fabrikantcode' => 'Z', 'EAN-code' => '1']]), true)->assertOk();
        $preview->assertJsonPath('unchanged', 1);
        $this->assertSame(['Leverancierscode', 'Artikelnr. leverancier', 'Fabrikantcode (Leveranciers)', 'EAN-code (Leveranciers)'], $this->import($this->file([['Code' => 'A.1', 'Leverancierscode' => 'X', 'Artikelnr. leverancier' => 'Y']], [['Code' => 'A.1', 'Leverancier' => 'Een', 'Fabrikantcode' => 'Z', 'EAN-code' => '1']]))->json('unknown'));
        $this->assertSame(['8712345678906', 'F1', 'L1'], [$article->refresh()->ean, $article->manufacturer_code, $link->refresh()->supplier_sku]);
    }

    public function test_a_large_file_shows_the_wrong_rows_first_and_counts_them_all(): void
    {
        $this->manyArticles(510);
        $this->actingAs(User::factory()->admin()->create());
        $rows = [];
        foreach (Article::query()->orderBy('code')->get(['code']) as $index => $article) {
            $rows[] = ['Code' => $article->code, 'Minimum voorraad' => $index === 509 ? 'fout' : '4'];
        }

        $preview = $this->import($this->file($rows))->assertOk()->assertJsonPath('counts.wijzigt', 509)->assertJsonPath('counts.fout', 1)->assertJsonPath('hidden', 10);
        $this->assertSame('fout', $preview->json('rows.0.status'));
        $this->assertCount(500, (array) $preview->json('rows'));
    }

    public function test_a_file_that_does_not_fit_in_one_request_goes_on_with_the_same_file(): void
    {
        $this->supplier('Een');
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $codes = ['A.1', 'A.2', 'A.3'];
        foreach ($codes as $code) {
            $this->article($code);
        }
        $bytes = (string) $this->file(
            array_map(static fn (string $code): array => ['Code' => $code, 'Minimum voorraad' => '5', 'Oude nummers' => 'OUD-'.$code], $codes),
            array_map(static fn (string $code): array => ['Code' => $code, 'Leverancier' => 'Een'], $codes),
        )->get();

        // No time at all still writes one article, so every request gets further.
        $import = app(ArticleImport::class);
        $from = 0;
        foreach ([[2, 1], [1, 2], [0, null]] as [$remaining, $next]) {
            $done = $import->apply($import->plan($bytes, $admin, $from), $admin->id, 0.0);
            $this->assertSame([1, $remaining, $next, []], [$done['updated'], $done['remaining'], $done['next'], $done['failed']]);
            $from = (int) $next;
        }
        $this->assertSame(0, $import->plan($bytes, $admin)->counts()['wijzigt']);
        $this->assertSame(3, ArticleSupplier::query()->where('preferred', true)->count());
    }

    /** A unit in other capitals stays "changed" after it was written, and a factor article gets another price than the file says. */
    public function test_a_later_part_never_touches_a_row_that_was_handled_before(): void
    {
        $this->category();
        $this->supplier('Factor', '3.0000');
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $this->article('A.1');
        $this->article('A.3');
        $bytes = (string) $this->file([
            ['Code' => 'A.1', 'Eenheid' => 'ST'],
            ['Code' => 'NIEUW.1', 'Naam' => 'Nieuw', 'Eenheid' => 'st', 'Categorie' => 'Beregening > Sproeiers', 'Inkoopprijs (€)' => '4,00', 'Verkoopprijs (€)' => '10,00', 'Prijsmodus' => 'factor'],
            ['Code' => 'A.2', 'Merk' => 'Onbekend'],
            ['Code' => 'A.3', 'Eenheid' => 'ST'],
        ], [['Code' => 'NIEUW.1', 'Leverancier' => 'Factor']])->get();

        $import = app(ArticleImport::class);
        $parts = [];
        $from = 0;
        do {
            $done = $import->apply($import->plan($bytes, $admin, $from), $admin->id, 0.0);
            $parts[] = [$done['created'], $done['updated'], $done['skipped'], $done['next']];
            $from = (int) $done['next'];
        } while ($done['next'] !== null && count($parts) < 9);

        $this->assertSame([[0, 1, 0, 1], [1, 0, 1, 3], [0, 1, 0, null]], $parts);
        $this->assertSame(1200, Article::query()->where('code', 'NIEUW.1')->value('sale_price_cents'));

        // Through the route: only the rest of the file is judged and counted.
        $this->postJson('/api/articles/import', ['file' => $this->upload($bytes), 'apply' => true, 'from' => 3])->assertOk()
            ->assertJsonPath('updated', 1)->assertJsonPath('created', 0)->assertJsonPath('skipped', 0)->assertJsonPath('next', null);
        $this->postJson('/api/articles/import', ['file' => $this->upload($bytes), 'apply' => true, 'from' => -1])->assertUnprocessable()->assertJsonValidationErrors('from');
    }

    public function test_a_group_that_changes_never_makes_its_sub_articles_wrong_in_a_later_part(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $group = $this->article('G.1', ['is_group' => true, 'vat_rate' => 21, 'options' => [['name' => 'Maat', 'values' => ['1', '2']]]]);
        $subs = array_map(fn (string $size): Article => $this->article("S.$size", ['group_id' => $group->id, 'sub_values' => ['Maat' => $size]]), ['1', '2']);
        $bytes = (string) $this->file([
            ['Code' => 'G.1', 'Btw %' => '9'],
            ['Code' => 'S.1', 'Btw %' => '21', 'Inkoopprijs (€)' => '11,00'],
            ['Code' => 'S.2', 'Btw %' => '21', 'Inkoopprijs (€)' => '12,00'],
        ])->get();
        $this->import($this->upload($bytes))->assertOk()->assertJsonPath('counts.fout', 0)->assertJsonPath('rows.0.line', 2)->assertJsonPath('rows.2.line', 4);

        $import = app(ArticleImport::class);
        $from = 0;
        for ($part = 0; $part < 3; $part++) {
            $done = $import->apply($import->plan($bytes, $admin, $from), $admin->id, 0.0, true);
            $this->assertSame([1, []], [$done['updated'], $done['failed']]);
            $from = (int) $done['next'];
        }
        $this->assertNull($done['next']);
        $this->assertSame([[9, 1100], [9, 1200]], array_map(static fn (Article $sub): array => array_values($sub->refresh()->only(['vat_rate', 'cost_price_cents'])), $subs));
    }

    public function test_a_row_that_became_wrong_in_a_later_part_is_named_and_the_rest_is_saved(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->category();
        $new = ['Naam' => 'Nieuw', 'Eenheid' => 'st', 'Categorie' => 'Beregening > Sproeiers', 'EAN-code' => '8712345678906'];
        $file = fn (): UploadedFile => $this->file([['Code' => 'NIEUW.1', ...$new], ['Code' => 'NIEUW.2', ...$new], ['Code' => 'NIEUW.3', ...$new, 'EAN-code' => '']]);
        // What an earlier part wrote.
        $this->article('NIEUW.1', ['ean' => '8712345678906']);

        $this->postJson('/api/articles/import', ['file' => $file(), 'apply' => true])->assertConflict();
        $this->postJson('/api/articles/import', ['file' => $file(), 'apply' => true, 'from' => 1])->assertOk()
            ->assertJsonPath('created', 1)->assertJsonPath('skipped', 0)->assertJsonPath('next', null)
            ->assertJsonPath('failed', [['line' => 3, 'message' => 'Deze EAN-code hoort al bij een ander artikel of een verpakking.']]);
        $this->assertSame(['NIEUW.1', 'NIEUW.3'], Article::query()->orderBy('code')->pluck('code')->all());
    }

    public function test_a_file_with_more_than_2000_new_articles_is_refused(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        // Without a name: wrong rows count too and are checked quickly.
        $rows = fn (int $count): array => array_map(static fn (int $number): array => ['Code' => "NIEUW.$number"], range(1, $count));
        $this->import($this->file($rows(2000)))->assertOk()->assertJsonPath('counts.fout', 2000);
        $this->import($this->file($rows(2001)))->assertUnprocessable()->assertSee('meer dan 2000 nieuwe artikelen');
    }

    public function test_the_stock_limits_need_the_right_to_change_stock(): void
    {
        $article = $this->article('A.1');
        (new StockLevel)->forceFill(['article_id' => $article->id, 'min_qty' => 2, 'reorder_qty' => 7])->save();
        $limits = fn (): array => [StockLevel::query()->where('article_id', $article->id)->value('min_qty'), StockLevel::query()->where('article_id', $article->id)->value('reorder_qty')];

        $this->actingAs(User::factory()->withRights('artikelen.bewerken', 'artikelen.importexport')->create());
        foreach (['Minimum voorraad', 'Maximum voorraad'] as $column) {
            $file = fn (): UploadedFile => $this->file([['Code' => 'A.1', $column => '99'], ['Code' => 'NIEUW.1', 'Naam' => 'Nieuw', 'Eenheid' => 'st', $column => '99']]);
            $this->import($file())->assertOk()->assertJsonPath('counts.fout', 2);
            $this->postJson('/api/articles/import', ['file' => $file(), 'apply' => true, 'skip_errors' => true])->assertOk()->assertJsonPath('updated', 0)->assertJsonPath('created', 0);
        }
        $this->assertSame(['2.0000', '7.0000'], $limits());
        $this->assertSame([], array_intersect(['Minimum voorraad', 'Maximum voorraad'], array_keys($this->sheet($this->export(), 'Artikelen')[0])));
        // What a colleague exported reads back.
        $this->import($this->file([['Code' => 'A.1', 'Minimum voorraad' => '2', 'Maximum voorraad' => '7']]))->assertOk()->assertJsonPath('counts.ongewijzigd', 1);

        $this->actingAs(User::factory()->withRights('artikelen.bewerken', 'artikelen.importexport', 'voorraad.bewerken')->create());
        $this->import($this->file([['Code' => 'A.1', 'Minimum voorraad' => '3']]), true)->assertOk()->assertJsonPath('updated', 1);
        $this->assertSame(['3.0000', '7.0000'], $limits());
    }

    public function test_the_minimum_order_of_the_webshop_follows_the_pack_unless_someone_chose_it(): void
    {
        $follows = $this->article('A.1');
        $own = $this->article('A.2');
        (new ShopArticleTerms)->forceFill(['article_id' => $own->id, 'pack_size' => 1, 'min_qty' => 10])->save();
        $this->actingAs(User::factory()->admin()->create());
        $terms = static fn (Article $article): array => array_values(ShopArticleTerms::query()->where('article_id', $article->id)->firstOrFail()->only(['pack_size', 'min_qty']));
        $file = fn (string $pack): UploadedFile => $this->file([['Code' => 'A.1', 'Bestellen per webshop' => $pack], ['Code' => 'A.2', 'Bestellen per webshop' => $pack]]);

        $this->import($file('4'))->assertOk()->assertJsonCount(1, 'rows.0.changes')
            ->assertJsonPath('rows.1.changes.1', ['field' => 'shop_minimum', 'label' => 'Minimale afname webshop', 'from' => '10', 'to' => '12']);
        // Also when the new minimum equals the pack: the chosen 10 is gone afterwards.
        $this->import($file('50'))->assertOk()->assertJsonCount(1, 'rows.0.changes')->assertJsonPath('rows.1.changes.1.to', '50');
        $this->import($file('50'), true)->assertOk();
        $this->assertSame([[50, 50], [50, 50]], [$terms($follows), $terms($own)]);
        // A typing mistake that is put right leaves nothing behind.
        $this->import($file('1'), true)->assertOk();
        $this->assertSame([1, 1], $terms($follows));
    }
}
