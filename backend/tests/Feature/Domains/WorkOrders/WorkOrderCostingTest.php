<?php

namespace Tests\Feature\Domains\WorkOrders;

use App\Domains\Settings\Settings;
use App\Domains\Team\Role;
use App\Domains\WorkOrders\WorkOrderCosting;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\TestCase;

/**
 * Nacalculatie per work order (ADR 0084): rights, organisation, the module, the figures with and without a quote,
 * the invoiced revenue and the Excel file.
 */
final class WorkOrderCostingTest extends TestCase
{
    use RefreshDatabase;
    use StockTestHelpers;

    public function test_needs_sign_in_the_right_nacalculatie_and_the_module(): void
    {
        $this->getJson('/api/workorders/'.Str::uuid().'/costing')->assertUnauthorized();

        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/workorders', ['title' => 'Reparatie'])->assertCreated());
        $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        $this->actingAs($this->worker());
        $this->getJson('/api/workorders/'.$id)->assertOk();
        $this->getJson('/api/workorders/'.$id.'/costing')->assertForbidden();
        $this->get('/api/workorders/'.$id.'/costing.xlsx')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['nacalculatie' => false]])->assertOk();
        $this->getJson('/api/workorders/'.$id.'/costing')->assertConflict()->assertJsonPath('code', 'module_off');
        $this->get('/api/workorders/'.$id.'/costing.xlsx')->assertConflict();
    }

    public function test_unknown_or_foreign_work_order_gives_404(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $foreign = $this->id($this->postJson('/api/workorders', ['title' => 'Elders'])->assertCreated());
        DB::table('work_orders')->where('id', $foreign)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);

        foreach ([(string) Str::uuid(), $foreign] as $id) {
            $this->getJson('/api/workorders/'.$id.'/costing')->assertNotFound();
            $this->get('/api/workorders/'.$id.'/costing.xlsx')->assertNotFound();
        }
    }

    public function test_without_a_quote_the_work_order_is_the_budget(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        app(Settings::class)->set('quoting', ['hourly_rate_cents' => 6000, 'hourly_cost_cents' => 3000]);
        $article = $this->article('KBI.20.12');
        $this->receive($article, '10', 100);
        $id = $this->id($this->postJson('/api/workorders', [
            'title' => 'Reparatie',
            'data' => [
                'steps' => [['title' => 'Repareren', 'hours' => 2]],
                'materials' => [['article_id' => $article->id, 'code' => 'KBI.20.12', 'description' => 'Knie', 'quantity_hundredths' => 400, 'unit' => 'st']],
            ],
        ])->assertCreated());
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-05', 'minutes' => 90])->assertCreated();
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'article_id' => $article->id, 'quantity_hundredths' => 300])->assertCreated();

        $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()
            ->assertJsonPath('source', 'werkorder')
            ->assertJsonPath('quote', null)
            ->assertJsonPath('labour.planned_hundredths', 200)
            ->assertJsonPath('labour.actual_hundredths', 150)
            ->assertJsonPath('labour.rate_cents', 6000)
            // Budget: 2 h × € 60 + 4 × € 2,50; actual 1,5 h × € 60 + 3 × € 2,50.
            ->assertJsonPath('budget.net_cents', 12000 + 1000)
            ->assertJsonPath('actual.net_cents', 9000 + 750)
            // Cost: 1,5 h × € 30 + 3 × € 1,00.
            ->assertJsonPath('cost.total_cents', 4500 + 300)
            ->assertJsonPath('cost.complete', true)
            ->assertJsonPath('revenue_source', 'schatting')
            ->assertJsonPath('revenue_cents', 13000)
            ->assertJsonPath('margin_cents', 13000 - 4800)
            ->assertJsonPath('materials.0.diff_hundredths', -100);
    }

    public function test_with_a_quote_discount_extra_material_and_the_invoice(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false]])->assertOk();
        app(Settings::class)->set('quoting', ['hourly_rate_cents' => 6000, 'hourly_cost_cents' => 3000]);
        $article = $this->article('KBI.20.12');
        $this->receive($article, '10', 100);
        $quote = $this->id($this->postJson('/api/quotes', [
            'title' => 'Beregening', 'customer' => ['name' => 'Jan Tuin'], 'discount_type' => 'pct', 'discount_bp' => 1000,
            'lines' => [
                ['code' => 'KBI.20.12', 'description' => 'Knie', 'quantity' => '2', 'unit' => 'st', 'unit_price_cents' => 1250, 'vat_rate' => 21, 'section' => 'materiaal'],
                ['description' => 'Aanleg', 'quantity' => '1,5', 'unit' => 'uur', 'unit_price_cents' => 5500, 'vat_rate' => 21, 'section' => 'arbeid'],
                ['description' => 'Regensensor', 'quantity' => '1', 'unit' => 'st', 'unit_price_cents' => 2000, 'vat_rate' => 21, 'section' => 'materiaal', 'optional' => true, 'selected' => false],
            ],
        ])->assertCreated());
        $this->postJson('/api/quotes/'.$quote.'/status', ['status' => 'akkoord'])->assertOk();
        $id = $this->id($this->postJson('/api/workorders', ['quote_id' => $quote])->assertCreated());
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-05', 'minutes' => 120])->assertCreated();
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'article_id' => $article->id, 'quantity_hundredths' => 300])->assertCreated();
        $this->postJson('/api/workorders/'.$id.'/materials', ['used_on' => '2026-01-05', 'description' => 'Losse koppeling', 'quantity_hundredths' => 100])->assertCreated();

        $costing = $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()
            ->assertJsonPath('source', 'offerte')
            ->assertJsonPath('quote.id', $quote)
            ->assertJsonPath('has_discount', true)
            ->assertJsonPath('labour.rate_cents', 5500)
            // Budget: 1,5 h × € 55 + 2 × € 12,50 (the unchosen option does not count), minus 10%.
            ->assertJsonPath('budget.subtotal_cents', 8250 + 2500)
            ->assertJsonPath('budget.net_cents', 10750 - 1075)
            // Actual: 2 h × € 55 + 3 × € 12,50 + the loose part at € 0, minus 10%.
            ->assertJsonPath('actual.subtotal_cents', 11000 + 3750)
            ->assertJsonPath('actual.net_cents', 14750 - 1475)
            ->assertJsonPath('cost.total_cents', 6000 + 300)
            ->assertJsonPath('cost.complete', false)
            ->assertJsonPath('revenue_source', 'offerte')
            ->assertJsonPath('revenue_cents', 9675)
            ->assertJsonPath('margin_cents', 9675 - 6300)
            ->assertJsonPath('margin_bp', 3488);
        $materials = $costing->json('materials');
        $this->assertIsArray($materials);
        $this->assertCount(2, $materials);
        $this->assertCount(2, $this->listOf($costing->json('warnings')));

        // The invoice of the work order: a draft only warns, a final one is the revenue.
        $invoice = $this->postJson('/api/workorders/'.$id.'/invoice')->assertCreated()->json('invoice_id');
        $this->assertIsString($invoice);
        $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->assertJsonPath('invoiced.concepts', 1)->assertJsonPath('revenue_source', 'offerte');
        $this->postJson('/api/invoices/'.$invoice.'/finalize')->assertOk();
        $excl = DB::table('invoices')->where('id', $invoice)->value('excl_cents');
        $this->assertIsNumeric($excl);
        $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()
            ->assertJsonPath('revenue_source', 'factuur')
            ->assertJsonPath('invoiced.count', 1)
            ->assertJsonPath('revenue_cents', (int) $excl);

        $file = $this->get('/api/workorders/'.$id.'/costing.xlsx')->assertOk();
        $this->assertStringStartsWith('PK', (string) $file->getContent());
        $this->assertSame(1, DB::table('audit_log')->where('event', 'nacalculatie_export')->count());
    }

    public function test_codes_in_other_capitals_and_old_numbers_find_the_sale_price(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        app(Settings::class)->set('quoting', ['hourly_rate_cents' => 6000, 'hourly_cost_cents' => 3000]);
        $article = $this->article('KBI.20.12');
        DB::table('article_aliases')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $article->tenant_id, 'article_id' => $article->id, 'alias' => 'OUD-123', 'kind' => 'oud']);
        $id = $this->id($this->postJson('/api/workorders', [
            'title' => 'Reparatie',
            'data' => ['materials' => [
                ['code' => 'kbi.20.12', 'description' => 'Knie', 'quantity_hundredths' => 100, 'unit' => 'st'],
                ['code' => 'oud-123', 'description' => 'Knie (oud nummer)', 'quantity_hundredths' => 200, 'unit' => 'st'],
            ]],
        ])->assertCreated());

        $costing = $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()
            ->assertJsonPath('materials.0.price_cents', 250)
            ->assertJsonPath('materials.1.price_cents', 250)
            ->assertJsonPath('budget.materials_cents', 750);
        $this->assertSame([], array_values(array_filter($this->listOf($costing->json('warnings')), static fn (mixed $warning): bool => is_string($warning) && str_contains($warning, 'verkoopprijs'))));
    }

    public function test_without_an_hourly_rate_labour_counts_as_zero_with_a_warning(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/workorders', ['title' => 'Reparatie'])->assertCreated());
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-05', 'minutes' => 60])->assertCreated();

        $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()
            ->assertJsonPath('labour.rate_cents', 0)
            ->assertJsonPath('actual.labour_cents', 0);
        // The invoice gets no default rate either: 0 with a warning, the office fills it in.
        $result = $this->postJson('/api/workorders/'.$id.'/invoice')->assertCreated();
        $warnings = $this->listOf($result->json('warnings'));
        $this->assertContains('Geen uurtarief in het bedrijfsprofiel: vul het tarief op de factuur in.', $warnings);
    }

    public function test_a_fixed_discount_counts_once(): void
    {
        $quote = [
            'id' => (string) Str::uuid(), 'number' => 'OF-1', 'discount_type' => 'amount', 'discount_bp' => 0, 'discount_cents' => 500, 'discount_note' => 'Actie',
            'lines' => [['section' => 'arbeid', 'code' => null, 'description' => 'Voorrijden', 'unit' => 'st', 'quantity_hundredths' => 100, 'unit_price_cents' => 3500, 'amount_cents' => 3500]],
        ];
        $result = WorkOrderCosting::calculate([
            'quote' => $quote, 'steps_hundredths' => 0, 'planned' => [], 'used' => [], 'minutes' => 0, 'articles' => [],
            'invoices' => [], 'hourly_rate_cents' => 6000, 'hourly_cost_cents' => 0,
        ]);
        // A fixed labour item is not booked: actual = budget; the discount is € 5 in both.
        $this->assertSame(3000, $result['budget']['net_cents']);
        $this->assertSame(3000, $result['actual']['net_cents']);
        $this->assertSame('Actie', $result['discount_note']);
        $this->assertTrue($result['cost']['complete']);
        $this->assertSame(10000, $result['margin_bp']);
    }

    /**
     * A staff member with work orders but without the right `nacalculatie`.
     */
    private function worker(): User
    {
        $role = new Role;
        $role->forceFill(['key' => 'uitvoerder-'.Str::lower(Str::random(6)), 'name' => 'Uitvoerder', 'kind' => 'medewerker', 'locked' => false, 'description' => '', 'rights' => ['werkorders', 'uitvoerder']])->save();

        return User::factory()->create(['role_id' => $role->id]);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function listOf(mixed $value): array
    {
        $this->assertIsArray($value);

        return $value;
    }

    /**
     * @param  TestResponse<JsonResponse>  $response
     */
    private function id(TestResponse $response): string
    {
        $id = $response->json('id');
        $this->assertIsString($id);

        return $id;
    }
}
