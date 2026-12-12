<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Articles\Category;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/stock/count-sheet')->assertForbidden();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/stock/count-sheet?category='.Str::uuid7())->assertNotFound();
        $this->getJson('/api/stock/count-sheet?category=geen-uuid')->assertNotFound();
    }

    public function test_the_sheet_holds_the_counted_columns_of_one_category_and_reads_back_in(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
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
}
