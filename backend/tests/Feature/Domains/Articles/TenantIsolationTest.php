<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Brand;
use App\Domains\Articles\Category;
use App\Domains\Articles\Kind;
use App\Domains\Articles\Media\ArticleDocument;
use App\Domains\Articles\Media\ArticleImage;
use App\Domains\Articles\Unit;
use App\Domains\Suppliers\Supplier;
use App\Domains\Webshop\ShopArticleTerms;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Spreadsheet\XlsxWriter;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * A second organisation must stay invisible (ADR 0011): every route group of Articles and Suppliers answers 404 for an
 * id of another tenant, lists never show its rows, and a foreign id in a body is refused.
 */
final class TenantIsolationTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    private Tenant $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->other = Tenant::query()->create(['name' => 'Andere organisatie']);
        $this->actingAs(User::factory()->admin()->create());
    }

    /**
     * Creates a row of another organisation.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  TModel  $model
     * @param  array<string, mixed>  $values
     * @return TModel
     */
    private function foreign($model, array $values)
    {
        $model->forceFill(['tenant_id' => $this->other->id, ...$values])->save();

        return $model;
    }

    private function foreignArticle(string $code = 'ANDERS.1'): Article
    {
        return $this->foreign(new Article, ['code' => $code, 'name' => 'Artikel van een ander', 'unit' => 'st', 'vat_rate' => 21]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function body(array $extra = []): array
    {
        return $this->articleInput($extra);
    }

    public function test_article_routes_with_an_id_of_another_tenant_are_404(): void
    {
        $article = $this->foreignArticle();
        $id = $article->id;
        $this->foreign(new ArticleImage, ['article_id' => $id, 'name' => 'x', 'mime' => 'image/png', 'width' => 1, 'height' => 1, 'size_bytes' => 1, 'content_hash' => 'a', 'data' => 'x']);
        $document = $this->foreign(new ArticleDocument, ['article_id' => $id, 'name' => 'x.pdf', 'size_bytes' => 1, 'content_hash' => 'b', 'public' => false, 'data' => 'x']);

        $this->getJson("/api/articles/{$id}")->assertNotFound();
        $this->putJson("/api/articles/{$id}", $this->body())->assertNotFound();
        $this->deleteJson("/api/articles/{$id}")->assertNotFound();
        $this->postJson("/api/articles/{$id}/archive")->assertNotFound();
        $this->postJson("/api/articles/{$id}/restore")->assertNotFound();
        $this->postJson("/api/articles/{$id}/sub-items", [])->assertNotFound();
        $this->postJson("/api/articles/{$id}/change-code", ['code' => 'NIEUW.1'])->assertNotFound();
        $this->postJson("/api/articles/{$id}/link-items", [])->assertNotFound();
        $this->postJson("/api/articles/{$id}/regroup", [])->assertNotFound();
        $this->postJson("/api/articles/{$id}/copy", [])->assertNotFound();
        $this->putJson("/api/articles/{$id}/sub-value", ['value' => '10 meter'])->assertNotFound();
        $this->putJson("/api/articles/{$id}/name", ['name' => 'Nieuwe naam'])->assertNotFound();
        $this->putJson("/api/articles/{$id}/sub-items/order", ['ids' => []])->assertNotFound();
        $this->putJson("/api/articles/{$id}/aliases", ['aliases' => []])->assertNotFound();
        $this->putJson("/api/articles/{$id}/suppliers", ['suppliers' => []])->assertNotFound();
        $this->putJson("/api/articles/{$id}/packagings", ['packagings' => []])->assertNotFound();
        $this->getJson("/api/articles/{$id}/media")->assertNotFound();
        $this->getJson("/api/articles/{$id}/image")->assertNotFound();
        $this->deleteJson("/api/articles/{$id}/images/{$id}")->assertNotFound();
        $this->putJson("/api/articles/{$id}/images/order", ['ids' => [$id]])->assertNotFound();
        $this->getJson("/api/articles/{$id}/documents/{$document->id}")->assertNotFound();
        $this->patchJson("/api/articles/{$id}/documents/{$document->id}", ['public' => true])->assertNotFound();
        $this->deleteJson("/api/articles/{$id}/documents/{$document->id}")->assertNotFound();
        $this->assertNotNull(Article::query()->withoutGlobalScopes()->find($id), 'the foreign article is untouched');
    }

    public function test_bulk_image_counts_an_id_of_another_tenant_as_unknown_and_leaves_it_alone(): void
    {
        $foreign = $this->foreignArticle('ANDERS.2');
        $own = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'EIGEN.1'])));

        $response = $this->post('/api/articles/bulk-image', ['ids' => [$own, $foreign->id], 'image' => UploadedFile::fake()->image('a.png', 20, 20)], ['Accept' => 'application/json'])->assertOk();
        $response->assertJsonPath('done', 1)->assertJsonPath('unknown', 1);
        $this->assertSame(0, ArticleImage::query()->withoutGlobalScopes()->where('article_id', $foreign->id)->count());
    }

    public function test_a_document_of_another_tenant_cannot_be_reached_through_an_own_article(): void
    {
        $own = $this->articleOf('OWN.1');
        $foreignDocument = $this->foreign(new ArticleDocument, ['article_id' => $this->foreignArticle()->id, 'name' => 'x.pdf', 'size_bytes' => 1, 'content_hash' => 'c', 'public' => false, 'data' => 'x']);

        $this->getJson("/api/articles/{$own->id}/documents/{$foreignDocument->id}")->assertNotFound();
        $this->deleteJson("/api/articles/{$own->id}/documents/{$foreignDocument->id}")->assertNotFound();
    }

    private function articleOf(string $code): Article
    {
        $article = new Article;
        $article->forceFill(['code' => $code, 'name' => 'Eigen artikel', 'unit' => 'st', 'vat_rate' => 21])->save();

        return $article;
    }

    public function test_lists_and_the_catalogue_never_show_rows_of_another_tenant(): void
    {
        $this->articleOf('OWN.1');
        $this->foreignArticle('ANDERS.2');
        $root = $this->foreign(new Category, ['name' => 'Vreemde hoofdcategorie', 'level' => 1]);
        $this->foreign(new Category, ['name' => 'Vreemde categorie', 'level' => 2, 'parent_id' => $root->id]);
        $brand = $this->foreign(new Brand, ['code' => 'VR', 'name' => 'Vreemd merk']);
        $this->foreign(new Kind, ['code' => 'VK', 'name' => 'Vreemde soort', 'main_group_id' => $brand->id]);
        $this->foreign(new Unit, ['name' => 'vreemd']);
        $this->foreign(new Supplier, ['name' => 'Vreemde leverancier']);

        $codes = array_column((array) $this->getJson('/api/articles')->assertOk()->json('data'), 'code');
        $this->assertSame(['OWN.1'], $codes);
        $catalogue = $this->getJson('/api/articles/catalogue')->assertOk()->getContent();
        $this->assertIsString($catalogue);
        foreach (['Vreemd', 'vreemd', 'ANDERS'] as $word) {
            $this->assertStringNotContainsString($word, $catalogue);
        }
        $this->getJson('/api/articles?q=ANDERS')->assertOk()->assertJsonPath('total', 0);
        $suppliers = $this->getJson('/api/suppliers')->assertOk()->getContent();
        $this->assertIsString($suppliers);
        $this->assertStringNotContainsString('Vreemde', $suppliers);
    }

    public function test_catalogue_management_routes_with_an_id_of_another_tenant_are_404(): void
    {
        $root = $this->foreign(new Category, ['name' => 'Vreemd', 'level' => 1]);
        $brand = $this->foreign(new Brand, ['code' => 'VR', 'name' => 'Vreemd merk']);
        $kind = $this->foreign(new Kind, ['code' => 'VK', 'name' => 'Vreemde soort']);
        $unit = $this->foreign(new Unit, ['name' => 'vreemd']);

        $this->putJson("/api/articles/categories/{$root->id}", ['name' => 'Nieuw'])->assertNotFound();
        $this->deleteJson("/api/articles/categories/{$root->id}")->assertNotFound();
        $this->putJson("/api/articles/brands/{$brand->id}", ['code' => 'XX', 'name' => 'Nieuw'])->assertNotFound();
        $this->deleteJson("/api/articles/brands/{$brand->id}")->assertNotFound();
        $this->putJson("/api/articles/kinds/{$kind->id}", ['code' => 'XK', 'name' => 'Nieuw'])->assertNotFound();
        $this->deleteJson("/api/articles/kinds/{$kind->id}")->assertNotFound();
        $this->deleteJson("/api/articles/units/{$unit->id}")->assertNotFound();
    }

    public function test_a_foreign_id_in_a_body_is_refused(): void
    {
        $own = $this->articleOf('OWN.1');
        $root = $this->foreign(new Category, ['name' => 'Vreemd', 'level' => 1]);
        $second = $this->foreign(new Category, ['name' => 'Vreemd 2', 'level' => 2, 'parent_id' => $root->id]);
        $supplier = $this->foreign(new Supplier, ['name' => 'Vreemde leverancier']);

        $this->postJson('/api/articles', [...$this->body(), 'category_id' => $second->id])->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $this->putJson("/api/articles/{$own->id}/suppliers", ['suppliers' => [['supplier_id' => $supplier->id, 'supplier_sku' => 'x', 'order_qty' => 1, 'preferred' => true]]])->assertUnprocessable();
    }

    public function test_supplier_routes_with_an_id_of_another_tenant_are_404(): void
    {
        $id = $this->foreign(new Supplier, ['name' => 'Vreemde leverancier'])->id;

        $this->getJson("/api/suppliers/{$id}")->assertNotFound();
        $this->putJson("/api/suppliers/{$id}", ['name' => 'Anders'])->assertNotFound();
        $this->postJson("/api/suppliers/{$id}/archive")->assertNotFound();
        $this->postJson("/api/suppliers/{$id}/restore")->assertNotFound();
        $this->deleteJson("/api/suppliers/{$id}")->assertNotFound();
        $this->assertNotNull(Supplier::query()->withoutGlobalScopes()->find($id));
    }

    public function test_bulk_supplier_takes_no_supplier_or_article_of_another_tenant(): void
    {
        $own = $this->articleOf('EIGEN.1');
        $foreign = $this->foreignArticle('ANDERS.9');
        $supplier = Supplier::query()->create(['name' => 'Eigen']);
        $theirs = $this->foreign(new Supplier, ['name' => 'Vreemde leverancier'])->id;

        $this->postJson('/api/articles/bulk-supplier', ['ids' => [$own->id], 'supplier_id' => $theirs, 'mode' => 'add'])->assertUnprocessable();
        $this->postJson('/api/articles/bulk-supplier', ['ids' => [$own->id, $foreign->id], 'supplier_id' => $supplier->id, 'mode' => 'add'])->assertOk()->assertJsonPath('done', 1);
    }

    public function test_the_same_code_may_exist_in_another_tenant(): void
    {
        $this->foreignArticle('GEDEELD.1');

        $this->postJson('/api/articles', $this->body(['code' => 'GEDEELD.1']))->assertCreated();
        $this->assertSame(1, Article::query()->where('code', 'GEDEELD.1')->count());
        $this->assertSame(2, Article::query()->withoutGlobalScopes()->where('code', 'GEDEELD.1')->count());
    }

    public function test_export_and_import_only_see_the_own_organisation(): void
    {
        $this->foreignArticle('ANDERS.9');
        $own = $this->articleOf('EIGEN.1');

        $export = (string) $this->get('/api/articles/export')->assertOk()->getContent();
        $table = (new XlsxReader)->read($export);
        $this->assertSame(['EIGEN.1'], array_column(array_column($table['rows'], 'cells'), 0));

        // A code of the other organisation is simply new here: nothing of theirs is shown or changed.
        $this->category();
        $file = UploadedFile::fake()->createWithContent('a.xlsx', (new XlsxWriter)->build([
            ['name' => 'Artikelen', 'header' => ['Code', 'Naam', 'Eenheid', 'Categorie'], 'rows' => [['ANDERS.9', 'Nieuw hier', 'st', 'Beregening > Sproeiers']]],
        ]));
        $this->postJson('/api/articles/import', ['file' => $file, 'apply' => true])->assertOk()->assertJsonPath('created', 1);
        $this->assertSame('Artikel van een ander', Article::query()->withoutGlobalScopes()->where('tenant_id', $this->other->id)->where('code', 'ANDERS.9')->value('name'));
        $this->assertSame($own->id, Article::query()->where('code', 'EIGEN.1')->value('id'));
    }

    public function test_brands_and_suppliers_of_another_organisation_are_not_in_the_article_file(): void
    {
        $this->articleOf('EIGEN.1');
        $this->foreign(new Brand, ['name' => 'Merk elders', 'code' => 'ME']);
        $this->foreign(new Supplier, ['name' => 'Leverancier elders']);
        $this->foreign(new ShopArticleTerms, ['article_id' => $this->foreignArticle()->id, 'brand' => 'Los merk elders']);

        $this->getJson('/api/articles/export/choices')->assertOk()->assertJsonPath('brands', []);
        $choices = (new XlsxReader)->read((string) $this->get('/api/articles/export')->assertOk()->getContent(), 5000, 'Keuzes');
        $this->assertStringNotContainsString('elders', json_encode($choices, JSON_THROW_ON_ERROR));
        $file = UploadedFile::fake()->createWithContent('a.xlsx', (new XlsxWriter)->build([
            ['name' => 'Artikelen', 'header' => ['Code', 'Merk'], 'rows' => [['EIGEN.1', 'Merk elders']]],
            ['name' => 'Leveranciers', 'header' => ['Code', 'Leverancier'], 'rows' => [['EIGEN.1', 'Leverancier elders'], ['ANDERS.1', 'Leverancier elders']]],
        ]));
        $this->postJson('/api/articles/import', ['file' => $file])->assertOk()->assertJsonPath('counts.fout', 2)->assertJsonPath('counts.wijzigt', 0);
    }
}
