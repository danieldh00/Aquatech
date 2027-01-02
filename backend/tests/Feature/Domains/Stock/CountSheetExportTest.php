<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\Brand;
use App\Domains\Articles\Category;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The sheet to count with (Melding: TAK-0029): per category, with the columns the count import reads back in.
 */
final class CountSheetExportTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers;

    public function test_guest_401_and_without_right_403_and_unknown_category_404(): void
    {
        $this->getJson('/api/stock/count-sheet')->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson('/api/stock/count-sheet')->assertForbidden();
        $this->actingAs(User::factory()->staff()->create());
        $this->getJson('/api/stock/count-sheet?category='.Str::uuid7())->assertNotFound();
        $this->getJson('/api/stock/count-sheet?category=geen-uuid')->assertNotFound();
    }

    public function test_the_sheet_holds_the_counted_columns_of_one_category_and_reads_back_in(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $main = new Category;
        $main->forceFill(['name' => 'Beregening', 'level' => 1])->save();
        $second = new Category;
        $second->forceFill(['name' => 'Sproeiers', 'level' => 2, 'parent_id' => $main->id])->save();
        $other = new Category;
        $other->forceFill(['name' => 'Pompen', 'level' => 2, 'parent_id' => $main->id])->save();
        $this->article('A.1', 250, ['category_id' => $second->id]);
        $this->article('B.1', 100, ['category_id' => $other->id]);
        $this->article('C.1', 100, ['category_id' => $second->id, 'stock_managed' => false]);

        $response = $this->get('/api/stock/count-sheet?category='.$second->id)->assertOk();
        $table = (new XlsxReader)->read((string) $response->getContent());

        $this->assertContains('Geteld aantal', $table['headers']);
        $this->assertCount(1, $table['rows']);
        $this->assertSame('A.1', $table['rows'][0]['cells'][0]);
        $this->assertSame('Beregening > Sproeiers', $table['rows'][0]['cells'][2]);

        $all = (new XlsxReader)->read((string) $this->get('/api/stock/count-sheet')->assertOk()->getContent());
        $this->assertCount(2, $all['rows']);

        $content = (string) $response->getContent();
        $this->postJson('/api/stock/count-import', ['file' => UploadedFile::fake()->createWithContent('tellijst.xlsx', $content)])->assertOk()->assertJsonPath('counts.wijzigt', 0)->assertJsonPath('counts.fout', 0);
    }

    /** Melding: TAK-0675: a category gave only the sub-articles that carry it themselves. */
    public function test_a_sub_article_without_a_category_or_brand_follows_its_article_group(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $main = new Category;
        $main->forceFill(['name' => 'Leidingen', 'level' => 1])->save();
        $child = new Category;
        $child->forceFill(['name' => 'Koppelingen', 'level' => 2, 'parent_id' => $main->id])->save();
        $other = new Category;
        $other->forceFill(['name' => 'Pompen', 'level' => 1])->save();
        $brand = new Brand;
        $brand->forceFill(['code' => 'UD', 'name' => 'Merk'])->save();
        $group = $this->article('106', null, ['is_group' => true, 'category_id' => $child->id, 'main_group_id' => $brand->id]);
        $this->article('106.1', 100, ['group_id' => $group->id]);
        $this->article('106.2', 100, ['group_id' => $group->id, 'category_id' => $child->id, 'main_group_id' => $brand->id]);
        $this->article('106.3', 100, ['group_id' => $group->id, 'category_id' => $other->id]);
        $this->article('107.1', 100);

        $rows = fn (string $query): array => array_map(static fn (array $row): array => [$row['cells'][0], $row['cells'][2]], (new XlsxReader)->read((string) $this->get('/api/stock/count-sheet'.$query)->assertOk()->getContent())['rows']);

        $path = 'Leidingen > Koppelingen';
        $this->assertSame([['106.1', $path], ['106.2', $path]], $rows('?category='.$main->id));
        $this->assertSame([['106.3', 'Pompen']], $rows('?category='.$other->id));
        $this->assertSame(['106.1', '106.2', '106.3'], array_column($rows('?brand='.$brand->id), 0));
        $this->assertSame([['106.1', $path], ['106.2', $path], ['106.3', 'Pompen'], ['107.1', '']], $rows(''));
    }

    public function test_the_sheet_filters_on_supplier_brand_and_only_with_stock(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $brand = new Brand;
        $brand->forceFill(['code' => 'UD', 'name' => 'Unidelta'])->save();
        $supplier = Supplier::query()->create(['name' => 'Bosta']);
        $first = $this->article('A.1', 100, ['main_group_id' => $brand->id]);
        $second = $this->article('B.1', 100);
        $this->article('C.1', 100);
        $link = new ArticleSupplier;
        $link->forceFill(['article_id' => $first->id, 'supplier_id' => $supplier->id, 'supplier_sku' => 'X-1'])->save();
        $this->receive($second, '5');

        $codes = fn (string $query): array => array_column(array_column((new XlsxReader)->read((string) $this->get('/api/stock/count-sheet'.$query)->assertOk()->getContent())['rows'], 'cells'), 0);

        $this->assertSame(['A.1'], $codes('?supplier='.$supplier->id));
        $this->assertSame(['A.1'], $codes('?brand='.$brand->id));
        $this->assertSame(['B.1'], $codes('?only_with_stock=1'));
        $this->assertSame([], $codes('?supplier='.$supplier->id.'&only_with_stock=1'));
        $this->getJson('/api/stock/count-sheet?supplier='.Str::uuid7())->assertNotFound();
        $this->getJson('/api/stock/count-sheet?brand='.Str::uuid7())->assertNotFound();
    }

    public function test_the_sheet_holds_every_article_once_when_there_are_more_than_one_page(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $rows = [];
        for ($number = 1; $number <= 503; $number++) {
            $rows[] = ['id' => (string) Str::uuid(), 'tenant_id' => app(Tenancy::class)->id(), 'code' => sprintf('M.%04d', $number), 'name' => 'Artikel', 'unit' => 'st'];
        }
        DB::table('articles')->insert($rows);

        $table = (new XlsxReader)->read((string) $this->get('/api/stock/count-sheet')->assertOk()->getContent());

        $this->assertSame(array_column($rows, 'code'), array_map(static fn (array $row): string => $row['cells'][0], $table['rows']));
    }

    public function test_a_sheet_that_comes_back_later_leaves_the_purchase_price_alone(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('A.1', 100);
        $content = (string) $this->get('/api/stock/count-sheet')->assertOk()->getContent();
        $table = (new XlsxReader)->read($content);
        $this->assertSame('', $table['rows'][0]['cells'][(int) array_search('Inkoopprijs', $table['headers'], true)]);
        $article->forceFill(['cost_price_cents' => 150])->save();

        $this->postJson('/api/stock/count-import', ['file' => UploadedFile::fake()->createWithContent('tellijst.xlsx', $content), 'apply' => true])
            ->assertOk()->assertJsonPath('updated', 0)->assertJsonPath('skipped', 1);

        $this->assertSame(150, $article->refresh()->cost_price_cents);
    }
}
