<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Purchasing\Http\ExportOrdersController;
use App\Domains\Purchasing\Http\ExportProposalController;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\WorkbookText;
use Tests\TestCase;

/**
 * The creation-date filter of the order list and the Excel exports of orders and of the proposal.
 */
final class OrderExportTest extends TestCase
{
    use PurchasingTestHelpers, RefreshDatabase;

    public function test_the_exports_need_login_and_the_right_voorraad(): void
    {
        foreach (['/api/purchasing/orders/export', '/api/purchasing/proposal/export'] as $uri) {
            $this->getJson($uri)->assertUnauthorized();
        }
        $this->actingAs(User::factory()->withRole('picker')->create());
        foreach (['/api/purchasing/orders/export', '/api/purchasing/proposal/export'] as $uri) {
            $this->getJson($uri)->assertForbidden();
        }
    }

    public function test_the_list_and_the_export_follow_the_date_range(): void
    {
        $this->stockUser();
        $supplier = $this->supplier('Bosta');
        $article = $this->article('A-1');
        $old = $this->text($this->order($supplier, [['article_id' => $article, 'quantity' => '2']]), 'id');
        $recent = $this->text($this->order($supplier, [['article_id' => $article, 'quantity' => '3']]), 'id');
        DB::table('purchase_orders')->where('id', $old)->update(['created_at' => '2026-01-10 10:00:00']);
        DB::table('purchase_orders')->where('id', $recent)->update(['created_at' => '2026-03-05 10:00:00']);

        $this->getJson('/api/purchasing/orders?from=2026-03-01&to=2026-03-31')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $recent);
        $this->getJson('/api/purchasing/orders?to=2026-02-01')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $old);
        $this->getJson('/api/purchasing/orders?from=2026-03-31&to=2026-03-01')->assertUnprocessable();
        $this->getJson('/api/purchasing/orders?from=31-03-2026')->assertUnprocessable();

        $export = $this->get('/api/purchasing/orders/export?from=2026-03-01');
        $export->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('inkooporders.xlsx', (string) $export->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('PK', $export->getContent() ?: '');
    }

    public function test_the_date_range_uses_amsterdam_days_and_ignores_other_tenants(): void
    {
        $this->stockUser();
        $supplier = $this->supplier('Bosta');
        $article = $this->article('A-1');
        $late = $this->text($this->order($supplier, [['article_id' => $article, 'quantity' => '2']]), 'id');
        $foreign = $this->text($this->order($supplier, [['article_id' => $article, 'quantity' => '3']]), 'id');
        // 23:30 UTC on 4 March is 00:30 on 5 March in Amsterdam.
        DB::table('purchase_orders')->where('id', $late)->update(['created_at' => '2026-03-04 23:30:00+00']);
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        DB::table('purchase_order_lines')->where('order_id', $foreign)->update(['tenant_id' => $other->id]);
        DB::table('purchase_orders')->where('id', $foreign)->update(['tenant_id' => $other->id, 'created_at' => '2026-03-05 10:00:00+00']);

        $this->getJson('/api/purchasing/orders?from=2026-03-05&to=2026-03-05')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $late);
        $this->getJson('/api/purchasing/orders?to=2026-03-04')->assertOk()->assertJsonPath('total', 0);
        $export = (string) $this->get('/api/purchasing/orders/export?from=2026-03-05')->assertOk()->getContent();
        $this->assertContains('2026-03-05', WorkbookText::texts($export));
        $this->assertNotContains('2026-03-04', WorkbookText::texts($export));
    }

    public function test_the_proposal_exports_to_excel(): void
    {
        $this->stockUser();
        $low = $this->article('A-1', ['cost_price_cents' => 200]);
        $this->fakeStock([$low => ['on_hand' => '1', 'reserved' => '0', 'min_qty' => '5', 'reorder_qty' => null]]);

        $export = $this->get('/api/purchasing/proposal/export');
        $export->assertOk();
        $this->assertStringContainsString('bestelvoorstel.xlsx', (string) $export->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('PK', $export->getContent() ?: '');
    }

    /** Old columns and sheets are back: location, reserved, order-up-to, backorder, "Besteld op" and "Per leverancier" (TAK-0112). */
    public function test_the_workbooks_have_the_old_columns_and_the_supplier_sheet(): void
    {
        $this->stockUser();
        $supplier = $this->supplier('Bosta');
        $article = $this->article('A-1', ['cost_price_cents' => 200]);
        $this->order($supplier, [['article_id' => $article, 'quantity' => '2']]);
        $this->fakeStock([$article => ['on_hand' => '1', 'reserved' => '0', 'min_qty' => '5', 'reorder_qty' => null]]);

        $orders = (string) $this->get('/api/purchasing/orders/export')->assertOk()->getContent();
        $this->assertSame(ExportOrdersController::HEADER, WorkbookText::header($orders));
        $this->assertSame(['Inkooporders', 'Per leverancier'], WorkbookText::sheetNames($orders));
        $this->assertSame(ExportOrdersController::SUPPLIER_HEADER, WorkbookText::header($orders, 2));

        $proposal = (string) $this->get('/api/purchasing/proposal/export')->assertOk()->getContent();
        $this->assertSame(ExportProposalController::HEADER, WorkbookText::header($proposal));
        $this->assertSame(['Bestelvoorstel', 'Per leverancier'], WorkbookText::sheetNames($proposal));
        $this->assertSame(ExportProposalController::SUPPLIER_HEADER, WorkbookText::header($proposal, 2));
    }
}
