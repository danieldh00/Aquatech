<?php

namespace App\Domains\StartData;

use App\Domains\Audit\AuditLog;
use App\Domains\Stock\StockTakeover;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use stdClass;

/**
 * Makes the article data and the stock of this Hub equal to what ArticleDataExport wrote, while this Hub is in use (ADR 0200).
 * Rows are matched on their id: new ones are added, different ones replaced, and rows the other Hub does not have any more
 * are deleted. Nothing else changes. All or nothing, and at the end every row is compared with the other Hub.
 *
 * A trial does exactly the same and takes it back, so it meets every problem the real run would meet.
 *
 * @phpstan-import-type StartTable from StartDataTables
 * @phpstan-import-type Stock from StockTakeover
 */
final class ArticleDataTakeover
{
    private const int ROWS_PER_WRITE = 200;

    private const int IDS_PER_QUERY = 1000;

    private const array STOCK_TABLES = ['stock_movements', 'stock_layers', 'stock_cost_entries', 'stock_counts'];

    /** @var array<string, array<string, string>> fingerprint by id, per table, in the other Hub */
    private array $theirs = [];

    /** @var array<string, array<string, int>> when it was made by id, per table, in the other Hub */
    private array $made = [];

    /** @var array<string, array<string, true>> the ids to write, per table */
    private array $write = [];

    /** @var array<string, list<string>> the ids to delete, per table */
    private array $gone = [];

    /** @var array<string, Stock> */
    private array $stockBefore = [];

    public function __construct(
        private readonly Tenancy $tenancy,
        private readonly ArticleDataTables $tables,
        private readonly StartDataRows $rows,
        private readonly StockTakeover $stock,
        private readonly AuditLog $audit,
    ) {}

    /**
     * @param  iterable<string>  $lines
     * @param  bool  $trial  take everything back at the end
     * @param  bool  $replaceOwn  also replace what was changed in this Hub itself
     * @param  bool  $restore  the lines are of this Hub itself, from before it took something over
     *
     * @throws StartDataRefused nothing was changed
     */
    public function run(iterable $lines, bool $trial, bool $replaceOwn, bool $restore = false): ArticleDataReport
    {
        $this->theirs = $this->made = $this->write = $this->gone = [];
        $report = new ArticleDataReport($trial);
        try {
            DB::transaction(function () use ($lines, $trial, $replaceOwn, $restore, $report): void {
                $this->lock();
                $report->equalSince = $this->tables->equalSince();
                $equalBefore = $this->take($lines, $report, $trial, $replaceOwn, $restore);
                if ($trial) {
                    throw new TrialEnded;
                }
                $this->audit->record($restore ? ArticleDataTables::RESTORED_EVENT : 'article_data.taken_over', null, [...$report->forAuditLog(), ...($restore ? ['equal_since' => $equalBefore] : [])]);
            });
        } catch (TrialEnded) {
            // Meant to be: nothing was kept.
        }

        return $report;
    }

    /** Nobody changes articles or stock meanwhile; everybody can still read them. */
    private function lock(): void
    {
        DB::statement("set local lock_timeout = '60s'");
        DB::statement('select pg_advisory_xact_lock(hashtext(?))', ['startgegevens:inlezen']);
        DB::statement('lock table '.implode(', ', [...array_keys(ArticleDataTables::all()), ...self::STOCK_TABLES]).' in share row exclusive mode');
    }

    /**
     * @param  iterable<string>  $lines
     * @return string|null since when the Hub that wrote the lines was equal to another one
     */
    private function take(iterable $lines, ArticleDataReport $report, bool $trial, bool $replaceOwn, bool $restore): ?string
    {
        $head = null;
        $prepared = $ended = $blocked = false;
        $received = 0;
        $table = '';
        /** @var list<stdClass> $waiting */
        $waiting = [];
        /** @var array<string, Stock> $stock */
        $stock = [];
        /** @var list<array{table: string, id: string, column: string, value: string}> $late */
        $late = [];
        foreach ($lines as $line) {
            // Something stands in the way of a trial: the report is complete. Read on, so the other side of the pipe can finish too.
            if ($blocked || trim($line) === '') {
                continue;
            }
            // A row as an object, so an empty {} in a column stays one; the other lines as arrays.
            $row = str_starts_with($line, '{"table":') ? json_decode($line, false, 512, JSON_THROW_ON_ERROR) : null;
            $entry = $row instanceof stdClass ? (array) $row : json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($entry) || $ended) {
                throw new StartDataRefused('De artikelgegevens zijn beschadigd; er is niets gewijzigd.');
            }
            if ($head === null) {
                $head = $this->checkedHead($entry);
                $report->notes($entry['notes'] ?? null);
            } elseif (is_string($entry['prints'] ?? null) && ! $prepared) {
                $this->theirs[$this->known($entry['prints'])] = ($this->theirs[$entry['prints']] ?? []) + $this->prints($entry['rows'] ?? null);
                $this->made[$entry['prints']] = ($this->made[$entry['prints']] ?? []) + $this->moments($entry['made'] ?? null);
            } else {
                if (! $prepared) {
                    $prepared = true;
                    $blocked = ! $this->prepare($report, $trial, $replaceOwn, $restore);
                    if ($blocked) {
                        continue;
                    }
                }
                if (isset($entry['end'])) {
                    $ended = $entry['end'] === $received;
                    if (! $ended) {
                        break;
                    }

                    continue;
                }
                $received++;
                if (is_string($entry['stock'] ?? null)) {
                    $stock[$entry['stock']] = $this->stockLine($entry);

                    continue;
                }
                $of = $this->known($entry['table'] ?? null);
                $row = $entry['row'] ?? null;
                if (! $row instanceof stdClass || ! is_string($row->id ?? null)) {
                    throw new StartDataRefused('De artikelgegevens zijn beschadigd; er is niets gewijzigd.');
                }
                if (! isset($this->write[$of][$row->id])) {
                    continue;
                }
                $rules = ArticleDataTables::all()[$of];
                if ($of !== $table || count($waiting) >= (isset($rules['sealed']) ? 1 : self::ROWS_PER_WRITE)) {
                    $this->store($table, $waiting);
                    $waiting = [];
                    $table = $of;
                }
                $row = $this->rows->received($row, $rules);
                $column = $rules['late'] ?? null;
                if ($column !== null && is_string($row->{$column}) && is_string($row->id)) {
                    $late[] = ['table' => $of, 'id' => $row->id, 'column' => $column, 'value' => $row->{$column}];
                    $row->{$column} = null;
                }
                $waiting[] = $row;
            }
        }
        if ($blocked) {
            return null;
        }
        // The end is missing when the other side stopped halfway.
        if (! $ended) {
            throw new StartDataRefused('De artikelgegevens zijn niet compleet; er is niets gewijzigd.');
        }
        $this->store($table, $waiting);
        foreach ($late as ['table' => $of, 'id' => $id, 'column' => $column, 'value' => $value]) {
            DB::table($of)->where('tenant_id', $this->tenancy->id())->where('id', $id)->update([$column => $value]);
        }
        foreach (array_reverse($this->gone) as $of => $ids) {
            $this->delete($of, $ids);
        }
        $report->stock($this->stockBefore, $stock, $this->stock->take($stock, $this->stockBefore));
        $this->compare($stock);

        return is_string($head['equal_since'] ?? null) ? $head['equal_since'] : null;
    }

    /**
     * Compares the fingerprints, and makes room for what comes: rows nobody points at are deleted, the others let go of their
     * unique values. Before anything is changed it looks at what may not be lost.
     *
     * @return bool false when a trial cannot go on
     */
    private function prepare(ArticleDataReport $report, bool $trial, bool $replaceOwn, bool $restore): bool
    {
        $this->stockBefore = $this->stock->current();
        $different = $deleted = [];
        foreach (ArticleDataTables::all() as $table => $rules) {
            $mine = $this->tables->fingerprints($table, $rules);
            $theirs = $this->theirs[$table] ?? [];
            $new = array_diff_key($theirs, $mine);
            $this->gone[$table] = array_keys(array_diff_key($mine, $theirs));
            $different[$table] = array_keys(array_diff_assoc(array_intersect_key($mine, $theirs), $theirs));
            $this->write[$table] = array_fill_keys([...array_keys($new), ...$different[$table]], true);
            $report->table($table, count($theirs), count($mine), count($new), count($different[$table]), count($this->gone[$table]));
            $own = $this->changedHere($table, [...$this->gone[$table], ...$different[$table]], $report->equalSince);
            $report->own($table, $this->labels($table, $own));
            // On the way back this cannot be told from what the takeover deleted; it returns either way.
            $count = $restore ? 0 : $this->deletedHere($table, $new, $report->equalSince);
            if ($count > 0) {
                $deleted[] = "{$table} ({$count}x)";
            }
        }
        $report->own('voorraad', $this->labels('articles', $this->stock->bookedSince($report->equalSince)));
        $report->own('verwijderd of samengevoegd', $deleted);
        if ($report->hasOwn() && ! $trial && ! $replaceOwn) {
            throw new StartDataRefused("In deze Hub is zelf iets aan artikelen of voorraad gewijzigd; er is niets overgenomen. Dit zou verloren gaan:\n".implode("\n", $report->ownLines()));
        }
        $this->stock->forget($this->gone['articles'] ?? []);
        $report->blockers = [...($this->stock->openCounts() > 0 ? ['er loopt een telling in deze Hub; sluit die eerst af'] : []), ...$this->stillUsed()];
        if ($report->blockers !== []) {
            return $trial ? false : throw new StartDataRefused("Dit staat in de weg; er is niets overgenomen:\n".implode("\n", $report->blockers));
        }
        $loose = ArticleDataTables::loose();
        foreach (array_reverse(array_keys(ArticleDataTables::all())) as $table) {
            if (in_array($table, $loose, true)) {
                $this->delete($table, [...$this->gone[$table], ...$different[$table]]);
                $this->gone[$table] = [];
            } elseif (in_array($table, ArticleDataTables::GO_FIRST, true)) {
                $this->delete($table, $this->gone[$table]);
                $this->gone[$table] = [];
                $this->letGo($table, $different[$table]);
            } else {
                $this->letGo($table, [...$this->gone[$table], ...$different[$table]]);
            }
        }
        $this->stockBefore = array_diff_key($this->stockBefore, array_flip($this->gone['articles'] ?? []));

        return true;
    }

    /**
     * The given rows that were made or changed in this Hub itself; all of them when it was never equal to another one.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function changedHere(string $table, array $ids, ?string $since): array
    {
        if ($since === null) {
            return $ids;
        }
        $own = [];
        foreach (array_chunk($ids, self::IDS_PER_QUERY) as $chunk) {
            $own[] = DB::table($table)->where('tenant_id', $this->tenancy->id())->whereIn('id', $chunk)
                ->where(static fn (Builder $query): Builder => $query->where('updated_at', '>', $since)->orWhere('created_at', '>', $since))->pluck('id')->all();
        }

        return array_values(array_filter(array_merge(...$own), is_string(...)));
    }

    /**
     * The given rows of the other Hub that were there when both were equal, so they were deleted or merged here since.
     *
     * @param  array<string, string>  $missing  by id
     */
    private function deletedHere(string $table, array $missing, ?string $since): int
    {
        $equal = $since === null ? 0 : CarbonImmutable::parse($since)->getTimestamp();

        return count(array_filter(array_keys($missing), fn (string $id): bool => ($this->made[$table][$id] ?? PHP_INT_MAX) < $equal));
    }

    /**
     * Rows that the other Hub does not have any more, but that something in this Hub still points at.
     *
     * @return list<string>
     */
    private function stillUsed(): array
    {
        $used = [];
        foreach (ArticleDataTables::pointersFromOutside() as $key) {
            $found = [];
            foreach (array_chunk($this->gone[$key->target] ?? [], self::IDS_PER_QUERY) as $chunk) {
                $found[] = DB::table($key->source)->where('tenant_id', $this->tenancy->id())->whereIn($key->source_column, $chunk)->distinct()->pluck($key->source_column)->all();
            }
            foreach ($this->labels($key->target, array_values(array_filter(array_merge(...$found), is_string(...)))) as $label) {
                $used[] = "{$key->target} {$label} is in de andere Hub verwijderd, maar wordt hier nog gebruikt in {$key->source}";
            }
        }

        return array_values(array_unique($used));
    }

    /**
     * How a person knows these rows: the article, or the name.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function labels(string $table, array $ids): array
    {
        $columns = Schema::getColumnListing($table);
        $label = match (true) {
            $table === 'articles' => "t.code || ' ' || t.name",
            in_array('article_id', $columns, true) => "coalesce((select a.code || ' ' || a.name from articles a where a.id = t.article_id), t.id::text)",
            in_array('name', $columns, true) => 't.name',
            in_array('code', $columns, true) => 't.code',
            default => 't.id::text',
        };
        $found = [];
        foreach (array_chunk($ids, self::IDS_PER_QUERY) as $chunk) {
            $found[] = DB::table($table, 't')->where('t.tenant_id', $this->tenancy->id())->whereIn('t.id', $chunk)->selectRaw("{$label} as label")->pluck('label')->all();
        }
        $labels = array_values(array_unique(array_filter(array_merge(...$found), is_string(...))));
        sort($labels);

        return $labels;
    }

    /**
     * @param  list<string>  $ids
     */
    private function letGo(string $table, array $ids): void
    {
        $values = array_map(static fn (string $how): mixed => match ($how) {
            'id' => DB::raw('id::text'),
            // Fits in a code of eight characters.
            'short' => DB::raw("'~'||left(md5(id::text), 7)"),
            'null' => null,
            'empty' => '',
            'false' => false,
        }, ArticleDataTables::LET_GO[$table] ?? []);
        foreach ($values === [] ? [] : array_chunk($ids, self::IDS_PER_QUERY) as $chunk) {
            DB::table($table)->where('tenant_id', $this->tenancy->id())->whereIn('id', $chunk)->update($values);
        }
    }

    /**
     * @param  list<string>  $ids
     */
    private function delete(string $table, array $ids): void
    {
        foreach (array_chunk($ids, self::IDS_PER_QUERY) as $chunk) {
            DB::table($table)->where('tenant_id', $this->tenancy->id())->whereIn('id', $chunk)->delete();
        }
    }

    /**
     * Adds the rows, or replaces the ones that are there. PostgreSQL reads every column itself, so amounts, dates and JSON
     * arrive as they were.
     *
     * @param  list<stdClass>  $rows
     */
    private function store(string $table, array $rows): void
    {
        if ($rows === []) {
            return;
        }
        $columns = array_diff(Schema::getColumnListing($table), ['id', 'tenant_id']);
        $replace = implode(', ', array_map(static fn (string $column): string => "\"{$column}\" = excluded.\"{$column}\"", $columns));
        DB::statement("insert into \"{$table}\" select * from jsonb_populate_recordset(null::\"{$table}\", ?::jsonb) on conflict (id) do update set {$replace} where \"{$table}\".tenant_id = excluded.tenant_id", [StartDataRows::json($rows)]);
    }

    /**
     * @param  array<string, Stock>  $stock
     */
    private function compare(array $stock): void
    {
        $wrong = [];
        foreach (ArticleDataTables::all() as $table => $rules) {
            $mine = $this->tables->fingerprints($table, $rules);
            $theirs = $this->theirs[$table] ?? [];
            $count = count(array_diff_assoc($mine, $theirs)) + count(array_diff_key($theirs, $mine));
            if ($count > 0) {
                $wrong[] = "{$table} ({$count})";
            }
        }
        // Loose comparison: the order of the articles does not matter.
        if ($this->stock->current() != $stock) {
            $wrong[] = 'voorraad';
        }
        if ($wrong !== []) {
            throw new StartDataRefused('Na het overnemen was niet alles gelijk, dus er is niets gewijzigd: '.implode(', ', $wrong).'.');
        }
    }

    /**
     * @param  array<mixed>  $head
     * @return array<mixed>
     */
    private function checkedHead(array $head): array
    {
        if (($head['format'] ?? null) !== ArticleDataExport::FORMAT) {
            throw new StartDataRefused('Dit zijn geen artikelgegevens van een Hub; er is niets gewijzigd.');
        }
        if (($head['migration'] ?? null) !== StartDataExport::lastMigration()) {
            throw new StartDataRefused('De twee Hubs hebben niet dezelfde versie. Werk ze allebei bij en probeer het opnieuw; er is niets gewijzigd.');
        }

        return $head;
    }

    private function known(mixed $table): string
    {
        if (! is_string($table) || ! isset(ArticleDataTables::all()[$table])) {
            throw new StartDataRefused('De artikelgegevens bevatten iets onbekends; er is niets gewijzigd.');
        }

        return $table;
    }

    /**
     * @return array<string, string>
     */
    private function prints(mixed $rows): array
    {
        $prints = [];
        foreach (is_array($rows) ? $rows : [] as $id => $print) {
            if (is_string($id) && is_string($print)) {
                $prints[$id] = $print;
            }
        }

        return $prints;
    }

    /**
     * @return array<string, int>
     */
    private function moments(mixed $rows): array
    {
        $moments = [];
        foreach (is_array($rows) ? $rows : [] as $id => $made) {
            if (is_string($id) && is_int($made)) {
                $moments[$id] = $made;
            }
        }

        return $moments;
    }

    /**
     * @param  array<mixed>  $entry
     * @return Stock
     */
    private function stockLine(array $entry): array
    {
        $layers = [];
        foreach (is_array($entry['layers'] ?? null) ? $entry['layers'] : [] as $layer) {
            if (! is_array($layer) || ! is_string($layer['quantity'] ?? null) || ! is_string($layer['received_at'] ?? null) || ! is_string($layer['freight_source'] ?? null)) {
                throw new StartDataRefused('De voorraad is beschadigd; er is niets gewijzigd.');
            }
            $cost = $layer['unit_cost_cents'] ?? null;
            $freight = $layer['freight_cents'] ?? null;
            $layers[] = ['quantity' => $layer['quantity'], 'unit_cost_cents' => is_int($cost) ? $cost : null, 'freight_cents' => is_int($freight) ? $freight : null,
                'freight_source' => $layer['freight_source'], 'received_at' => $layer['received_at']];
        }

        return ['on_hand' => is_string($entry['on_hand'] ?? null) ? $entry['on_hand'] : throw new StartDataRefused('De voorraad is beschadigd; er is niets gewijzigd.'), 'layers' => $layers];
    }
}
