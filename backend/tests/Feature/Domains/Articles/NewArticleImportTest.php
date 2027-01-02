<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\Brand;
use App\Domains\Articles\Bulk\ArticleCostChange;
use App\Domains\Articles\Bulk\ArticleCostChanges;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The import for new articles with twelve columns (TAK-0019): template, check, writing, existing codes and errors.
 */
final class NewArticleImportTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    private const array HEADER = [
        'Artikelcode intern', 'Omschrijving', 'Nummer leverancier', 'Leverancierscode', 'Inkoopprijs excl. btw', 'Eenheid',
        'Hoofdcategorie', 'Categorie', 'Merk', 'Voorraadstatus', 'Prijsbepaling', 'Waarde',
    ];

    /**
     * @param  list<array<string, string>>  $rows  by heading
     */
    private function file(array $rows): UploadedFile
    {
        $table = array_map(static fn (array $row): array => array_map(static fn (string $heading): string => $row[$heading] ?? '', self::HEADER), $rows);

        return UploadedFile::fake()->createWithContent('nieuw.xlsx', (new XlsxWriter)->build([['name' => 'Artikelen', 'header' => self::HEADER, 'rows' => $table]]));
    }

    /**
     * @param  array<string, string>  $extra
     * @return array<string, string>
     */
    private function good(string $code, array $extra = []): array
    {
        return ['Artikelcode intern' => $code, 'Omschrijving' => 'Sproeier '.$code, 'Inkoopprijs excl. btw' => '8,50', 'Eenheid' => 'st', 'Hoofdcategorie' => 'Beregening', 'Categorie' => 'Sproeiers', 'Prijsbepaling' => 'Factor', 'Waarde' => '1,8', ...$extra];
    }

    public function test_rights_and_template(): void
    {
        $this->getJson('/api/articles/import-new/template')->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson('/api/articles/import-new/template')->assertForbidden();
        $this->postJson('/api/articles/import-new', ['file' => $this->file([$this->good('A.1')])])->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->category();
        $response = $this->get('/api/articles/import-new/template')->assertOk();
        $this->assertStringStartsWith('PK', (string) $response->getContent());
        $sheets = (new XlsxReader)->read((string) $response->getContent());
        $this->assertSame(self::HEADER, $sheets['headers']);
    }

    public function test_missing_column_gives_422(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $file = UploadedFile::fake()->createWithContent('a.xlsx', (new XlsxWriter)->build([['name' => 'A', 'header' => ['Artikelcode intern'], 'rows' => [['X']]]]));

        $this->postJson('/api/articles/import-new', ['file' => $file])->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_check_reports_new_existing_and_wrong_rows_and_writes_nothing(): void
    {
        $this->category();
        $article = new Article;
        $article->forceFill(['code' => 'BEST.1', 'name' => 'Bestaand', 'unit' => 'st', 'vat_rate' => 21, 'cost_price_cents' => 1000, 'sale_price_cents' => 1500])->save();
        $archived = new Article;
        $archived->forceFill(['code' => 'ARCH.1', 'name' => 'Archief', 'unit' => 'st', 'vat_rate' => 21, 'cost_price_cents' => 100, 'archived_at' => now()])->save();
        $this->actingAs(User::factory()->admin()->create());

        $response = $this->postJson('/api/articles/import-new', ['file' => $this->file([
            $this->good('NIEUW.1'),
            $this->good('BEST.1', ['Inkoopprijs excl. btw' => '12.00']),
            $this->good('BEST.1', ['Inkoopprijs excl. btw' => '12.00']),
            $this->good('FOUT.1', ['Eenheid' => 'onbekend']),
            $this->good('FOUT.2', ['Categorie' => 'Bestaat niet']),
            $this->good('FOUT.3', ['Merk' => 'Onbekend']),
            $this->good('FOUT.4', ['Nummer leverancier' => '99']),
            $this->good('FOUT.5', ['Voorraadstatus' => 'op voorraad']),
            $this->good('FOUT.6', ['Prijsbepaling' => 'Anders']),
            $this->good('ARCH.1', ['Inkoopprijs excl. btw' => '5,00']),
        ])])->assertOk();

        $response->assertJsonPath('counts', ['nieuw' => 1, 'wijzigt' => 1, 'ongewijzigd' => 0, 'fout' => 8]);
        $this->assertSame('10,00', $response->json('rows.1.changes.0.from'));
        $this->assertSame('12,00', $response->json('rows.1.changes.0.to'));
        $this->assertSame(0, Article::query()->where('code', 'NIEUW.1')->count());
        $this->assertSame(1000, Article::query()->where('code', 'BEST.1')->value('cost_price_cents'));
    }

    public function test_apply_makes_new_articles_hidden_and_changes_only_the_price_of_existing(): void
    {
        $this->category();
        $brand = Brand::query()->create(['code' => 'UD', 'name' => 'Ud Brand']);
        $supplier = $this->supplier();
        $supplier->forceFill(['code' => 'L1'])->save();
        $article = new Article;
        $article->forceFill(['code' => 'BEST.1', 'name' => 'Bestaand', 'unit' => 'st', 'vat_rate' => 21, 'cost_price_cents' => 1000, 'sale_price_cents' => 1500, 'price_mode' => 'vast'])->save();
        $this->actingAs(User::factory()->admin()->create());
        $rows = [
            $this->good('NIEUW.1', ['Merk' => 'ud brand', 'Nummer leverancier' => 'l1', 'Leverancierscode' => 'FAB-1']),
            $this->good('NIEUW.2', ['Prijsbepaling' => 'Vaste prijs', 'Waarde' => '14,95']),
            $this->good('BEST.1', ['Omschrijving' => 'Andere naam', 'Inkoopprijs excl. btw' => '12,00']),
            $this->good('FOUT.1', ['Eenheid' => 'onbekend']),
        ];

        $this->postJson('/api/articles/import-new', ['file' => $this->file($rows), 'apply' => true])->assertStatus(409);
        $this->assertSame(0, Article::query()->where('code', 'NIEUW.1')->count());

        $this->postJson('/api/articles/import-new', ['file' => $this->file($rows), 'apply' => true, 'skip_errors' => true])
            ->assertOk()->assertJsonPath('created', 2)->assertJsonPath('updated', 1)->assertJsonPath('skipped', 1);

        $new = Article::query()->where('code', 'NIEUW.1')->firstOrFail();
        $this->assertSame('factor', $new->price_mode);
        $this->assertSame(850, $new->cost_price_cents);
        $this->assertSame(1530, $new->sale_price_cents);
        $this->assertSame($brand->id, $new->main_group_id);
        $this->assertSame('FAB-1', ArticleSupplier::query()->where('article_id', $new->id)->value('supplier_sku'));
        $this->assertSame(0, DB::table('shop_article_terms')->where('article_id', $new->id)->where('published', true)->count());
        $this->assertSame(1495, Article::query()->where('code', 'NIEUW.2')->value('sale_price_cents'));
        $existing = $article->refresh();
        $this->assertSame('Bestaand', $existing->name);
        $this->assertSame(1200, $existing->cost_price_cents);
    }

    public function test_a_file_with_the_older_headings_of_the_supplier_is_still_read(): void
    {
        $this->category();
        $this->supplier()->forceFill(['code' => 'L1'])->save();
        $this->actingAs(User::factory()->admin()->create());
        $older = array_map(static fn (string $heading): string => ['Nummer leverancier' => 'Leveranciersnummer', 'Leverancierscode' => 'Artikelcode leverancier'][$heading] ?? $heading, self::HEADER);
        $cells = $this->good('NIEUW.1', ['Nummer leverancier' => 'L1', 'Leverancierscode' => 'LEV-1']);
        $file = UploadedFile::fake()->createWithContent('nieuw.xlsx', (new XlsxWriter)->build([['name' => 'Artikelen', 'header' => $older, 'rows' => [array_map(static fn (string $heading): string => $cells[$heading] ?? '', self::HEADER)]]]));

        $this->postJson('/api/articles/import-new', ['file' => $file, 'apply' => true])->assertOk()->assertJsonPath('created', 1);
        $this->assertSame('LEV-1', ArticleSupplier::query()->value('supplier_sku'));
    }

    public function test_a_column_with_the_name_of_the_supplier_is_not_read_as_its_number(): void
    {
        $this->category();
        $this->supplier()->forceFill(['code' => 'L1'])->save();
        $this->actingAs(User::factory()->admin()->create());
        foreach (['Leveranciersnummer', 'Nummer leverancier', 'Leverancier (nummer)'] as $index => $heading) {
            $cells = ['Leverancier' => 'Naam van de leverancier', $heading => 'L1', ...array_diff_key($this->good('NIEUW.'.$index, ['Leverancierscode' => 'LEV-'.$index]), ['Nummer leverancier' => ''])];
            $file = UploadedFile::fake()->createWithContent('nieuw.xlsx', (new XlsxWriter)->build([['name' => 'Artikelen', 'header' => array_keys($cells), 'rows' => [array_values($cells)]]]));

            $this->postJson('/api/articles/import-new', ['file' => $file, 'apply' => true])->assertOk()->assertJsonPath('created', 1);
        }
        $this->assertSame(3, ArticleSupplier::query()->count());
    }

    public function test_errors_come_as_excel(): void
    {
        $this->category();
        $this->actingAs(User::factory()->admin()->create());

        $response = $this->post('/api/articles/import-new', ['file' => $this->file([$this->good('FOUT.1', ['Eenheid' => 'onbekend'])]), 'errors' => '1'])->assertOk();

        $table = (new XlsxReader)->read((string) $response->getContent());
        $this->assertSame(['Regel', 'Artikelcode', 'Omschrijving', 'Reden'], $table['headers']);
        $this->assertCount(1, $table['rows']);
    }

    public function test_a_price_for_an_existing_article_group_is_refused(): void
    {
        $group = new Article;
        $group->forceFill(['code' => 'GRP.1', 'name' => 'Groep', 'unit' => 'st', 'vat_rate' => 21, 'is_group' => true])->save();
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/articles/import-new', ['file' => $this->file([$this->good('GRP.1')])])->assertOk()
            ->assertJsonPath('counts.fout', 1)
            ->assertJsonPath('rows.0.problems.0', 'Een artikelgroep heeft geen eigen Inkoopprijs excl. btw.');
        $this->assertNull($group->refresh()->cost_price_cents);
    }

    public function test_a_new_purchase_price_replaces_a_planned_one(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $this->category();
        $article = new Article;
        $article->forceFill(['code' => 'BEST.1', 'name' => 'Bestaand', 'unit' => 'st', 'vat_rate' => 21, 'cost_price_cents' => 1000])->save();
        app(ArticleCostChanges::class)->schedule($article->id, 1100, now()->addWeek()->toDateString(), $user->id);

        $this->postJson('/api/articles/import-new', ['file' => $this->file([$this->good('BEST.1', ['Inkoopprijs excl. btw' => '12,00'])]), 'apply' => true])->assertOk()->assertJsonPath('updated', 1);

        $this->assertSame(1200, $article->refresh()->cost_price_cents);
        $this->assertSame(0, ArticleCostChange::query()->count());
    }
}
