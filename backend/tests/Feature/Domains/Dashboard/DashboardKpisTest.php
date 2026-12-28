<?php

namespace Tests\Feature\Domains\Dashboard;

use App\Domains\Audit\AuditEntry;
use App\Domains\Dashboard\DashboardKpis;
use App\Domains\Dashboard\KpiCatalog;
use App\Domains\Dashboard\KpiSettings;
use App\Domains\Settings\Modules;
use App\Domains\Settings\Settings;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\OrderRows;
use Tests\TestCase;

/**
 * KPIs on the dashboard (ADR 0119): amounts in cents, only what the setting, the modules and the rights allow, the
 * choice in Beheer, and the take-over of the old setting.
 */
final class DashboardKpisTest extends TestCase
{
    use OrderRows;
    use RefreshDatabase;

    private string $tenantId;

    protected function setUp(): void
    {
        parent::setUp();
        // Saturday 12 December 2026: the week runs from Monday 7 to Sunday 13 December.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-12 10:00', 'Europe/Amsterdam'));
        $this->tenantId = app(Tenancy::class)->id();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function invoice(string $status, int $totalCents, int $exclCents, string $date, array $values = []): void
    {
        DB::table('invoices')->insert($values + [
            'id' => (string) Str::uuid(), 'tenant_id' => $this->tenantId, 'status' => $status, 'number' => $status === 'concept' ? null : 'F-'.Str::random(8),
            'invoice_date' => $date, 'due_date' => $date, 'customer' => '{}', 'vat_breakdown' => '[]', 'total_cents' => $totalCents, 'excl_cents' => $exclCents,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function quote(string $status, int $exclCents, array $values = []): void
    {
        DB::table('quotes')->insert($values + [
            'id' => (string) Str::uuid(), 'tenant_id' => $this->tenantId, 'number' => 'O-'.Str::random(8), 'status' => $status, 'customer' => '{}', 'vat_breakdown' => '[]',
            'quote_date' => '2026-12-01', 'valid_until' => '2026-12-31', 'excl_cents' => $exclCents, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function workOrder(string $status, array $values = []): void
    {
        DB::table('work_orders')->insert($values + [
            'id' => (string) Str::uuid(), 'tenant_id' => $this->tenantId, 'number' => 'WO-'.Str::random(8), 'status' => $status, 'customer' => '{}', 'data' => '{}',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function webOrder(string $status, int $totalCents, array $values = []): void
    {
        DB::table('web_orders')->insert($values + [
            'id' => (string) Str::uuid(), 'tenant_id' => $this->tenantId, 'number' => 'WEB-'.Str::random(8), 'status' => $status, 'customer_group' => 'particulier',
            'payment_method' => 'online', 'name' => 'Jan', 'email' => 'jan@example.com', 'address' => '{}', 'shipping_method' => 'dpd', 'prices_excl' => false,
            'excl_cents' => intdiv($totalCents * 100, 121), 'vat_cents' => 0, 'total_incl_cents' => $totalCents, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function article(string $code, float $onHand, float $minimum, bool $archived = false, bool $group = false): void
    {
        $id = (string) Str::uuid();
        DB::table('articles')->insert([
            'id' => $id, 'tenant_id' => $this->tenantId, 'code' => $code, 'name' => $code, 'is_group' => $group,
            'archived_at' => $archived ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('stock_levels')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $this->tenantId, 'article_id' => $id, 'on_hand' => $onHand, 'min_qty' => $minimum, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function purchaseOrder(string $status): void
    {
        $supplier = (string) Str::uuid();
        DB::table('suppliers')->insert(['id' => $supplier, 'tenant_id' => $this->tenantId, 'name' => 'Leverancier '.Str::random(5), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('purchase_orders')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $this->tenantId, 'number' => 'IO-'.Str::random(8), 'supplier_id' => $supplier, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function seedData(): void
    {
        $this->invoice('definitief', 12100, 10000, '2026-12-01', ['due_date' => '2026-12-05']);
        $this->invoice('definitief', 24200, 20000, '2026-12-10', ['due_date' => '2027-01-10']);
        $this->invoice('definitief', -6050, -5000, '2026-12-11', ['kind' => 'credit', 'due_date' => '2026-12-01']);
        $this->invoice('betaald', 3025, 2500, '2026-12-02');
        $this->invoice('betaald', 999, 800, '2026-10-01');
        $this->invoice('concept', 5000, 4000, '2026-12-03');
        $this->quote('verzonden', 100000);
        $this->quote('verzonden', 50000, ['deleted_at' => now()]);
        $this->quote('concept', 70000);
        $this->quote('akkoord', 250000, ['responded_at' => '2026-12-03 09:00:00+01']);
        $this->quote('akkoord', 90000, ['responded_at' => '2026-11-30 23:30:00+01']);
        $this->workOrder('open');
        $this->workOrder('gepland', ['planned_date' => '2026-12-09']);
        $this->workOrder('gereed', ['planned_date' => '2026-12-10']);
        $this->workOrder('bezig', ['planned_date' => '2026-12-21']);
        $this->workOrder('geannuleerd', ['planned_date' => '2026-12-09']);
        $this->webOrder('nieuw', 12100);
        $this->webOrder('verzonden', 6050);
        $this->webOrder('geannuleerd', 99900);
        $this->webOrder('verzonden', 1000, ['created_at' => '2026-11-15 12:00:00+01']);
        $this->article('A1', 2, 5);
        $this->article('A2', 9, 5);
        $this->article('A3', 0, 0);
        $this->article('A4', 1, 5, archived: true);
        $this->article('A5', 0, 5, group: true);
        $this->purchaseOrder('besteld');
        $this->purchaseOrder('deels_ontvangen');
        $this->purchaseOrder('ontvangen');
        $this->purchaseOrder('concept');
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function tiles(): array
    {
        $tiles = [];
        foreach ((array) $this->getJson('/api/kpis')->assertOk()->json('kpis') as $tile) {
            $this->assertIsArray($tile);
            $key = $tile['key'] ?? null;
            $this->assertIsString($key);
            /** @var array<string, mixed> $tile */
            $tiles[$key] = $tile;
        }

        return $tiles;
    }

    private function allOn(string $period = 'maand'): void
    {
        $this->putJson('/api/admin/dashboard-kpis', ['items' => array_map(static fn ($kpi): array => ['key' => $kpi->key, 'enabled' => true], KpiCatalog::all()), 'period' => $period])->assertOk();
    }

    /** A value that must be a string (narrows mixed JSON for the static analysis). */
    private function text(mixed $value): string
    {
        $this->assertIsString($value);

        return $value;
    }

    public function test_the_default_tiles_follow_the_catalogue_and_amounts_are_cents(): void
    {
        $this->seedData();
        $this->actingAs(User::factory()->admin()->create());
        $modules = app(Modules::class);
        $modules->update(['webshop' => true]);

        $tiles = $this->tiles();
        $this->assertSame(['openstaand', 'vervallen', 'omzet', 'offertes', 'winst', 'marge'], array_keys($tiles));
        // The two final invoices; a credit note only lowers its own invoice, the draft and the paid invoices do not count.
        $this->assertSame(['value' => 36300, 'unit' => 'cents'], ['value' => $tiles['openstaand']['value'], 'unit' => $tiles['openstaand']['unit']]);
        $this->assertSame('2 open facturen (incl. btw)', $tiles['openstaand']['detail']);
        $this->assertSame(1, $tiles['vervallen']['value']);
        $this->assertSame('€ 121,00 voorbij de vervaldatum', $tiles['vervallen']['detail']);
        // Credited in full: nothing is asked any more.
        DB::table('invoices')->where('status', 'definitief')->where('kind', 'factuur')->update(['credited_at' => now()]);
        $this->assertSame(0, $this->tiles()['vervallen']['value']);
        $this->assertSame('0 open facturen (incl. btw)', $this->tiles()['openstaand']['detail']);
        // This month, excl. VAT, credit subtracted: 100 + 200 - 50 + 25.
        $this->assertSame(27500, $tiles['omzet']['value']);
        $this->assertSame('Deze maand', $tiles['omzet']['period']);
        $this->assertSame('excl. btw, 4 documenten, handel € 275,00, installatie € 0,00 (deze maand)', $tiles['omzet']['detail']);
        $this->assertSame(1, $tiles['offertes']['value']);
        $this->assertSame('€ 1.000,00 excl. btw wacht op antwoord', $tiles['offertes']['detail']);
        $this->assertSame('/facturen', $tiles['openstaand']['route']);
        $this->assertArrayNotHasKey('period', $tiles['openstaand']);
    }

    public function test_every_kpi_counts_what_its_source_says(): void
    {
        $this->seedData();
        $this->actingAs(User::factory()->admin()->create());
        app(Modules::class)->update(['webshop' => true]);
        $this->allOn();

        $tiles = $this->tiles();
        $this->assertSame(array_map(static fn ($kpi): string => $kpi->key, KpiCatalog::all()), array_keys($tiles));
        $this->assertSame(1, $tiles['offertes_akkoord']['value']);
        $this->assertSame('€ 2.500,00 excl. btw (deze maand)', $tiles['offertes_akkoord']['detail']);
        $this->assertSame(3, $tiles['werkorders_open']['value']);
        $this->assertSame('1 nog niet ingepland', $tiles['werkorders_open']['detail']);
        $this->assertSame(1, $tiles['webshop_nieuw']['value']);
        $this->assertSame('€ 121,00 incl. btw', $tiles['webshop_nieuw']['detail']);
        $this->assertSame(18150, $tiles['webshop_omzet']['value']);
        $this->assertSame('incl. btw, 2 bestellingen (deze maand)', $tiles['webshop_omzet']['detail']);
        // Nothing shipped yet: no profit, and the margin says its purchase price is not known (never guessed).
        $this->assertSame(0, $tiles['winst']['value']);
        $this->assertSame('cents', $tiles['winst']['unit']);
        $this->assertSame(0, $tiles['marge']['value']);
        $this->assertSame('percent', $tiles['marge']['unit']);
        $this->assertStringContainsString('nog geen bekende kostprijs', $this->text($tiles['marge']['detail']));
        // The loose invoices of the month have no known cost price: reported, not counted.
        $this->assertStringContainsString('aan overige facturen zonder kostprijs', $this->text($tiles['winst']['detail']));
        $this->assertSame(1, $tiles['voorraad_minimum']['value']);
        $this->assertSame('artikel moet worden bijbesteld', $tiles['voorraad_minimum']['detail']);
        $this->assertSame(2, $tiles['inkooporders_open']['value']);
        $this->assertSame('inkooporders wachten op ontvangst', $tiles['inkooporders_open']['detail']);
        $this->assertSame(2, $tiles['bezetting']['value']);
        $this->assertSame('werkorders ingepland, 0 uitvoerders (07-13/12)', $tiles['bezetting']['detail']);
    }

    public function test_a_counting_kpi_shows_no_amount_without_the_right_on_job_amounts(): void
    {
        $this->quote('verzonden', 100000);
        $this->quote('akkoord', 250000, ['responded_at' => '2026-12-05 10:00:00+00']);
        app(Settings::class)->set(KpiSettings::KEY, ['items' => array_map(static fn (string $key): array => ['key' => $key, 'enabled' => true], ['offertes', 'offertes_akkoord', 'webshop_nieuw']), 'period' => 'maand']);
        $details = function (string ...$rights): array {
            $user = User::factory()->withRights('rapportages.inzien', 'offertes.inzien', 'verkooporders.inzien', ...$rights)->create();

            return array_column(app(DashboardKpis::class)->for($user), 'detail', 'key');
        };

        $this->assertStringNotContainsString('€', implode(' ', $details()));
        $this->assertSame('wachten op antwoord', $details()['offertes']);
        $this->assertSame('€ 1.000,00 excl. btw wacht op antwoord', $details('gegevens.projectbedragen')['offertes']);
    }

    public function test_the_profit_tiles_say_when_more_work_orders_are_invoiced_than_they_count(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        app(Modules::class)->update(['webshop' => true]);
        $this->allOn();
        for ($i = 0; $i < 101; $i++) {
            $this->invoice('definitief', 1210, 1000, '2026-12-01', ['work_order_id' => $this->workOrderRow(), 'source' => 'werkorder']);
        }

        $this->assertStringContainsString('de werkorders zijn afgekapt (meer dan 100)', $this->text($this->tiles()['winst']['detail']));
    }

    public function test_the_period_changes_the_periodic_tiles(): void
    {
        $this->seedData();
        $this->actingAs(User::factory()->admin()->create());
        app(Modules::class)->update(['webshop' => true]);

        $this->allOn('week');
        $this->assertSame(15000, $this->tiles()['omzet']['value']);
        $this->assertSame(0, $this->tiles()['offertes_akkoord']['value']);
        $this->allOn('30dagen');
        $this->assertSame(27500, $this->tiles()['omzet']['value']);
        $this->assertSame(2, $this->tiles()['offertes_akkoord']['value']);
        $this->allOn('jaar');
        $this->assertSame(28300, $this->tiles()['omzet']['value']);
        $this->assertSame(2, $this->tiles()['offertes_akkoord']['value']);
        $this->assertSame('Dit jaar', $this->tiles()['omzet']['period']);
        $this->assertSame(19150, $this->tiles()['webshop_omzet']['value']);
    }

    public function test_a_kpi_of_a_module_that_is_off_is_gone_and_order_and_choice_are_kept(): void
    {
        $this->seedData();
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/dashboard-kpis', ['items' => [['key' => 'offertes', 'enabled' => true], ['key' => 'openstaand', 'enabled' => true], ['key' => 'werkorders_open', 'enabled' => true]], 'period' => 'week'])->assertOk();
        // What is not in the choice comes last with its default (vervallen, omzet, winst and marge are on by default).
        $this->assertSame(['offertes', 'openstaand', 'werkorders_open', 'vervallen', 'omzet', 'winst', 'marge'], array_keys($this->tiles()));

        app(Modules::class)->update(['facturen' => false]);
        $this->assertSame(['offertes', 'werkorders_open'], array_keys($this->tiles()));
        // A part follows the module it belongs to; the card in Beheer says which KPIs are unavailable.
        $described = $this->getJson('/api/admin/dashboard-kpis')->assertOk();
        $this->assertSame([true, false], [
            data_get(collect((array) $described->json('items'))->firstWhere('key', 'offertes'), 'available'),
            data_get(collect((array) $described->json('items'))->firstWhere('key', 'openstaand'), 'available'),
        ]);
        $this->assertSame('week', $described->json('period'));
        $this->assertSame(KpiCatalog::PERIODS, $described->json('periods'));
        $this->assertCount(count(KpiCatalog::all()), (array) $described->json('items'));
    }

    public function test_the_module_dashboard_cijfers_empties_the_tiles(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        app(Modules::class)->update(['dashboard-cijfers' => false]);
        $this->assertSame([], $this->getJson('/api/kpis')->assertOk()->json('kpis'));
        $this->getJson('/api/admin/dashboard-kpis')->assertOk();
    }

    public function test_only_administrators_may_see_and_change_the_kpis(): void
    {
        $this->getJson('/api/kpis')->assertUnauthorized();
        $this->getJson('/api/admin/dashboard-kpis')->assertUnauthorized();
        $this->putJson('/api/admin/dashboard-kpis', [])->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/kpis')->assertForbidden();
        $this->getJson('/api/admin/dashboard-kpis')->assertForbidden();
        $this->putJson('/api/admin/dashboard-kpis', ['items' => [['key' => 'offertes', 'enabled' => true]], 'period' => 'week'])->assertForbidden();
        $this->assertFalse(app(Settings::class)->isStored('dashboardKpis'));
    }

    public function test_the_choice_is_validated_and_audited(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $this->putJson('/api/admin/dashboard-kpis', [])->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->putJson('/api/admin/dashboard-kpis', ['items' => [['key' => 'bestaat-niet', 'enabled' => true]], 'period' => 'maand'])->assertUnprocessable()->assertJsonValidationErrors('items.0.key');
        $this->putJson('/api/admin/dashboard-kpis', ['items' => [['key' => 'offertes', 'enabled' => true], ['key' => 'offertes', 'enabled' => false]], 'period' => 'maand'])->assertUnprocessable();
        $this->putJson('/api/admin/dashboard-kpis', ['items' => [['key' => 'offertes', 'enabled' => 'ja']], 'period' => 'maand'])->assertUnprocessable()->assertJsonValidationErrors('items.0.enabled');
        $this->putJson('/api/admin/dashboard-kpis', ['items' => [['key' => 'offertes', 'enabled' => true]], 'period' => 'eeuw'])->assertUnprocessable()->assertJsonValidationErrors('period');
        $this->assertFalse(app(Settings::class)->isStored('dashboardKpis'));

        $this->putJson('/api/admin/dashboard-kpis', ['items' => [['key' => 'offertes', 'enabled' => true], ['key' => 'openstaand', 'enabled' => false]], 'period' => '30dagen'])->assertOk();
        $this->assertTrue(AuditEntry::query()->where('event', 'dashboard_kpis.updated')->exists());
        $items = (array) $this->getJson('/api/admin/dashboard-kpis')->json('items');
        $this->assertSame(['offertes', 'openstaand'], array_slice(array_map(static fn ($item): mixed => data_get($item, 'key'), $items), 0, 2));
        $this->assertSame([true, false], [data_get($items, '0.enabled'), data_get($items, '1.enabled')]);
    }

    public function test_the_setting_is_complete_and_forgets_unknown_keys(): void
    {
        $clean = KpiSettings::sanitize(['items' => [['key' => 'omzet', 'enabled' => false], ['key' => 'oude-kpi', 'enabled' => true], ['key' => 'omzet', 'enabled' => true], 'rommel', ['key' => 'offertes']], 'period' => 'onzin']);
        $this->assertSame(['omzet', 'offertes'], array_slice(array_map(static fn ($item): string => $item['key'], $clean['items']), 0, 2));
        $this->assertFalse($clean['items'][0]['enabled']);
        $this->assertTrue($clean['items'][1]['enabled'], 'without a stored choice the default applies');
        $this->assertCount(count(KpiCatalog::all()), $clean['items']);
        $this->assertSame('maand', $clean['period']);
        $this->assertSame(KpiSettings::sanitize(null), KpiSettings::sanitize('geen lijst'));
    }
}
