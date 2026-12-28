<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Stock\CostLayers;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockMovement;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The stock and its value at the end of an earlier day (Melding: TAK-0543).
 */
final class StockOnDateTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-29 12:00', 'Europe/Amsterdam'));
        $this->actingAs(User::factory()->admin()->create());
    }

    private function book(string $articleId, float $pieces, string $kind, int|null|false $cost = false): string
    {
        return app(StockLedger::class)->book($articleId, (int) round($pieces * Quantity::SCALE), $kind, 'handmatig', '', null, $cost);
    }

    /** @return array{0: mixed, 1: array<mixed>} */
    private function shown(string $query = ''): array
    {
        $answer = $this->getJson('/api/stock?show=alle&per_page=200'.$query)->assertOk();
        $lines = [];
        foreach ((array) $answer->json('data') as $line) {
            $this->assertIsArray($line);
            $this->assertIsString($line['code']);
            if ($line['on_hand'] !== '0') {
                $lines[$line['code']] = [$line['on_hand'], $line['value_cents'], $line['value_complete']];
            }
        }

        return [$answer->json('kpis.value_cents'), $lines];
    }

    public function test_the_value_of_31_december_can_still_be_asked_weeks_later(): void
    {
        $article = $this->article('KB-1');
        $this->book($article->id, 10, StockMovement::RECEIPT, 200);
        $this->travelTo(CarbonImmutable::parse('2026-12-31 23:30', 'Europe/Amsterdam'));
        $this->book($article->id, -4, StockMovement::ISSUE);
        $this->travelTo(CarbonImmutable::parse('2027-01-01 00:30', 'Europe/Amsterdam'));
        $this->book($article->id, 5, StockMovement::RECEIPT, 300);
        $this->book($article->id, -7, StockMovement::ISSUE);
        $this->travelTo(CarbonImmutable::parse('2027-01-20 12:00', 'Europe/Amsterdam'));

        $this->assertSame([1200, ['KB-1' => ['6', 1200, true]]], $this->shown('&date=2026-12-31'));
        $this->assertSame([2000, ['KB-1' => ['10', 2000, true]]], $this->shown('&date=2026-12-30'));
        $this->assertSame([0, []], $this->shown('&date=2026-12-28'));

        // Archived meanwhile: it still counts for that day.
        DB::table('articles')->where('id', $article->id)->update(['archived_at' => now()]);
        $file = $this->get('/api/stock/export?date=2026-12-31')->assertOk();
        $this->assertStringContainsString('voorraad-2026-12-31.xlsx', (string) $file->headers->get('Content-Disposition'));
        $table = (new XlsxReader)->read((string) $file->getContent());
        $this->assertSame(['Artikelcode', 'Omschrijving', 'Eenheid', 'Op voorraad', 'Waarde', 'Zonder prijs', 'Gearchiveerd'], $table['headers']);
        $this->assertEquals(['KB-1', 6, 12, 'ja'], [$table['rows'][0]['cells'][0], $table['rows'][0]['cells'][3], $table['rows'][0]['cells'][4], $table['rows'][0]['cells'][6]]);
        $this->assertEquals(['Totaal', 12], [$table['rows'][1]['cells'][0], $table['rows'][1]['cells'][4]]);
    }

    public function test_every_day_gives_later_what_the_screen_showed_then(): void
    {
        $one = $this->article('A-1', 150);
        $two = $this->article('B-2', null);
        $old = $this->article('C-3', 80);
        // Stock without a layer, as an import leaves it: the first booking makes the layer.
        DB::table('stock_levels')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $old->tenant_id, 'article_id' => $old->id, 'on_hand' => 7, 'created_at' => now(), 'updated_at' => now()]);
        $this->book($old->id, 1, StockMovement::RECEIPT, 90);
        $layers = app(CostLayers::class);
        $days = [
            function () use ($one, $two): void {
                $this->book($one->id, 10, StockMovement::RECEIPT, 200);
                $this->book($two->id, 3, StockMovement::RECEIPT, null);
            },
            function () use ($one, $old): void {
                $this->book($one->id, -14, StockMovement::ISSUE);
                $this->book($old->id, -2.5, StockMovement::ISSUE);
            },
            // Fills the shortage of 4 first.
            fn (): string => $this->book($one->id, 9, StockMovement::RECEIPT, 210),
            function () use ($one, $two, $layers): void {
                $movement = $this->book($one->id, 3, StockMovement::COUNT);
                $layers->replace($one->id, $movement, [
                    ['quantity' => 5 * Quantity::SCALE, 'unit_cost_cents' => 100, 'received_at' => now()->toImmutable()->subYear()],
                    ['quantity' => 3 * Quantity::SCALE, 'unit_cost_cents' => 400, 'received_at' => now()->toImmutable()],
                ]);
                $this->book($two->id, 2, StockMovement::RECEIPT, 55);
            },
            fn (): string => $this->book($one->id, -6, StockMovement::ISSUE),
            function () use ($one, $layers): void {
                $layers->replace($one->id, $this->book($one->id, 1, StockMovement::COUNT), [['quantity' => 3 * Quantity::SCALE, 'unit_cost_cents' => 120, 'received_at' => now()->toImmutable()]]);
            },
            fn (): string => $this->book($two->id, -4, StockMovement::ISSUE),
        ];
        $seen = [];
        foreach ($days as $day) {
            $day();
            $seen[now()->timezone('Europe/Amsterdam')->format('Y-m-d')] = $this->shown();
            $this->travel(1)->days();
        }
        foreach ($seen as $date => $shown) {
            $this->assertSame($shown, $this->shown('&date='.$date), $date);
        }
    }

    public function test_a_search_counts_and_values_only_the_articles_found_as_the_excel_file_does(): void
    {
        $this->book($this->article('SLANG-1', 100)->id, 3, StockMovement::RECEIPT, 100);
        $this->book($this->article('POMP-1', 5000)->id, 2, StockMovement::RECEIPT, 5000);
        $today = now()->format('Y-m-d');

        $this->getJson("/api/stock?date={$today}")->assertOk()->assertJsonPath('total', 2)->assertJsonPath('kpis.value_cents', 10300);
        $this->getJson("/api/stock?date={$today}&q=slang")->assertOk()->assertJsonPath('total', 1)->assertJsonPath('kpis.value_cents', 300);
        $rows = (new XlsxReader)->read((string) $this->get("/api/stock/export?date={$today}&q=slang")->assertOk()->getContent())['rows'];
        $this->assertEquals(['Totaal', 3], [$rows[1]['cells'][0], $rows[1]['cells'][4]]);
    }

    public function test_the_date_is_checked_and_the_value_needs_its_right(): void
    {
        $this->book($this->article('KB-1')->id, 2, StockMovement::RECEIPT, 200);
        foreach (['2026-12-30', '31-12-2026', '1999-01-01'] as $wrong) {
            $this->getJson('/api/stock?date='.$wrong)->assertUnprocessable()->assertJsonValidationErrors('date');
        }
        $this->actingAs(User::factory()->withRights('voorraad.inzien')->create());
        $this->assertStringNotContainsString('value_cents', (string) $this->getJson('/api/stock?date=2026-12-29')->assertOk()->getContent());
        $this->assertNotContains('Waarde', (new XlsxReader)->read((string) $this->get('/api/stock/export?date=2026-12-29')->assertOk()->getContent())['headers']);
    }
}
