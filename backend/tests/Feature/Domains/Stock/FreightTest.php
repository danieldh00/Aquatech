<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Articles\Article;
use App\Domains\Articles\Category;
use App\Domains\Audit\AuditEntry;
use App\Domains\Stock\Freight\FreightInvoice;
use App\Domains\Stock\Freight\FreightRule;
use App\Domains\Stock\StockCostEntry;
use App\Domains\Stock\StockLayer;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use App\Support\Tenancy\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/** Freight in the cost price (ADR 0120): setting, rules, freight invoices and the cost of what is issued. */
final class FreightTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers;

    private function stockUser(): User
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        return $user;
    }

    /** The id of the newest receipt layer of an article. */
    private function layerOf(Article $article): string
    {
        return StockLayer::query()->where('article_id', $article->id)->where('source', 'ontvangst')->orderByDesc('received_at')->orderByDesc('created_at')->firstOrFail()->id;
    }

    public function test_guest_gets_401(): void
    {
        $id = (string) Str::uuid7();

        $this->getJson('/api/stock/freight/settings')->assertUnauthorized();
        $this->putJson('/api/stock/freight/settings', [])->assertUnauthorized();
        $this->getJson('/api/stock/freight/layers')->assertUnauthorized();
        $this->getJson('/api/stock/freight/invoices')->assertUnauthorized();
        $this->getJson("/api/stock/freight/invoices/{$id}")->assertUnauthorized();
        $this->postJson('/api/stock/freight/preview', [])->assertUnauthorized();
        $this->postJson('/api/stock/freight/invoices', [])->assertUnauthorized();
        $this->getJson("/api/stock/articles/{$id}/freight")->assertUnauthorized();
        $this->putJson("/api/stock/categories/{$id}/freight", [])->assertUnauthorized();
        $this->postJson("/api/purchasing/orders/{$id}/freight-invoices", [])->assertUnauthorized();
    }

    public function test_without_voorraad_403_and_saving_the_setting_needs_beheer(): void
    {
        $this->actingAs(User::factory()->withRole('picker')->create());
        $id = (string) Str::uuid7();

        $this->getJson('/api/stock/freight/settings')->assertForbidden();
        $this->getJson('/api/stock/freight/layers')->assertForbidden();
        $this->postJson('/api/stock/freight/invoices', [])->assertForbidden();
        $this->getJson("/api/stock/articles/{$id}/freight")->assertForbidden();
        $this->postJson("/api/purchasing/orders/{$id}/freight-invoices", [])->assertForbidden();

        $this->actingAs(User::factory()->staff()->create());
        $this->putJson('/api/stock/freight/settings', ['default_pct' => '4', 'units' => []])->assertForbidden();
    }

    public function test_unknown_or_foreign_ids_are_404(): void
    {
        $this->stockUser();
        $id = (string) Str::uuid7();
        $foreign = $this->article('VREEMD.1');
        DB::table('articles')->where('id', $foreign->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);

        $this->getJson("/api/stock/freight/invoices/{$id}")->assertNotFound();
        $this->getJson("/api/stock/articles/{$id}/freight")->assertNotFound();
        $this->getJson("/api/stock/articles/{$foreign->id}/freight")->assertNotFound();
        $this->putJson("/api/stock/articles/{$foreign->id}/freight", ['mode' => ''])->assertNotFound();
        $this->getJson("/api/stock/categories/{$id}/freight")->assertNotFound();
        $this->postJson("/api/purchasing/orders/{$id}/freight-invoices", ['amount_cents' => 100, 'invoice_number' => 'V1'])->assertNotFound();
    }

    public function test_setting_has_defaults_and_is_saved_by_an_admin(): void
    {
        $this->stockUser();
        $this->getJson('/api/stock/freight/settings')->assertOk()
            ->assertJsonPath('default_pct', '3')->assertJsonPath('units.3', ['key' => 'europallet', 'label' => 'Europallet', 'ldm' => '0.4']);

        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/stock/freight/settings', ['default_pct' => '120', 'units' => [['label' => '', 'ldm' => '0']]])
            ->assertUnprocessable()->assertJsonValidationErrors(['default_pct', 'units.0.label', 'units.0.ldm']);
        $this->putJson('/api/stock/freight/settings', ['default_pct' => '2.5', 'units' => [['label' => 'Rolcontainer', 'ldm' => '0.8']]])
            ->assertOk()->assertJsonPath('default_pct', '2.5')->assertJsonPath('units', [['key' => 'rolcontainer', 'label' => 'Rolcontainer', 'ldm' => '0.8']]);
        $this->assertTrue(AuditEntry::query()->where('event', 'freight.settings_updated')->exists());
    }

    public function test_rules_follow_article_group_and_category(): void
    {
        $this->stockUser();
        $root = new Category;
        $root->forceFill(['name' => 'Beregening', 'level' => 1])->save();
        $child = new Category;
        $child->forceFill(['name' => 'Sproeiers', 'level' => 2, 'parent_id' => $root->id])->save();
        $group = $this->article('KBI', null, ['is_group' => true, 'category_id' => $child->id]);
        $sub = $this->article('KBI.20.12', 100, ['group_id' => $group->id]);

        $this->getJson("/api/stock/articles/{$sub->id}/freight")->assertOk()->assertJsonPath('resolved.source', 'standaard')->assertJsonPath('rule.mode', '');
        $this->putJson("/api/stock/categories/{$root->id}/freight", ['mode' => 'percentage', 'pct' => '5'])->assertOk();
        $this->getJson("/api/stock/articles/{$sub->id}/freight")->assertJsonPath('resolved.source', 'hoofdcategorie')->assertJsonPath('resolved.pct', '5');
        $this->putJson("/api/stock/articles/{$group->id}/freight", ['mode' => 'per_eenheid', 'per_quantity' => '120', 'unit' => 'europallet'])->assertOk();
        $this->getJson("/api/stock/articles/{$sub->id}/freight")->assertJsonPath('resolved.source', 'artikelgroep')->assertJsonPath('resolved.per_quantity', '120');

        $this->putJson("/api/stock/articles/{$sub->id}/freight", ['mode' => 'per_eenheid', 'unit' => 'vrachtwagen'])
            ->assertUnprocessable()->assertJsonValidationErrors(['per_quantity', 'unit']);
        $this->putJson("/api/stock/articles/{$sub->id}/freight", ['mode' => 'onbekend'])->assertUnprocessable()->assertJsonValidationErrors('mode');

        $this->putJson("/api/stock/articles/{$group->id}/freight", ['mode' => ''])->assertOk()->assertJsonPath('rule.mode', '');
        $this->assertSame(1, FreightRule::query()->count());
    }

    public function test_a_duplicate_number_that_slips_past_the_check_gives_409_and_books_nothing(): void
    {
        $this->stockUser();
        $article = $this->article('KBI.20.12', 100);
        $this->receive($article, '10', 100);
        $layer = $this->layerOf($article);
        // Another request commits the same number between our check and our insert.
        FreightInvoice::creating(static function (): void {
            DB::table('freight_invoices')->insert([
                'id' => (string) Str::uuid7(), 'tenant_id' => app(Tenancy::class)->id(), 'invoice_number' => 'RACE-1', 'carrier' => 'Vervoer BV',
                'invoice_date' => '2026-12-01', 'amount_cents' => 100, 'note' => '', 'created_by_name' => 'Andere', 'created_at' => now(),
            ]);
        });

        $this->postJson('/api/stock/freight/invoices', ['amount_cents' => 500, 'carrier' => 'Vervoer BV', 'invoice_number' => 'RACE-1', 'layer_ids' => [$layer]])
            ->assertStatus(409)->assertJsonPath('code', 'duplicate_invoice');

        FreightInvoice::flushEventListeners();
        FreightInvoice::clearBootedModels();
        $this->assertSame(0, DB::table('freight_invoice_layers')->count());
        $this->assertNotSame('factuur', StockLayer::query()->findOrFail($layer)->freight_source);
    }

    public function test_booking_locks_the_layers_before_it_sums_their_invoices(): void
    {
        $this->stockUser();
        $article = $this->article('KBI.20.12', 100);
        $this->receive($article, '10', 100);
        $layer = $this->layerOf($article);

        DB::enableQueryLog();
        $this->postJson('/api/stock/freight/invoices', ['amount_cents' => 500, 'carrier' => 'Vervoer BV', 'invoice_number' => 'LOCK-1', 'layer_ids' => [$layer]])->assertCreated();
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $lock = null;
        $sum = null;
        foreach ($queries as $index => $query) {
            if ($lock === null && str_contains($query, 'from "stock_layers"') && str_contains($query, 'for update')) {
                $lock = $index;
            }
            if ($sum === null && str_contains($query, 'sum(amount_cents)')) {
                $sum = $index;
            }
        }
        $this->assertNotNull($lock);
        $this->assertNotNull($sum);
        $this->assertLessThan($sum, $lock);
    }

    public function test_invoice_is_spread_booked_once_and_raises_the_cost_of_what_is_left(): void
    {
        $user = $this->stockUser();
        $article = $this->article('KBI.20.12', 100);
        $other = $this->article('PE.32', 50);
        $this->receive($article, '10', 100);
        $this->receive($other, '20', 50);
        // 4 of the 10 are issued before the invoice: they keep their cost.
        $this->postJson("/api/stock/articles/{$article->id}/movements", ['kind' => 'correctie', 'quantity' => '-4', 'note' => 'Verkocht'])->assertCreated();
        $layers = [$this->layerOf($article), $this->layerOf($other)];

        $this->getJson('/api/stock/freight/layers')->assertOk()->assertJsonCount(2, 'data');
        $preview = $this->postJson('/api/stock/freight/preview', ['amount_cents' => 1000, 'layer_ids' => $layers])->assertOk()->assertJsonPath('basis', 'inkoopwaarde');
        $this->assertSame([500, 500], array_column((array) $preview->json('lines'), 'amount_cents'));
        $this->assertSame(0, FreightInvoice::query()->count());

        $this->postJson('/api/stock/freight/invoices', ['amount_cents' => 1000, 'layer_ids' => $layers])->assertUnprocessable()->assertJsonValidationErrors('invoice_number');
        $this->postJson('/api/stock/freight/invoices', ['amount_cents' => 0, 'invoice_number' => 'V1', 'layer_ids' => ['geen-uuid']])
            ->assertUnprocessable()->assertJsonValidationErrors(['amount_cents', 'layer_ids.0']);
        $booked = $this->postJson('/api/stock/freight/invoices', ['amount_cents' => 1000, 'carrier' => 'Vervoer BV', 'invoice_number' => 'V1', 'invoice_date' => '2026-12-01', 'layer_ids' => $layers])
            ->assertCreated()->assertJsonPath('invoice_number', 'V1');
        $this->postJson('/api/stock/freight/invoices', ['amount_cents' => 500, 'carrier' => 'vervoer bv', 'invoice_number' => 'v1', 'layer_ids' => $layers])
            ->assertStatus(409)->assertJsonPath('code', 'duplicate_invoice');

        $layer = StockLayer::query()->findOrFail($layers[0]);
        $this->assertSame([500, 'factuur'], [$layer->freight_cents, $layer->freight_source]);
        // Value: 6 left x (100 + 50 per unit freight) = 900 cents; the other article 20 x (50 + 25) = 1500.
        $this->getJson("/api/stock/articles/{$article->id}")->assertOk()->assertJsonPath('value_cents', 900)->assertJsonPath('layers.0.freight_cents', 500);
        $this->getJson('/api/stock?show=alle')->assertOk()->assertJsonPath('kpis.value_cents', 2400);
        // The issue before the invoice kept its cost: no freight on it.
        $this->assertNull(StockCostEntry::query()->where('article_id', $article->id)->where('quantity', '<', 0)->sole()->freight_cents);

        // An issue after the invoice carries its share of the freight.
        $this->postJson("/api/stock/articles/{$article->id}/movements", ['kind' => 'correctie', 'quantity' => '-3', 'note' => 'Verkocht'])->assertCreated();
        $issue = StockCostEntry::query()->where('article_id', $article->id)->where('quantity', '-3.0000')->sole();
        $this->assertSame([100, -150], [$issue->unit_cost_cents, $issue->freight_cents]);

        $this->getJson('/api/stock/freight/layers')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/stock/freight/layers?all=1&q=pe.32')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.invoices', 'V1');
        $this->getJson('/api/stock/freight/invoices')->assertOk()->assertJsonPath('data.0.layers', 2)->assertJsonPath('data.0.created_by', $user->name);
        $this->getJson('/api/stock/freight/invoices/'.$this->idOf($booked))->assertOk()->assertJsonCount(2, 'lines');
        $this->assertTrue(AuditEntry::query()->where('event', 'freight.invoice_booked')->exists());
    }

    public function test_a_new_receipt_gets_an_estimate_and_a_second_invoice_adds_up(): void
    {
        $this->stockUser();
        $article = $this->article('KBI.20.12', 100);
        $this->receive($article, '10', 100);
        $first = $this->layerOf($article);
        $this->postJson('/api/stock/freight/invoices', ['amount_cents' => 1000, 'invoice_number' => 'V1', 'layer_ids' => [$first]])->assertCreated();
        $this->postJson('/api/stock/freight/invoices', ['amount_cents' => 333, 'invoice_number' => 'V2', 'layer_ids' => [$first]])->assertCreated();
        $this->assertSame(1333, StockLayer::query()->findOrFail($first)->freight_cents);
        // Transportkosten inkoop of the article follows the freight per unit of the latest delivery (Melding: TAK-0007).
        $this->assertSame(133, Article::query()->findOrFail($article->id)->transport_cost_cents);

        // A later moment, so layerOf() finds the new layer (both receipts in the same second sorted at random).
        $this->travel(1)->seconds();
        $this->receive($article, '3', 100);
        $estimate = StockLayer::query()->findOrFail($this->layerOf($article));
        $this->assertSame([400, 'geschat'], [$estimate->freight_cents, $estimate->freight_source]);
    }

    public function test_a_layer_that_is_not_a_receipt_has_no_freight_invoice(): void
    {
        $this->stockUser();
        $article = $this->article('KBI.20.12', 100);
        $this->postJson("/api/stock/articles/{$article->id}/movements", ['kind' => 'correctie', 'quantity' => '5', 'note' => 'Gevonden'])->assertCreated();
        $layer = StockLayer::query()->where('article_id', $article->id)->firstOrFail();

        $this->postJson('/api/stock/freight/preview', ['amount_cents' => 100, 'layer_ids' => [$layer->id]])->assertUnprocessable()->assertJsonValidationErrors('layer_ids');
        $this->postJson('/api/stock/freight/preview', ['amount_cents' => 100, 'layer_ids' => [(string) Str::uuid7()]])->assertUnprocessable()->assertJsonValidationErrors('layer_ids');
    }

    public function test_freight_on_a_receipt_slip_and_an_invoice_on_the_order(): void
    {
        $this->stockUser();
        $supplier = Supplier::query()->create(['name' => 'Bosta']);
        $article = $this->article('KBI.20.12', 100);
        $other = $this->article('PE.32', 100);

        $order = $this->postJson('/api/purchasing/orders/received', [
            'supplier_id' => $supplier->id, 'freight_cents' => 900, 'freight_note' => 'Op de pakbon',
            'lines' => [['article_id' => $article->id, 'quantity' => '10', 'unit_cost_cents' => 100], ['article_id' => $other->id, 'quantity' => '20', 'unit_cost_cents' => 100]],
        ])->assertCreated();
        $id = $this->idOf($order);
        $this->assertSame(['handmatig', 'handmatig'], StockLayer::query()->where('source', 'ontvangst')->orderBy('freight_cents')->pluck('freight_source')->all());
        $this->getJson("/api/purchasing/orders/{$id}")->assertOk()
            ->assertJsonPath('freight.declared_cents', 900)->assertJsonPath('freight.amount_cents', 900)->assertJsonPath('freight.sources', ['handmatig']);

        $this->postJson("/api/purchasing/orders/{$id}/freight-invoices", ['amount_cents' => 1200, 'invoice_number' => 'F-9', 'layer_ids' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('layer_ids');
        $this->postJson("/api/purchasing/orders/{$id}/freight-invoices", ['amount_cents' => 1200, 'invoice_number' => 'F-9'])->assertCreated()
            ->assertJsonPath('order.freight.amount_cents', 1200)->assertJsonPath('order.freight.invoices', ['F-9'])->assertJsonPath('invoice.basis', 'inkoopwaarde');

        $concept = $this->postJson('/api/purchasing/orders', ['supplier_id' => $supplier->id, 'lines' => [['article_id' => $article->id, 'quantity' => '1']]])->assertCreated();
        $this->postJson('/api/purchasing/orders/'.$this->idOf($concept).'/freight-invoices', ['amount_cents' => 100, 'invoice_number' => 'F-10'])
            ->assertStatus(409)->assertJsonPath('code', 'nothing_received');
    }

    /**
     * The id in a JSON response.
     *
     * @param  TestResponse<Response>  $response
     */
    private function idOf(TestResponse $response): string
    {
        $id = $response->json('id');
        $this->assertIsString($id);

        return $id;
    }

    public function test_saving_the_setting_keeps_the_units_that_rules_point_at(): void
    {
        // Melding: TAK-0525 (D-009).
        $this->stockUser();
        $article = $this->article('TANK.1', 100);
        $this->putJson("/api/stock/articles/{$article->id}/freight", ['mode' => 'per_eenheid', 'per_quantity' => '20', 'unit' => 'container-40ft'])->assertOk();
        /** @var list<array{key: string, label: string, ldm: string}> $units */
        $units = $this->getJson('/api/stock/freight/settings')->assertOk()->json('units');

        $this->putJson('/api/stock/freight/settings', ['default_pct' => '4', 'units' => $units])->assertOk()->assertJsonPath('units', $units);
        // Another name keeps the key too, and a new unit with the old name does not take it over.
        $units[1]['label'] = 'Zeecontainer 40ft';
        $this->putJson('/api/stock/freight/settings', ['default_pct' => '4', 'units' => [...$units, ['label' => 'Container 40ft', 'ldm' => '12']]])->assertOk()
            ->assertJsonPath('units.1.key', 'container-40ft')->assertJsonPath('units.5.key', 'container-40ft-2');
        $this->getJson("/api/stock/articles/{$article->id}/freight")->assertOk()->assertJsonPath('resolved.unit', 'container-40ft')->assertJsonPath('resolved.warning', null);
    }

    public function test_rules_that_lost_their_container_unit_are_repaired_once(): void
    {
        // Melding: TAK-0525 (D-009): what a save of the screen did before.
        $this->stockUser();
        $rules = [];
        foreach (['TANK.1' => 'container-40ft', 'TANK.2' => 'container-20ft', 'BUIS.1' => 'europallet'] as $code => $unit) {
            $rules[$code] = $this->article($code, 100);
            $this->putJson("/api/stock/articles/{$rules[$code]->id}/freight", ['mode' => 'per_eenheid', 'per_quantity' => '20', 'unit' => $unit])->assertOk();
        }
        $this->putJson('/api/stock/freight/settings', ['default_pct' => '4', 'units' => [['label' => '40ft container', 'ldm' => '12'], ['key' => 'container-20ft', 'label' => '20ft container', 'ldm' => '5.9']]])->assertOk();

        $migration = require database_path('migrations/0670_repair_container_keys_of_freight_rules.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $up = [$migration, 'up'];
        $this->assertIsCallable($up);
        $up();
        $up();
        $units = static fn (string $code): mixed => FreightRule::query()->where('article_id', $rules[$code]->id)->value('unit');
        $this->assertSame(['40ft-container', 'container-20ft', 'europallet'], [$units('TANK.1'), $units('TANK.2'), $units('BUIS.1')]);
    }
}
