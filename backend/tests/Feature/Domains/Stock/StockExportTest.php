<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Stock\Http\ExportStockController;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The stock list as Excel (TAK-0112): the old columns, the filters of the screen and the rights of the list.
 */
final class StockExportTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers;

    public function test_guest_401_and_without_right_403(): void
    {
        $this->getJson('/api/stock/export')->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson('/api/stock/export')->assertForbidden();
    }

    public function test_the_export_has_the_old_columns_and_follows_the_filters(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $first = $this->article('A.1');
        $this->article('B.1');
        $this->receive($first, '5');

        $response = $this->get('/api/stock/export')->assertOk();
        $this->assertStringContainsString('attachment; filename="voorraad-', (string) $response->headers->get('Content-Disposition'));
        $table = (new XlsxReader)->read((string) $response->getContent());
        $this->assertSame(ExportStockController::HEADER, $table['headers']);
        $this->assertSame(['Artikelcode', 'Omschrijving', 'Eenheid', 'Locatie', 'Op voorraad', 'Gereserveerd', 'Beschikbaar', 'Minimum', 'Bestellen tot', 'Bijbestellen', 'Waarde', 'Gearchiveerd', 'Geteld aantal'], $table['headers']);
        $this->assertCount(3, $table['rows']);
        $this->assertSame('Totaal', $table['rows'][2]['cells'][1]);

        $only = (new XlsxReader)->read((string) $this->get('/api/stock/export?show=met-voorraad')->assertOk()->getContent());
        $this->assertCount(2, $only['rows']);
        $this->assertSame('A.1', $only['rows'][0]['cells'][0]);
        $this->assertEquals(5, $only['rows'][0]['cells'][4]);
        $this->assertEquals(5, $only['rows'][0]['cells'][6]);
    }

    public function test_articles_of_another_organisation_are_not_exported(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $own = $this->article('EIGEN.1');
        $foreign = $this->article('VREEMD.1');
        $this->receive($foreign, '9');
        DB::table('articles')->where('id', $foreign->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);

        $table = (new XlsxReader)->read((string) $this->get('/api/stock/export')->assertOk()->getContent());
        $this->assertSame([$own->code, ''], array_map(fn (array $row): string => (string) $row['cells'][0], $table['rows']));
    }
}
