<?php

namespace Tests\Feature\Domains\StartData;

use App\Domains\Articles\Article;
use App\Domains\StartData\ArticleDataExport;
use App\Domains\StartData\ArticleDataReport;
use App\Domains\StartData\ArticleDataTables;
use App\Domains\StartData\ArticleDataTakeover;
use App\Domains\StartData\StartDataRefused;
use App\Domains\Stock\CostLayers;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockConsistency;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockMovement;
use App\Domains\Stock\StockOnDate;
use App\Domains\TestData\TestDataSet;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Bringing a production Hub that is in use up to date with the article data of the test stand (ADR 0200). One database plays both
 * Hubs: first it is the test stand and its data is written out, then it is changed into production as it was before.
 */
final class ArticleDataTakeoverTest extends TestCase
{
    use RefreshDatabase;

    private string $article;

    private string $second;

    protected function setUp(): void
    {
        parent::setUp();
        app(TestDataSet::class)->fill();
        $this->travel(-3)->days();
        DB::table('articles')->update(['created_at' => now(), 'updated_at' => now()]);
        DB::table('stock_movements')->update(['created_at' => now()]);
        $this->article = $this->text(DB::table('articles')->where('is_group', false)->orderBy('code')->value('id'));
        $this->second = $this->text(DB::table('articles')->where('is_group', false)->orderBy('code')->offset(1)->value('id'));
        $this->travelBack();
    }

    public function test_new_changed_and_deleted_rows_come_along_and_everything_else_stays(): void
    {
        $category = $this->insert('item_categories', ['name' => 'Pompen', 'level' => 1]);
        DB::table('articles')->where('id', $this->article)->update(['category_id' => $category, 'name' => 'Nieuwe naam', 'sale_price_cents' => 1234]);
        $this->insert('article_images', ['article_id' => $this->article, 'name' => 'a.webp', 'mime' => 'image/webp', 'width' => 1, 'height' => 1, 'size_bytes' => 4, 'content_hash' => 'h', 'data' => Crypt::encryptString("\x00\xff\x01x")]);
        $lines = $this->export();

        // Production as it was: another category, another name, no picture, and a supplier that is gone on the test stand.
        $this->otherKey();
        $this->travel(-2)->days();
        $old = $this->insert('item_categories', ['name' => 'Oud', 'level' => 1]);
        DB::table('articles')->where('id', $this->article)->update(['category_id' => $old, 'name' => 'Oude naam', 'sale_price_cents' => 1]);
        DB::table('article_images')->delete();
        DB::table('item_categories')->where('id', $category)->delete();
        $supplier = $this->insert('suppliers', ['name' => 'Weg BV', 'code' => 'WEG']);
        $this->travelBack();
        $this->equalNow(daysAgo: 1);
        $customers = DB::table('customers')->orderBy('id')->get()->toJson();
        $settings = DB::table('settings')->orderBy('id')->get()->toJson();
        $quotes = DB::table('quote_lines')->orderBy('id')->get()->toJson();

        $report = $this->takeOver($lines);

        $row = DB::table('articles')->where('id', $this->article)->sole();
        $this->assertSame(['Nieuwe naam', 1234, $category], [$row->name, $row->sale_price_cents, $row->category_id]);
        $this->assertSame("\x00\xff\x01x", Crypt::decryptString($this->text(DB::table('article_images')->sole()->data)));
        $this->assertFalse(DB::table('item_categories')->where('id', $old)->exists());
        $this->assertFalse(DB::table('suppliers')->where('id', $supplier)->exists());
        $this->assertSame([$customers, $settings, $quotes], [DB::table('customers')->orderBy('id')->get()->toJson(), DB::table('settings')->orderBy('id')->get()->toJson(), DB::table('quote_lines')->orderBy('id')->get()->toJson()]);
        $this->assertStringContainsString('elke rij en alle voorraad is gelijk', implode("\n", $report->lines()));

        // Again: nothing differs any more.
        $this->assertSame(0, $this->takeOver($lines)->forAuditLog()['added'] + $this->takeOver($lines)->forAuditLog()['replaced']);
    }

    public function test_unique_values_may_move_from_one_row_to_another(): void
    {
        $codes = DB::table('articles')->whereIn('id', [$this->article, $this->second])->pluck('code', 'id')->all();
        $supplier = $this->text(DB::table('suppliers')->value('id'));
        $other = $this->insert('suppliers', ['name' => 'Tweede BV', 'code' => 'L2']);
        DB::table('article_suppliers')->where('article_id', $this->article)->delete();
        $first = $this->insert('article_suppliers', ['article_id' => $this->article, 'supplier_id' => $supplier, 'preferred' => true]);
        $last = $this->insert('article_suppliers', ['article_id' => $this->article, 'supplier_id' => $other, 'preferred' => false]);
        $alias = $this->insert('article_aliases', ['article_id' => $this->article, 'alias' => 'X1', 'kind' => 'ean']);
        $aliasTwo = $this->insert('article_aliases', ['article_id' => $this->second, 'alias' => 'X2', 'kind' => 'ean']);
        $lines = $this->export();

        // In production the codes, the preferred supplier and the two other names are the other way round.
        $this->exchange('articles', 'code', $this->article, $this->second);
        DB::table('article_suppliers')->where('id', $first)->update(['preferred' => false]);
        DB::table('article_suppliers')->where('id', $last)->update(['preferred' => true]);
        $this->exchange('article_aliases', 'alias', $alias, $aliasTwo);
        $this->equalNow();
        $this->takeOver($lines);

        $this->assertEquals($codes, DB::table('articles')->whereIn('id', [$this->article, $this->second])->pluck('code', 'id')->all());
        $this->assertTrue(DB::table('article_suppliers')->where('id', $first)->value('preferred'));
        $this->assertSame('X1', DB::table('article_aliases')->where('id', $alias)->value('alias'));
    }

    public function test_stock_comes_along_with_its_value_and_keeps_adding_up(): void
    {
        $ledger = app(StockLedger::class);
        $movement = $ledger->book($this->article, 10 * Quantity::SCALE, StockMovement::RECEIPT, 'handmatig', '', null, 250);
        app(CostLayers::class)->setFreight($this->text(DB::table('stock_layers')->where('movement_id', $movement)->value('id')), 100, CostLayers::INVOICE);
        $ledger->book($this->article, -55 * Quantity::SCALE, StockMovement::ISSUE, 'bestelling', '', null);
        // An archived article and one below zero have stock too.
        DB::table('articles')->where('id', $this->second)->update(['archived_at' => now()]);
        $third = $this->text(DB::table('articles')->where('is_group', false)->orderBy('code')->offset(2)->value('id'));
        $ledger->book($third, -60 * Quantity::SCALE, StockMovement::ISSUE, 'bestelling', '', null);
        $value = app(CostLayers::class)->totalValue();
        $onHand = $this->onHand();
        $lines = $this->export();

        $this->emptyStock();
        $this->equalNow();
        $report = $this->takeOver($lines);

        $this->assertSame($onHand, $this->onHand());
        $this->assertEquals('5.0000', DB::table('stock_levels')->where('article_id', $this->article)->value('on_hand'));
        $this->assertEquals($value, app(CostLayers::class)->totalValue());
        $layer = DB::table('stock_layers')->where('article_id', $this->article)->sole();
        $this->assertEquals(['5.0000', 250, 50, 'handmatig'], [$layer->remaining, $layer->unit_cost_cents, $layer->freight_cents, $layer->freight_source]);
        $differences = app(StockConsistency::class)->differences();
        $this->assertSame([[], []], [$differences['movements'], $differences['layers']]);
        $this->assertSame(0, DB::table('stock_movements')->where('source', '<>', 'overzetten')->count());
        $text = implode("\n", $report->lines());
        $this->assertStringContainsString('waarvan 1 artikelen onder nul', $text);
        $this->assertStringContainsString('(test)bestellingen of werkorders veranderd, kijk die na: 2', $text);

        // A second time, after one more receipt on the other side: only that article moves.
        $more = array_map(fn (string $line): string => str_contains($line, "{\"stock\":\"{$this->article}\"") ? str_replace('"on_hand":"5.0000"', '"on_hand":"6.0000"', $line) : $line, $lines);
        $this->assertSame(1, $this->takeOver($more)->forAuditLog()['stock_changed']);
        $this->assertEquals(['1.0000', '6.0000'], array_values((array) DB::table('stock_movements')->where('article_id', $this->article)->orderByDesc('id')->first(['quantity', 'balance'])));
    }

    public function test_the_stock_value_on_an_earlier_date_stays_after_the_takeover_and_the_way_back(): void
    {
        // The other Hub: nothing of the first article, and the same quantity of the second one at another price.
        $theirs = $this->export();
        $theirs = array_values(array_filter($theirs, fn (string $line): bool => ! str_contains($line, "{\"stock\":\"{$this->article}\"")));
        array_pop($theirs);
        $theirs[] = '{"end":'.(count(array_filter($theirs, static fn (string $line): bool => preg_match('/^{"(table|stock)":/', $line) === 1))).'}';
        $theirs = array_map(fn (string $line): string => str_contains($line, "{\"stock\":\"{$this->second}\"") ? (string) preg_replace('/"unit_cost_cents":\d+/', '"unit_cost_cents":9999', $line) : $line, $theirs);
        $this->travel(-1)->days();
        $layer = DB::table('stock_layers')->where('article_id', $this->article)->where('remaining', '>', 0)->value('id');
        app(CostLayers::class)->setFreight($this->text($layer), 333, CostLayers::MANUAL);
        $this->travelBack();
        $this->equalNow();
        $mine = $this->export();
        $value = fn (CarbonImmutable $until): array => app(StockOnDate::class)->values($until);
        $this->travel(2)->days();
        $yesterday = CarbonImmutable::now()->subDay();
        $before = $value($yesterday);
        $this->assertGreaterThan(0, $before[$this->article]['value_cents']);

        $this->takeOver($theirs);
        $this->assertEquals($before, $value($yesterday));
        // Freight leaves with the same sign as the quantity, as in CostLayers::record().
        $this->assertSame(-333, DB::table('stock_cost_entries')->where('layer_id', $layer)->where('quantity', '<', 0)->orderByDesc('id')->value('freight_cents'));
        $moved = $value(CarbonImmutable::now()->addDay());
        $this->assertArrayNotHasKey($this->article, $moved);
        $this->assertNotEquals($before[$this->second], $moved[$this->second]);

        $between = CarbonImmutable::now()->addDay();
        $this->travel(2)->days();
        $this->takeOver($mine, restore: true);
        $this->assertEquals([$before, $moved, $before], [$value($yesterday), $value($between), $value(CarbonImmutable::now()->addDay())]);
        $this->assertSame([[], []], array_values(array_slice(app(StockConsistency::class)->differences(), 0, 2)));
    }

    public function test_a_trial_that_meets_a_blocker_reads_everything_so_the_other_side_can_finish(): void
    {
        $lines = $this->export();
        $this->equalNow();
        $this->insert('stock_counts', ['number' => 'VT2027-01', 'kind' => 'tussentijds', 'status' => 'tellen', 'reference_date' => '2027-01-02', 'reference_year' => 2027, 'frozen_at' => now()]);
        $read = 0;
        $counted = (function () use ($lines, &$read) {
            foreach ($lines as $line) {
                $read++;
                yield $line;
            }
        })();

        $report = app()->make(ArticleDataTakeover::class)->run($counted, true, false);

        $this->assertStringContainsString('er loopt een telling', implode("\n", $report->lines()));
        $this->assertSame(count($lines), $read);
    }

    public function test_a_trial_changes_nothing_and_shows_what_would_happen(): void
    {
        $lines = $this->export();
        DB::table('articles')->where('id', $this->article)->update(['name' => 'Anders']);
        $this->emptyStock();
        $this->equalNow();
        $before = [DB::table('articles')->orderBy('id')->get()->toJson(), DB::table('audit_log')->count()];

        $text = implode("\n", $this->takeOver($lines, trial: true)->lines());

        $this->assertStringContainsString('PROEFRONDE: er is niets gewijzigd', $text);
        $this->assertMatchesRegularExpression('/^articles +\d+ +\d+ +0 +1 +0$/m', $text);
        $this->assertStringContainsString('overnemen kan', $text);
        $this->assertSame($before, [DB::table('articles')->orderBy('id')->get()->toJson(), DB::table('audit_log')->count()]);
        $this->assertSame(0, DB::table('stock_movements')->count());
    }

    public function test_what_was_done_in_this_hub_itself_is_only_replaced_when_asked(): void
    {
        $link = $this->insert('article_suppliers', ['article_id' => $this->second, 'supplier_id' => $this->insert('suppliers', ['name' => 'Enige BV', 'code' => 'ENIG'])]);
        DB::table('article_suppliers')->where('id', $link)->update(['created_at' => now()->subDays(3)]);
        $lines = $this->export();
        $this->emptyStock();
        $this->equalNow(daysAgo: 1);
        // The only supplier of an article was taken away here: no row is left that says so.
        DB::table('article_suppliers')->where('id', $link)->delete();
        $made = $this->insert('suppliers', ['name' => 'Hier gemaakt BV', 'code' => 'HIER']);
        DB::table('articles')->where('id', $this->article)->update(['name' => 'Hier veranderd', 'updated_at' => now()]);
        app(StockLedger::class)->book($this->second, Quantity::SCALE, StockMovement::RECEIPT, 'handmatig', '', null, 100);

        $refused = $this->refusal($lines);
        foreach (['Hier gemaakt BV', 'Hier veranderd', 'voorraad: 1', 'article_suppliers (1x)'] as $part) {
            $this->assertStringContainsString($part, $refused);
        }
        $this->assertTrue(DB::table('suppliers')->where('id', $made)->exists());
        $this->assertStringContainsString('dat zou vervangen worden', implode("\n", $this->takeOver($lines, trial: true)->lines()));

        $this->takeOver($lines, replaceOwn: true);
        $this->assertFalse(DB::table('suppliers')->where('id', $made)->exists());
        $this->assertNotSame('Hier veranderd', DB::table('articles')->where('id', $this->article)->value('name'));
    }

    public function test_an_article_that_a_document_uses_is_never_deleted(): void
    {
        $lines = $this->export();
        $this->emptyStock();
        $article = Article::query()->whereKey($this->article)->sole()->replicate()->forceFill(['code' => 'HIER-1', 'ean' => null, 'manufacturer_code' => '']);
        $article->save();
        $line = DB::table('quote_lines')->value('id');
        DB::table('quote_lines')->where('id', $line)->update(['article_id' => $article->id]);
        $this->equalNow();

        $this->assertStringContainsString('HIER-1', $this->refusal($lines, replaceOwn: true));
        $this->assertStringContainsString('STAAT IN DE WEG: articles HIER-1', implode("\n", $this->takeOver($lines, trial: true)->lines()));
        $this->assertSame($article->id, DB::table('quote_lines')->where('id', $line)->value('article_id'));
    }

    public function test_the_way_back_removes_what_the_takeover_added(): void
    {
        $new = $this->article;
        DB::table('articles')->where('id', $new)->update(['created_at' => now()]);
        $theirs = $this->export();
        foreach (['quote_lines', 'web_order_lines', 'invoice_lines'] as $table) {
            DB::table($table)->where('article_id', $new)->update(['article_id' => null]);
        }
        $this->emptyStock();
        DB::table('article_components')->delete();
        DB::table('articles')->where('id', $new)->delete();
        $this->equalNow(daysAgo: 1);
        $mine = $this->export();
        $before = DB::table('articles')->orderBy('id')->get()->toJson();

        $this->takeOver($theirs);
        $this->assertSame(1, DB::table('stock_movements')->where('article_id', $new)->count());
        $this->takeOver($mine, restore: true);

        $this->assertSame($before, DB::table('articles')->orderBy('id')->get()->toJson());
        $this->assertSame([], array_filter($this->onHand(), static fn (mixed $quantity): bool => $quantity !== '0.0000'));
        $this->assertSame([[], []], array_values(array_slice(app(StockConsistency::class)->differences(), 0, 2)));
    }

    public function test_after_the_way_back_own_work_is_still_recognised(): void
    {
        $theirs = $this->export();
        $this->equalNow(daysAgo: 2);
        DB::table('articles')->where('id', $this->article)->update(['name' => 'Hier veranderd', 'updated_at' => now()->subDay()]);
        $mine = $this->export();

        $this->takeOver($theirs, replaceOwn: true);
        $this->takeOver($mine, restore: true);

        $this->assertSame('Hier veranderd', DB::table('articles')->where('id', $this->article)->value('name'));
        $this->assertStringContainsString('Hier veranderd', $this->refusal($theirs));
        $this->takeOver($theirs, replaceOwn: true);
        $this->assertNotSame('Hier veranderd', DB::table('articles')->where('id', $this->article)->value('name'));
    }

    public function test_suppliers_that_were_saved_again_come_along_under_their_new_id(): void
    {
        $supplier = $this->insert('suppliers', ['name' => 'Opnieuw BV', 'code' => 'OPN']);
        DB::table('article_suppliers')->where('article_id', $this->article)->delete();
        $link = fn (int $cents): string => $this->insert('article_suppliers', ['article_id' => $this->article, 'supplier_id' => $supplier, 'preferred' => true, 'cost_price_cents' => $cents]);
        $pack = fn (string $of): string => $this->insert('article_supplier_packs', ['article_supplier_id' => $of, 'name' => 'Doos', 'qty' => 10, 'sort' => 0]);
        $new = $link(200);
        $newPack = $pack($new);
        $lines = $this->export();

        // Saving the suppliers of an article deletes its links and makes them again.
        DB::table('article_suppliers')->where('id', $new)->delete();
        $pack($link(100));
        DB::table('article_suppliers')->where('article_id', $this->article)->update(['created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3)]);
        DB::table('article_supplier_packs')->update(['created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3)]);
        $this->equalNow(daysAgo: 1);
        $this->takeOver($lines, trial: true);
        $this->takeOver($lines);

        $this->assertSame([$new => 200], DB::table('article_suppliers')->where('article_id', $this->article)->pluck('cost_price_cents', 'id')->all());
        $this->assertSame([$newPack], DB::table('article_supplier_packs')->pluck('id')->all());
    }

    public function test_an_open_count_incomplete_foreign_or_older_data_changes_nothing(): void
    {
        $lines = $this->export();
        $this->equalNow();
        DB::table('articles')->where('id', $this->article)->update(['name' => 'Anders']);

        $this->assertStringContainsString('niet compleet', $this->refusal(array_slice($lines, 0, -1)));
        $this->assertStringContainsString('niet compleet', $this->refusal([...array_slice($lines, 0, -2), $lines[count($lines) - 1]]));
        $this->assertStringContainsString('niet compleet', $this->refusal([]));
        $this->assertStringContainsString('geen artikelgegevens', $this->refusal(['{"format":1}']));
        $this->assertStringContainsString('niet dezelfde versie', $this->refusal(['{"format":2,"migration":"0001_oud"}']));
        $this->assertStringContainsString('iets onbekends', $this->refusal([$lines[0], '{"prints":"users","rows":{}}']));
        $this->assertStringContainsString('beschadigd', $this->refusal([...$lines, '{"end":1}']));
        $this->insert('stock_counts', ['number' => 'VT2027-01', 'kind' => 'tussentijds', 'status' => 'tellen', 'reference_date' => '2027-01-02', 'reference_year' => 2027, 'frozen_at' => now()]);
        $this->assertStringContainsString('er loopt een telling', $this->refusal($lines));
        $this->assertSame('Anders', DB::table('articles')->where('id', $this->article)->value('name'));
    }

    public function test_every_unique_value_of_a_row_that_stays_can_be_let_go(): void
    {
        $fixed = array_diff(array_keys(ArticleDataTables::all()), ArticleDataTables::loose());
        foreach ($fixed as $table) {
            foreach (DB::table('pg_indexes')->whereRaw('schemaname = current_schema()')->where('tablename', $table)->where('indexdef', 'like', 'CREATE UNIQUE%')->where('indexname', 'not like', '%_pkey')->pluck('indexdef') as $index) {
                $index = $this->text($index);
                // A pair that returns under another id: the old row is deleted first.
                if (in_array($table, ArticleDataTables::GO_FIRST, true) && str_contains($index, '(tenant_id, article_id, supplier_id)')) {
                    continue;
                }
                $covered = array_filter(array_keys(ArticleDataTables::LET_GO[$table] ?? []), static fn (string $column): bool => str_contains($index, $column));
                $this->assertNotSame([], $covered, "Add a column of this index to ArticleDataTables::LET_GO: {$index}");
            }
        }
    }

    /**
     * @param  list<string>  $lines
     */
    private function takeOver(array $lines, bool $trial = false, bool $replaceOwn = false, bool $restore = false): ArticleDataReport
    {
        return app()->make(ArticleDataTakeover::class)->run($lines, $trial, $replaceOwn, $restore);
    }

    /**
     * @param  list<string>  $lines
     */
    private function refusal(array $lines, bool $replaceOwn = false): string
    {
        try {
            $this->takeOver($lines, replaceOwn: $replaceOwn);
        } catch (StartDataRefused $refused) {
            return $refused->getMessage();
        }
        $this->fail('Not refused.');
    }

    /**
     * @return list<string>
     */
    private function export(): array
    {
        $lines = [];
        app(ArticleDataExport::class)->write(static function (string $line) use (&$lines): void {
            $lines[] = $line;
        });

        return $lines;
    }

    /** From here on everything that is newer was done in this Hub itself. */
    private function equalNow(int $daysAgo = 0): void
    {
        DB::table('audit_log')->insert(['id' => Str::uuid7()->toString(), 'tenant_id' => app(Tenancy::class)->id(), 'event' => 'start_data.imported', 'occurred_at' => now()->subDays($daysAgo)]);
    }

    /** As after the first fill: no stock and no movements. */
    private function emptyStock(): void
    {
        foreach (['stock_cost_entries', 'stock_layers', 'stock_movements', 'stock_reservations'] as $table) {
            DB::table($table)->delete();
        }
        DB::table('stock_levels')->update(['on_hand' => 0]);
    }

    private function otherKey(): void
    {
        $cipher = config()->string('app.cipher');
        Crypt::swap(new Encrypter(Encrypter::generateKey($cipher), $cipher));
    }

    private function exchange(string $table, string $column, string $one, string $two): void
    {
        $values = DB::table($table)->whereIn('id', [$one, $two])->pluck($column, 'id')->all();
        DB::table($table)->where('id', $one)->update([$column => 'tijdelijk']);
        DB::table($table)->where('id', $two)->update([$column => $values[$one]]);
        DB::table($table)->where('id', $one)->update([$column => $values[$two]]);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function onHand(): array
    {
        return DB::table('stock_levels')->orderBy('article_id')->pluck('on_hand', 'article_id')->all();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function insert(string $table, array $values): string
    {
        $id = Str::uuid7()->toString();
        DB::table($table)->insert([...$values, 'id' => $id, 'tenant_id' => app(Tenancy::class)->id(), 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function text(mixed $value): string
    {
        $this->assertIsString($value);

        return $value;
    }
}
