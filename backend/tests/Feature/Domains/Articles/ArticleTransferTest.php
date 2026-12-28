<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleCostHistory;
use App\Domains\Articles\Bulk\ArticleCostChange;
use App\Domains\Articles\Bulk\ArticleCostChanges;
use App\Domains\Articles\Transfer\ArticleImport;
use App\Domains\Webshop\ShippingClasses\ShippingClasses;
use App\Domains\Webshop\ShopArticleTerms;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Support\ExcelSaved;
use Tests\TestCase;

/**
 * Excel export and import of articles (ADR 0042): rights, file errors, preview, writing, and a round trip.
 */
final class ArticleTransferTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    /**
     * @param  list<array<string, string>>  $rows
     */
    private function file(array $rows): UploadedFile
    {
        $header = [];
        foreach ($rows as $row) {
            foreach (array_keys($row) as $key) {
                $header[$key] = $key;
            }
        }
        $header = array_values($header);
        $table = array_map(static fn (array $row): array => array_map(static fn (string $key): string => $row[$key] ?? '', $header), $rows);

        return UploadedFile::fake()->createWithContent('artikelen.xlsx', (new XlsxWriter)->build([['name' => 'Artikelen', 'header' => $header, 'rows' => $table]]));
    }

    private function article(string $code, string $name = 'Artikel'): Article
    {
        $article = new Article;
        $article->forceFill(['code' => $code, 'name' => $name, 'unit' => 'st', 'vat_rate' => 21, 'cost_price_cents' => 1000, 'sale_price_cents' => 1500])->save();

        return $article;
    }

    public function test_guest_gets_401_and_user_without_voorraad_gets_403(): void
    {
        $this->getJson('/api/articles/export')->assertUnauthorized();
        $this->getJson('/api/articles/import/template')->assertUnauthorized();
        $this->postJson('/api/articles/import')->assertUnauthorized();

        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson('/api/articles/export')->assertForbidden();
        $this->getJson('/api/articles/import/template')->assertForbidden();
        $this->postJson('/api/articles/import', ['file' => $this->file([['Code' => 'A']])])->assertForbidden();
    }

    public function test_template_is_an_excel_file_with_headings_only(): void
    {
        $this->actingAs(User::factory()->staff()->create());

        $response = $this->get('/api/articles/import/template')->assertOk();

        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('content-type'));
        $this->assertStringStartsWith('PK', (string) $response->getContent());
        $this->assertStringContainsString('artikelen-voorbeeld.xlsx', (string) $response->headers->get('content-disposition'));
    }

    public function test_missing_wrong_or_headless_file_gives_422(): void
    {
        $this->actingAs(User::factory()->staff()->create());

        $this->postJson('/api/articles/import', [])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->postJson('/api/articles/import', ['file' => UploadedFile::fake()->createWithContent('a.xlsx', 'code;naam')])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->postJson('/api/articles/import', ['file' => $this->file([['Naam' => 'Zonder code']])])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_preview_shows_new_changed_unchanged_and_wrong_rows_and_writes_nothing(): void
    {
        $this->article('OUD.1', 'Oude naam');
        $this->article('GELIJK.1', 'Gelijk');
        $this->category();
        $this->actingAs(User::factory()->admin()->create());

        $response = $this->postJson('/api/articles/import', ['file' => $this->file([
            ['Code' => 'NIEUW.1', 'Naam' => 'Nieuw', 'Eenheid' => 'st', 'Verkoopprijs (€)' => '12,50', 'Categorie' => 'Beregening > Sproeiers'],
            ['Code' => 'oud.1', 'Naam' => 'Nieuwe naam'],
            ['Code' => 'GELIJK.1', 'Naam' => 'Gelijk'],
            ['Code' => 'FOUT.1', 'Naam' => 'Zonder eenheid'],
            ['Code' => 'NIEUW.1', 'Naam' => 'Dubbel', 'Eenheid' => 'st'],
            ['Code' => '', 'Naam' => 'Zonder code'],
        ])])->assertOk();

        $response->assertJsonPath('counts', ['nieuw' => 1, 'wijzigt' => 1, 'ongewijzigd' => 1, 'fout' => 3]);
        $this->assertSame(['nieuw', 'wijzigt', 'ongewijzigd', 'fout', 'fout', 'fout'], array_column((array) $response->json('rows'), 'status'));
        $this->assertSame('Naam', $response->json('rows.1.changes.0.label'));
        $this->assertSame(0, Article::query()->where('code', 'NIEUW.1')->count());
        $this->assertSame('Oude naam', Article::query()->where('code', 'OUD.1')->value('name'));
    }

    public function test_apply_writes_good_rows_and_refuses_wrong_ones_unless_skipped(): void
    {
        $existing = $this->article('OUD.1', 'Oude naam');
        $category = $this->category();
        $this->actingAs(User::factory()->admin()->create());
        $rows = [
            ['Code' => 'NIEUW.1', 'Naam' => 'Nieuw', 'Eenheid' => 'st', 'Verkoopprijs (€)' => '12,50', 'Inkoopprijs (€)' => '€ 8.25', 'Categorie' => 'Beregening > Sproeiers', 'Oude nummers' => '123;ABC', 'Voorraadbeheer' => 'nee'],
            ['Code' => 'OUD.1', 'Naam' => 'Nieuwe naam', 'Btw %' => '9'],
            ['Code' => 'FOUT.1', 'Naam' => 'Zonder eenheid'],
        ];

        $this->postJson('/api/articles/import', ['file' => $this->file($rows), 'apply' => true])
            ->assertStatus(409)->assertJsonPath('counts.fout', 1);
        $this->assertSame(0, Article::query()->where('code', 'NIEUW.1')->count());

        $this->postJson('/api/articles/import', ['file' => $this->file($rows), 'apply' => true, 'skip_errors' => true])
            ->assertOk()->assertJsonPath('created', 1)->assertJsonPath('updated', 1)->assertJsonPath('skipped', 1);

        $new = Article::query()->where('code', 'NIEUW.1')->firstOrFail();
        $this->assertSame(1250, $new->sale_price_cents);
        $this->assertSame(825, $new->cost_price_cents);
        $this->assertSame($category->id, $new->category_id);
        $this->assertFalse($new->stock_managed);
        $this->assertEqualsCanonicalizing(['123', 'ABC'], $new->aliases()->pluck('alias')->all());
        $existing->refresh();
        $this->assertSame('Nieuwe naam', $existing->name);
        $this->assertSame(9, $existing->vat_rate);
        $this->assertSame(1000, $existing->cost_price_cents);
    }

    public function test_row_problems_are_reported_per_row(): void
    {
        $this->article('TAKEN.1');
        $this->article('OTHER.1');
        $this->actingAs(User::factory()->admin()->create());

        $response = $this->postJson('/api/articles/import', ['file' => $this->file([
            ['Code' => 'A B', 'Naam' => 'Spatie', 'Eenheid' => 'st'],
            ['Code' => 'TAKEN.2', 'Naam' => 'Prijs', 'Eenheid' => 'st', 'Verkoopprijs (€)' => '1,234'],
            ['Code' => 'TAKEN.3', 'Naam' => 'Eenheid', 'Eenheid' => 'bestaatniet'],
            ['Code' => 'TAKEN.4', 'Naam' => 'Categorie', 'Eenheid' => 'st', 'Categorie' => 'Bestaat > Niet'],
            ['Code' => 'TAKEN.5', 'Naam' => 'Oud nummer', 'Eenheid' => 'st', 'Oude nummers' => 'OTHER.1'],
            ['Code' => 'TAKEN.6', 'Naam' => 'Factor', 'Eenheid' => 'st', 'Prijsmodus' => 'factor'],
            ['Code' => 'TAKEN.7', 'Naam' => 'Btw', 'Eenheid' => 'st', 'Btw %' => '19'],
            ['Code' => 'TAKEN.1', 'Naam' => 'Bestaat al, andere hoofdletters', 'Verkoopprijs (€)' => 'abc'],
        ])])->assertOk();

        $this->assertSame(8, $response->json('counts.fout'));
        foreach ((array) $response->json('rows') as $row) {
            $row = (array) $row;
            $this->assertNotSame([], $row['problems'], 'line '.json_encode($row['line']));
        }
    }

    public function test_group_and_sub_article_rules(): void
    {
        $group = new Article;
        $group->forceFill(['code' => 'GRP.1', 'name' => 'Groep', 'unit' => 'st', 'vat_rate' => 21, 'is_group' => true, 'options' => [['name' => 'Maat', 'values' => ['1', '2']]]])->save();
        $sub = new Article;
        $sub->forceFill(['code' => 'GRP.1.1', 'name' => 'Sub', 'unit' => 'st', 'vat_rate' => 21, 'group_id' => $group->id, 'sub_values' => ['1']])->save();
        $this->actingAs(User::factory()->admin()->create());

        $response = $this->postJson('/api/articles/import', ['file' => $this->file([
            ['Code' => 'GRP.1', 'Naam' => 'Groep nieuw', 'Verkoopprijs (€)' => '5'],
            ['Code' => 'GRP.1.1', 'Naam' => 'Sub nieuw', 'Btw %' => '9'],
            ['Code' => 'GRP.1.1', 'Naam' => 'Sub nogmaals'],
        ])])->assertOk();

        $this->assertSame(['fout', 'fout', 'fout'], array_column((array) $response->json('rows'), 'status'));

        $this->postJson('/api/articles/import', ['file' => $this->file([['Code' => 'GRP.1', 'Naam' => 'Groep nieuw', 'Btw %' => '9']]), 'apply' => true])->assertOk();
        $this->assertSame(9, $sub->refresh()->vat_rate);
    }

    public function test_export_and_import_round_trip_changes_nothing(): void
    {
        $this->category();
        $article = $this->article('RT.1', 'Rondje');
        $article->forceFill(['sale_price_cents' => 1495, 'business_price_cents' => 1300, 'weight_grams' => 250, 'price_factor' => '1.2500', 'unit_content' => '2.5000', 'description' => 'Tekst'])->save();
        $article->aliases()->create(['alias' => 'OUD-9', 'kind' => 'oud']);
        $this->actingAs(User::factory()->staff()->create());

        $export = $this->get('/api/articles/export')->assertOk();
        $this->assertStringContainsString('artikelen-', (string) $export->headers->get('content-disposition'));
        $content = (string) $export->getContent();
        $table = (new XlsxReader)->read($content);
        $this->assertContains('Code', $table['headers']);
        $this->assertSame('RT.1', $table['rows'][0]['cells'][0]);

        $preview = $this->postJson('/api/articles/import', ['file' => UploadedFile::fake()->createWithContent('artikelen.xlsx', $content)])->assertOk();
        $preview->assertJsonPath('counts', ['nieuw' => 0, 'wijzigt' => 0, 'ongewijzigd' => 1, 'fout' => 0]);
        $this->assertSame([], $preview->json('unknown'));
    }

    public function test_an_exported_article_group_and_its_sub_articles_import_without_errors(): void
    {
        $group = new Article;
        $group->forceFill(['code' => 'GRP.1', 'name' => 'Groep', 'unit' => 'st', 'vat_rate' => 21, 'is_group' => true, 'options' => [['name' => 'Maat', 'values' => ['1', '2']]]])->save();
        $sub = new Article;
        $sub->forceFill(['code' => 'GRP.1.1', 'name' => 'Sub', 'unit' => 'st', 'vat_rate' => 21, 'group_id' => $group->id, 'sub_values' => ['1'], 'sale_price_cents' => 1500])->save();
        $this->actingAs(User::factory()->staff()->create());

        $content = (string) $this->get('/api/articles/export')->assertOk()->getContent();
        $preview = $this->postJson('/api/articles/import', ['file' => UploadedFile::fake()->createWithContent('artikelen.xlsx', $content)])->assertOk();

        $preview->assertJsonPath('counts.fout', 0);
    }

    public function test_export_has_the_shop_search_keywords_column(): void
    {
        $this->category();
        $with = $this->article('KW.1', 'Met zoekwoorden');
        $this->article('KW.2', 'Zonder');
        (new ShopArticleTerms)->forceFill(['article_id' => $with->id, 'keywords' => 'tuinslang, waterslang'])->save();
        $this->actingAs(User::factory()->staff()->create());

        $content = (string) $this->get('/api/articles/export')->assertOk()->getContent();
        $table = (new XlsxReader)->read($content);
        $column = array_search('Zoekwoorden', $table['headers'], true);
        $this->assertIsInt($column);
        $byCode = [];
        foreach ($table['rows'] as $row) {
            $byCode[$row['cells'][0]] = $row['cells'][$column] ?? '';
        }
        $this->assertSame('tuinslang, waterslang', $byCode['KW.1']);
        $this->assertSame('', $byCode['KW.2']);

        // The file reads back without the column being reported as unknown or changing anything.
        $preview = $this->postJson('/api/articles/import', ['file' => UploadedFile::fake()->createWithContent('artikelen.xlsx', $content)])->assertOk();
        $this->assertSame([], $preview->json('unknown'));
        $preview->assertJsonPath('counts.wijzigt', 0);
    }

    public function test_the_keywords_column_is_imported_cleaned_and_shown_as_a_change(): void
    {
        $this->category();
        $existing = $this->article('KW.3', 'Pressflow');
        (new ShopArticleTerms)->forceFill(['article_id' => $existing->id, 'keywords' => 'pressflow'])->save();
        $this->article('KW.4', 'Leeg');
        $this->actingAs(User::factory()->admin()->create());

        $rows = [
            ['Code' => 'KW.3', 'Zoekwoorden' => ' presflo ,drukschakelaar,, Presflo '],
            ['Code' => 'KW.4', 'Zoekwoorden' => ''],
            ['Code' => 'KW.5', 'Naam' => 'Nieuw', 'Eenheid' => 'st', 'Verkoopprijs (€)' => '12,50', 'Inkoopprijs (€)' => '8,25', 'Categorie' => 'Beregening > Sproeiers', 'Zoekwoorden' => 'nieuw woord'],
        ];
        $preview = $this->postJson('/api/articles/import', ['file' => $this->file($rows)])->assertOk();
        $preview->assertJsonPath('counts.nieuw', 1)->assertJsonPath('counts.wijzigt', 1)->assertJsonPath('counts.ongewijzigd', 1);
        $changes = $preview->json('rows.0.changes');
        $this->assertIsArray($changes);
        $this->assertContains(['field' => 'keywords', 'label' => 'Zoekwoorden', 'from' => 'pressflow', 'to' => 'presflo, drukschakelaar'], $changes);

        $this->postJson('/api/articles/import', ['file' => $this->file($rows), 'apply' => true])->assertOk();
        $this->assertSame('presflo, drukschakelaar', ShopArticleTerms::query()->where('article_id', $existing->id)->value('keywords'));
        $this->assertNull(ShopArticleTerms::query()->where('article_id', Article::query()->where('code', 'KW.4')->value('id'))->value('keywords'));
        $this->assertSame('nieuw woord', ShopArticleTerms::query()->where('article_id', Article::query()->where('code', 'KW.5')->value('id'))->value('keywords'));

        $long = $this->postJson('/api/articles/import', ['file' => $this->file([['Code' => 'KW.3', 'Zoekwoorden' => implode(', ', array_map(static fn (int $number): string => 'woord'.$number, range(1, 100)))]])]);
        $long->assertJsonPath('counts.fout', 1);
    }

    public function test_the_shipping_class_column_is_exported_and_imported(): void
    {
        $this->category();
        $this->actingAs(User::factory()->staff()->create());
        $classes = array_column(app(ShippingClasses::class)->all(), 'id', 'name');
        $with = $this->article('SC.1', 'Met klasse');
        $with->forceFill(['shipping_class_id' => $classes['Europallet']])->save();
        $this->article('SC.2', 'Volgt');
        $this->article('SC.3', 'Wordt leeg')->forceFill(['shipping_class_id' => $classes['Blokpallet']])->save();

        $content = (string) $this->get('/api/articles/export')->assertOk()->getContent();
        $table = (new XlsxReader)->read($content);
        $column = array_search('Verzendklasse', $table['headers'], true);
        $this->assertIsInt($column);
        $byCode = [];
        foreach ($table['rows'] as $row) {
            $byCode[$row['cells'][0]] = $row['cells'][$column] ?? '';
        }
        $this->assertSame('Europallet', $byCode['SC.1']);
        // TAK-0153: an article without a class is automatic by default.
        $this->assertSame('automatisch', $byCode['SC.2']);

        // The file reads back without the column being reported as unknown or changing anything.
        $preview = $this->postJson('/api/articles/import', ['file' => UploadedFile::fake()->createWithContent('artikelen.xlsx', $content)])->assertOk();
        $this->assertSame([], $preview->json('unknown'));
        $preview->assertJsonPath('counts.wijzigt', 0);

        $rows = [
            ['Code' => 'SC.1', 'Verzendklasse' => 'blokpallet'],
            ['Code' => 'SC.2', 'Verzendklasse' => 'Europallet'],
            ['Code' => 'SC.3', 'Verzendklasse' => 'volgt'],
        ];
        $plan = $this->postJson('/api/articles/import', ['file' => $this->file($rows)])->assertOk();
        $plan->assertJsonPath('counts.wijzigt', 3);
        $changes = $plan->json('rows.0.changes');
        $this->assertIsArray($changes);
        $this->assertContains(['field' => 'shipping_class', 'label' => 'Verzendklasse', 'from' => 'Europallet', 'to' => 'Blokpallet'], $changes);

        $this->postJson('/api/articles/import', ['file' => $this->file($rows), 'apply' => true])->assertOk();
        $this->assertSame($classes['Blokpallet'], Article::query()->where('code', 'SC.1')->value('shipping_class_id'));
        $this->assertSame($classes['Europallet'], Article::query()->where('code', 'SC.2')->value('shipping_class_id'));
        $this->assertNull(Article::query()->where('code', 'SC.3')->value('shipping_class_id'));
        $this->assertFalse(Article::query()->where('code', 'SC.3')->firstOrFail()->shipping_class_auto);
        $this->postJson('/api/articles/import', ['file' => $this->file([['Code' => 'SC.3', 'Verzendklasse' => 'Automatisch']]), 'apply' => true])->assertOk();
        $this->assertTrue(Article::query()->where('code', 'SC.3')->firstOrFail()->shipping_class_auto);

        $this->postJson('/api/articles/import', ['file' => $this->file([['Code' => 'SC.1', 'Verzendklasse' => 'Bestaat niet']])])
            ->assertOk()->assertJsonPath('counts.fout', 1);
        // An empty cell leaves the class alone.
        $this->postJson('/api/articles/import', ['file' => $this->file([['Code' => 'SC.2', 'Verzendklasse' => '']]), 'apply' => true])->assertOk();
        $this->assertSame($classes['Europallet'], Article::query()->where('code', 'SC.2')->value('shipping_class_id'));
    }

    public function test_unknown_columns_are_reported_not_used(): void
    {
        $this->actingAs(User::factory()->staff()->create());

        $this->postJson('/api/articles/import', ['file' => $this->file([['Code' => 'X.1', 'Naam' => 'X', 'Eenheid' => 'st', 'Kleur' => 'rood']])])
            ->assertOk()->assertJsonPath('unknown', ['Kleur']);
    }

    public function test_cents_parse_without_float_errors(): void
    {
        $this->assertSame(1250, ArticleImport::cents('12,50'));
        $this->assertSame(1250, ArticleImport::cents('12.5'));
        $this->assertSame(123456, ArticleImport::cents('€ 1.234,56'));
        $this->assertSame(1, ArticleImport::cents('0,01'));
        $this->assertNull(ArticleImport::cents('1,234'));
        $this->assertNull(ArticleImport::cents('-1'));
        $this->assertNull(ArticleImport::cents('abc'));
    }

    public function test_a_composed_product_keeps_its_price_from_the_parts_and_its_fixed_amount(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput([
            'code' => 'SET.1', 'price_mode' => 'onderdelen', 'composition_fixed_cents' => 2500,
            'components' => [['article_id' => $this->article('DEEL.1')->id, 'quantity' => '2']],
        ]))->assertCreated());

        $this->postJson('/api/articles/import', ['file' => $this->file([['Code' => 'SET.1', 'Naam' => 'Andere naam']]), 'apply' => true])
            ->assertOk()->assertJsonPath('updated', 1);

        $article = Article::query()->findOrFail($id);
        $this->assertSame('Andere naam', $article->name);
        $this->assertSame(Article::PRICE_PARTS, $article->price_mode);
        $this->assertSame(2500, $article->composition_fixed_cents);
        $this->assertSame(5500, $article->sale_price_cents);
    }

    public function test_a_new_article_on_a_factor_gets_its_sale_price_and_an_existing_one_only_a_proposal(): void
    {
        $this->category('Beregening', 'Sproeiers', '2.0000');
        $existing = $this->article('OUD.1');
        $existing->forceFill(['price_mode' => 'factor', 'price_factor' => '2.0000'])->save();
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/articles/import', ['file' => $this->file([
            ['Code' => 'NIEUW.1', 'Naam' => 'Nieuw', 'Eenheid' => 'st', 'Categorie' => 'Beregening > Sproeiers', 'Inkoopprijs (€)' => '8,50', 'Prijsmodus' => 'factor'],
            ['Code' => 'OUD.1', 'Inkoopprijs (€)' => '20,00'],
        ]), 'apply' => true])->assertOk()->assertJsonPath('created', 1)->assertJsonPath('updated', 1);

        $this->assertSame(1700, Article::query()->where('code', 'NIEUW.1')->value('sale_price_cents'));
        $this->assertSame(1500, $existing->refresh()->sale_price_cents);
    }

    public function test_the_export_holds_every_article_once_when_there_are_more_than_one_page(): void
    {
        $this->manyArticles(503);
        $this->actingAs(User::factory()->admin()->create());

        $table = (new XlsxReader)->read((string) $this->get('/api/articles/export')->assertOk()->getContent());

        $codes = array_map(static fn (array $row): string => $row['cells'][0], $table['rows']);
        $this->assertSame(Article::query()->orderBy('code')->pluck('code')->all(), $codes);
    }

    public function test_an_export_saved_by_excel_comes_back_unchanged_with_its_prices_and_long_texts(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $description = trim(str_repeat('Een lange omschrijving. ', 70));
        $notes = trim(str_repeat('Een notitie. ', 145));
        $article = $this->article('PRIJS.1');
        $article->forceFill(['cost_price_cents' => 7, 'sale_price_cents' => 1495, 'description' => $description, 'notes' => $notes])->save();
        $second = $this->article('PRIJS.2');
        $second->forceFill(['cost_price_cents' => 855, 'sale_price_cents' => 1999])->save();

        $bytes = ExcelSaved::again((string) $this->get('/api/articles/export')->assertOk()->getContent());
        $file = static fn (): UploadedFile => UploadedFile::fake()->createWithContent('artikelen.xlsx', $bytes);

        $this->postJson('/api/articles/import', ['file' => $file()])->assertOk()->assertJsonPath('counts', ['nieuw' => 0, 'wijzigt' => 0, 'ongewijzigd' => 2, 'fout' => 0]);
        $this->postJson('/api/articles/import', ['file' => $file(), 'apply' => true])->assertOk();
        $this->assertSame([$description, $notes, 1495], [$article->refresh()->description, $article->notes, $article->sale_price_cents]);
    }

    public function test_an_imported_purchase_price_is_in_the_history_and_replaces_a_planned_one(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $this->category();
        $changed = $this->article('A.1');
        $same = $this->article('A.2');
        $plans = app(ArticleCostChanges::class);
        $plans->schedule($changed->id, 1100, now()->addWeek()->toDateString(), $user->id);
        $plans->schedule($same->id, 1100, now()->addWeek()->toDateString(), $user->id);

        $this->postJson('/api/articles/import', ['apply' => true, 'file' => $this->file([
            ['Code' => 'A.1', 'Inkoopprijs (€)' => '12,50'],
            ['Code' => 'A.2', 'Naam' => 'Andere naam', 'Inkoopprijs (€)' => '10,00'],
            ['Code' => 'A.3', 'Naam' => 'Nieuw', 'Eenheid' => 'st', 'Categorie' => 'Beregening > Sproeiers', 'Inkoopprijs (€)' => '3,00'],
        ])])->assertOk()->assertJsonPath('updated', 2)->assertJsonPath('created', 1);

        $history = ArticleCostHistory::query()->where('article_id', $changed->id)->get();
        $this->assertCount(1, $history);
        $this->assertSame([1000, 1250, 'import', $user->id], [$history[0]?->old_cost_price_cents, $history[0]?->cost_price_cents, $history[0]?->source, $history[0]?->created_by]);
        $this->assertSame(0, ArticleCostHistory::query()->where('article_id', $same->id)->count());
        $this->assertSame([$same->id], ArticleCostChange::query()->pluck('article_id')->all());
    }

    public function test_the_refusal_of_a_file_with_errors_has_a_code_so_the_screen_shows_the_reason(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/articles/import', ['file' => $this->file([['Code' => 'FOUT.1', 'Naam' => 'Zonder eenheid']]), 'apply' => true])
            ->assertConflict()->assertJsonPath('code', 'has_errors');
    }
}
