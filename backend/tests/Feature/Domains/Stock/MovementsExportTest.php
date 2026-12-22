<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Articles\Article;
use App\Domains\Stock\StockMovement;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The movement log as Excel: same filters as the list, rights as the list, quantities as numbers.
 */
final class MovementsExportTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers;

    public function test_guest_401_and_without_right_403_and_bad_filter_422(): void
    {
        $this->getJson('/api/stock/movements/export')->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson('/api/stock/movements/export')->assertForbidden();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/stock/movements/export?kind=onzin')->assertUnprocessable();
    }

    public function test_movements_of_another_tenant_are_not_exported(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        $foreign = (new Article)->forceFill(['tenant_id' => $other->id, 'code' => 'ANDERS.1', 'name' => 'Van een ander', 'unit' => 'st', 'vat_rate' => 21]);
        $foreign->save();
        (new StockMovement)->forceFill(['tenant_id' => $other->id, 'article_id' => $foreign->id, 'kind' => 'ontvangst', 'quantity' => '3', 'balance' => '3'])->save();

        $table = (new XlsxReader)->read((string) $this->get('/api/stock/movements/export')->assertOk()->getContent());
        $this->assertCount(0, $table['rows']);
    }

    public function test_the_export_follows_the_filters_of_the_list(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $first = $this->article('A.1');
        $second = $this->article('B.1');
        $this->receive($first, '5');
        $this->receive($second, '2.5');
        $this->postJson("/api/stock/articles/{$first->id}/movements", ['kind' => 'correctie', 'quantity' => '-1', 'note' => 'telfout'])->assertCreated();

        $response = $this->get('/api/stock/movements/export')->assertOk();
        $this->assertStringContainsString('attachment; filename="mutaties-', (string) $response->headers->get('Content-Disposition'));
        $table = (new XlsxReader)->read((string) $response->getContent());
        $this->assertSame('Moment', $table['headers'][0]);
        $this->assertCount(3, $table['rows']);

        $only = (new XlsxReader)->read((string) $this->get("/api/stock/movements/export?article={$second->id}")->assertOk()->getContent());
        $this->assertCount(1, $only['rows']);
        $this->assertSame('B.1', $only['rows'][0]['cells'][1]);
        $this->assertEquals(2.5, $only['rows'][0]['cells'][4]);

        $kind = (new XlsxReader)->read((string) $this->get('/api/stock/movements/export?kind=correctie')->assertOk()->getContent());
        $this->assertCount(1, $kind['rows']);
        $none = (new XlsxReader)->read((string) $this->get('/api/stock/movements/export?from=2001-01-01&to=2001-01-02')->assertOk()->getContent());
        $this->assertCount(0, $none['rows']);
    }
}
