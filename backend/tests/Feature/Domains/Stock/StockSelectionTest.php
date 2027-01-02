<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Articles\Category;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Melding: TAK-0678: a category filter on the stock list, and tiles that count exactly the articles found.
 */
final class StockSelectionTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers;

    private Category $pumps;

    private Category $wells;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
        $this->pumps = $this->category('Pompen');
        $this->wells = $this->category('Bronpompen', $this->pumps->id);
        $pipes = $this->category('Leidingen');
        $group = $this->article('GROEP', null, ['is_group' => true, 'category_id' => $this->wells->id]);
        // Parts of a cent: the sum per article is what the column shows.
        $this->receive($this->article('SUB.1', 100, ['group_id' => $group->id]), '2.5', 333);
        $this->receive($this->article('SUB.2', 100, ['group_id' => $group->id, 'category_id' => $pipes->id]), '4', 1000);
        $this->receive($this->article('POMP.1', 100, ['category_id' => $this->pumps->id]), '1.5', 333);
        $this->article('POMP.2', 100, ['category_id' => $this->pumps->id]);
        $this->receive($this->article('LOS.1', 100), '1', 700);
    }

    public function test_a_category_gives_its_articles_and_the_tiles_count_them(): void
    {
        $all = $this->stock('');
        $this->assertSame([5, 4, 833 + 4000 + 500 + 700 - 1], [$all['total'], $all['kpis']['in_stock'] ?? null, $all['kpis']['value_cents']]);

        $pumps = $this->stock('category='.$this->pumps->id);
        $this->assertSame(['POMP.1', 'POMP.2', 'SUB.1'], array_column($pumps['data'], 'code'), 'with the category below it and the sub-article without one of its own');
        $this->assertSame(array_sum(array_column($pumps['data'], 'value_cents')), $pumps['kpis']['value_cents']);
        $this->assertSame([833 + 500, 2], [$pumps['kpis']['value_cents'], $pumps['kpis']['in_stock'] ?? null]);

        $wells = $this->stock('category='.$this->wells->id);
        $this->assertSame(['SUB.1'], array_column($wells['data'], 'code'));
    }

    public function test_the_value_is_of_all_rows_found_and_follows_search_and_show(): void
    {
        $page = $this->stock('per_page=1&category='.$this->pumps->id);
        $this->assertCount(1, $page['data']);
        $this->assertSame(833 + 500, $page['kpis']['value_cents'], 'not only the rows of this page');

        $one = $this->stock('q=LOS.1');
        $this->assertSame([700, 700, 1], [$one['data'][0]['value_cents'], $one['kpis']['value_cents'], $one['kpis']['in_stock'] ?? null]);

        $short = $this->stock('show=tekort');
        $this->assertSame([0, 0, 0], [$short['total'], $short['kpis']['value_cents'], $short['kpis']['in_stock'] ?? null]);
    }

    public function test_the_excel_file_and_a_day_follow_the_category(): void
    {
        $rows = (new XlsxReader)->read((string) $this->get('/api/stock/export?category='.$this->pumps->id)->assertOk()->getContent())['rows'];
        $this->assertSame(['POMP.1', 'POMP.2', 'SUB.1', ''], array_map(static fn (array $row): string => (string) $row['cells'][0], $rows));
        $this->assertEquals(13.33, $rows[3]['cells'][10]);

        $this->travel(2)->days();
        $then = $this->stock('date='.now()->subDay()->format('Y-m-d').'&category='.$this->pumps->id);
        $this->assertSame([2, 833 + 500], [$then['total'], $then['kpis']['value_cents']]);
        $file = (new XlsxReader)->read((string) $this->get('/api/stock/export?date='.now()->subDay()->format('Y-m-d').'&category='.$this->pumps->id)->assertOk()->getContent())['rows'];
        $this->assertCount(3, $file);
    }

    public function test_a_wrong_or_foreign_category_gives_nothing(): void
    {
        $this->getJson('/api/stock?category=geen-uuid')->assertUnprocessable();
        $none = $this->stock('category='.Str::uuid7());
        $this->assertSame([0, 0], [$none['total'], $none['kpis']['value_cents']]);

        $tenant = Tenant::query()->create(['name' => 'Andere organisatie'])->id;
        DB::table('stock_layers')->update(['tenant_id' => $tenant]);
        $this->assertSame(0, $this->getJson('/api/stock?category='.$this->pumps->id)->assertOk()->json('kpis.value_cents'));
    }

    /**
     * @return array{data: list<array{code: string, value_cents: int}>, total: int, kpis: array{value_cents: int, in_stock?: int}}
     */
    private function stock(string $query): array
    {
        /** @var array{data: list<array{code: string, value_cents: int}>, total: int, kpis: array{value_cents: int, in_stock?: int}} $answer */
        $answer = $this->getJson('/api/stock?'.$query)->assertOk()->json();

        return $answer;
    }

    private function category(string $name, ?string $parent = null): Category
    {
        $category = new Category;
        $category->forceFill(['name' => $name, 'parent_id' => $parent, 'level' => $parent === null ? 1 : 2, 'sort' => 0])->save();

        return $category;
    }
}
