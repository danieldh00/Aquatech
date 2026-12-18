<?php

namespace App\Domains\StockCounts;

use App\Support\Legacy\LegacySchema;
use App\Support\Legacy\LegacyValue;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;

/**
 * Takes the stock counts of the old app over (TAK-0098): the counts with their frozen lines and every entry, with the
 * same ids, so an open count can be continued in the new app and a closed one stays readable (statement, form, Excel).
 *
 * Articles must be here first (same ids). A second run leaves what exists alone (by id), so nothing is ever
 * overwritten. A count whose number is already taken, a second running count (only one may run) or a second closed year
 * count of the same year is skipped and counted. Lines of articles that are not here are skipped; so are their entries.
 */
final class LegacyStockCountImport
{
    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * @return array<string, int> counts for the report
     */
    public function run(LegacySchema $legacy, string $legacyTenantId, bool $dryRun): array
    {
        $counts = ['counts' => 0, 'counts_skipped' => 0, 'lines' => 0, 'lines_skipped' => 0, 'entries' => 0, 'entries_skipped' => 0];
        if (! $legacy->has('stock_counts') || ! $legacy->has('stock_count_lines') || ! $legacy->has('stock_count_entries')) {
            return $counts;
        }

        $tenantId = $this->tenancy->id();
        DB::beginTransaction();
        try {
            $imported = $this->importCounts($legacy, $legacyTenantId, $tenantId, $counts);
            $lines = $this->importLines($legacy, $legacyTenantId, $tenantId, $imported, $counts);
            $this->importEntries($legacy, $legacyTenantId, $tenantId, $lines, $counts);
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        return $counts;
    }

    /**
     * @param  array<string, int>  $counts
     * @return array<string, true> ids of the counts that were added now
     */
    private function importCounts(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array &$counts): array
    {
        $existing = DB::table('stock_counts')->where('tenant_id', $tenantId)->get(['id', 'number', 'status', 'kind', 'reference_year']);
        $ids = [];
        $numbers = [];
        $running = false;
        $years = [];
        foreach ($existing as $row) {
            $ids[LegacyValue::id($row->id)] = true;
            $numbers[LegacyValue::text($row->number, 20)] = true;
            $running = $running || $row->status === StockCount::COUNTING;
            if ($row->status === StockCount::CLOSED && $row->kind === StockCount::YEAR) {
                $years[LegacyValue::int($row->reference_year)] = true;
            }
        }
        $users = $this->userIds($tenantId);
        $imported = [];
        $query = $legacy->table('stock_counts')->where('tenant_id', $legacyTenantId)->orderBy('created_at');
        foreach ($query->get(['id', 'number', 'reference_year', 'reference_date', 'frozen_at', 'kind', 'status', 'threshold', 'created_at', 'created_by', 'closed_by', 'scope', 'note', 'summary', 'created_by_name', 'closed_at', 'closed_by_name']) as $old) {
            $id = LegacyValue::id($old->id);
            $number = LegacyValue::text($old->number, 20);
            $year = LegacyValue::int($old->reference_year);
            $referenceDate = LegacyValue::day($old->reference_date);
            $frozenAt = LegacyValue::moment($old->frozen_at);
            $kind = in_array($old->kind, [StockCount::YEAR, StockCount::INTERIM], true) ? (string) $old->kind : null;
            $status = in_array($old->status, [StockCount::COUNTING, StockCount::CLOSED, StockCount::CANCELLED], true) ? (string) $old->status : null;
            if (isset($ids[$id])) {
                continue;
            }
            if ($kind === null || $status === null || $number === '' || $referenceDate === null || $frozenAt === null
                || isset($numbers[$number])
                || ($status === StockCount::COUNTING && $running)
                || ($status === StockCount::CLOSED && $kind === StockCount::YEAR && isset($years[$year]))) {
                $counts['counts_skipped']++;

                continue;
            }
            $threshold = self::json($old->threshold);
            $createdAt = LegacyValue::moment($old->created_at) ?? $frozenAt;
            $createdBy = LegacyValue::id($old->created_by);
            $closedBy = LegacyValue::id($old->closed_by);
            DB::table('stock_counts')->insert([
                'id' => $id, 'tenant_id' => $tenantId, 'number' => $number, 'kind' => $kind, 'status' => $status,
                'reference_date' => $referenceDate, 'reference_year' => $year, 'frozen_at' => $frozenAt,
                'locations' => json_encode(self::locations($old->scope), JSON_UNESCAPED_UNICODE),
                'threshold_cents' => LegacyValue::cents($threshold['amount'] ?? null) ?? 5000,
                'threshold_pct' => is_numeric($threshold['pct'] ?? null) ? min(1000, max(0, (int) round((float) $threshold['pct']))) : 10,
                'note' => LegacyValue::text($old->note, 300), 'summary' => json_encode((object) self::json($old->summary), JSON_UNESCAPED_UNICODE),
                'created_by' => isset($users[$createdBy]) ? $createdBy : null, 'created_by_name' => LegacyValue::text($old->created_by_name, 120),
                'closed_at' => LegacyValue::moment($old->closed_at), 'closed_by' => isset($users[$closedBy]) ? $closedBy : null,
                'closed_by_name' => LegacyValue::text($old->closed_by_name, 120), 'created_at' => $createdAt, 'updated_at' => $createdAt,
            ]);
            $ids[$id] = true;
            $numbers[$number] = true;
            $running = $running || $status === StockCount::COUNTING;
            if ($status === StockCount::CLOSED && $kind === StockCount::YEAR) {
                $years[$year] = true;
            }
            $imported[$id] = true;
            $counts['counts']++;
        }

        return $imported;
    }

    /**
     * @param  array<string, true>  $imported
     * @param  array<string, int>  $counts
     * @return array<string, string> ids of the lines that were added now => id of their count
     */
    private function importLines(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array $imported, array &$counts): array
    {
        if ($imported === []) {
            return [];
        }
        $articles = DB::table('articles')->where('tenant_id', $tenantId)->pluck('id')->mapWithKeys(static fn (mixed $id): array => [LegacyValue::id($id) => true])->all();
        $users = $this->userIds($tenantId);
        $movements = DB::table('stock_movements')->where('tenant_id', $tenantId)->pluck('id')->mapWithKeys(static fn (mixed $id): array => [LegacyValue::id($id) => true])->all();
        $lines = [];
        $batch = [];
        $query = $legacy->table('stock_count_lines')->where('tenant_id', $legacyTenantId)->orderBy('id');
        foreach ($query->get(['id', 'count_id', 'item_id', 'counted_by', 'movement_id', 'cost_source', 'code', 'name', 'unit', 'ean', 'location', 'expected_qty', 'unit_cost', 'counted_qty', 'counted_at', 'counted_by_name', 'status', 'resolution', 'expected_at_count', 'moved_since', 'difference']) as $old) {
            $countId = LegacyValue::id($old->count_id);
            if (! isset($imported[$countId])) {
                continue;
            }
            $articleId = LegacyValue::id($old->item_id);
            if (! isset($articles[$articleId])) {
                $counts['lines_skipped']++;

                continue;
            }
            $id = LegacyValue::id($old->id);
            $countedBy = LegacyValue::id($old->counted_by);
            $movementId = LegacyValue::id($old->movement_id);
            $source = LegacyValue::text($old->cost_source, 12);
            $batch[] = [
                'id' => $id, 'tenant_id' => $tenantId, 'count_id' => $countId, 'article_id' => $articleId,
                'code' => LegacyValue::text($old->code, 40), 'name' => LegacyValue::text($old->name, 200), 'unit' => LegacyValue::text($old->unit, 20) ?: 'st',
                'ean' => LegacyValue::text($old->ean, 14), 'location' => LegacyValue::text($old->location, 60),
                'expected_qty' => LegacyValue::quantity($old->expected_qty), 'unit_cost_cents' => LegacyValue::cents($old->unit_cost),
                'cost_source' => in_array($source, ['fifo', 'inkoopprijs', 'onbekend'], true) ? $source : 'onbekend',
                'counted_qty' => is_numeric($old->counted_qty) ? LegacyValue::quantity($old->counted_qty) : null,
                'counted_at' => LegacyValue::moment($old->counted_at), 'counted_by' => isset($users[$countedBy]) ? $countedBy : null,
                'counted_by_name' => LegacyValue::text($old->counted_by_name, 120),
                'status' => in_array($old->status, ['open', 'geteld', 'hertellen'], true) ? (string) $old->status : 'open',
                'resolution' => in_array($old->resolution, ['geteld', 'nul', 'ongewijzigd'], true) ? (string) $old->resolution : null,
                'expected_at_count' => is_numeric($old->expected_at_count) ? LegacyValue::quantity($old->expected_at_count) : null,
                'moved_since' => is_numeric($old->moved_since) ? LegacyValue::quantity($old->moved_since) : null,
                'difference' => is_numeric($old->difference) ? LegacyValue::quantity($old->difference) : null,
                'movement_id' => isset($movements[$movementId]) ? $movementId : null,
            ];
            $lines[$id] = $countId;
            $counts['lines']++;
            if (count($batch) >= 500) {
                DB::table('stock_count_lines')->insert($batch);
                $batch = [];
            }
        }
        if ($batch !== []) {
            DB::table('stock_count_lines')->insert($batch);
        }

        return $lines;
    }

    /**
     * @param  array<string, string>  $lines  line id => count id
     * @param  array<string, int>  $counts
     */
    private function importEntries(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array $lines, array &$counts): void
    {
        if ($lines === []) {
            return;
        }
        $users = $this->userIds($tenantId);
        $taken = [];
        foreach (DB::table('stock_count_entries')->where('tenant_id', $tenantId)->pluck('client_id') as $clientId) {
            $taken[LegacyValue::text($clientId, 64)] = true;
        }
        $batch = [];
        $query = $legacy->table('stock_count_entries')->where('tenant_id', $legacyTenantId)->orderBy('counted_at');
        foreach ($query->get(['id', 'line_id', 'client_id', 'counted_at', 'qty', 'user_id', 'user_name']) as $old) {
            $lineId = LegacyValue::id($old->line_id);
            $clientId = LegacyValue::text($old->client_id, 64);
            $countedAt = LegacyValue::moment($old->counted_at);
            if (! isset($lines[$lineId]) || $clientId === '' || isset($taken[$clientId]) || $countedAt === null || ! is_numeric($old->qty)) {
                if (isset($lines[$lineId])) {
                    $counts['entries_skipped']++;
                }

                continue;
            }
            $taken[$clientId] = true;
            $userId = LegacyValue::id($old->user_id);
            $batch[] = [
                'id' => LegacyValue::id($old->id), 'tenant_id' => $tenantId, 'count_id' => $lines[$lineId], 'line_id' => $lineId, 'client_id' => $clientId,
                'quantity' => LegacyValue::quantity($old->qty), 'counted_at' => $countedAt, 'user_id' => isset($users[$userId]) ? $userId : null,
                'user_name' => LegacyValue::text($old->user_name, 120),
            ];
            $counts['entries']++;
            if (count($batch) >= 500) {
                DB::table('stock_count_entries')->insert($batch);
                $batch = [];
            }
        }
        if ($batch !== []) {
            DB::table('stock_count_entries')->insert($batch);
        }
    }

    /**
     * @return array<string, true>
     */
    private function userIds(string $tenantId): array
    {
        $ids = [];
        foreach (DB::table('users')->where('tenant_id', $tenantId)->pluck('id') as $id) {
            $ids[LegacyValue::id($id)] = true;
        }

        return $ids;
    }

    /**
     * A JSON text column as an array; anything else is empty.
     *
     * @return array<string, mixed>
     */
    private static function json(mixed $value): array
    {
        $decoded = is_string($value) ? json_decode($value, true) : $value;

        $result = [];
        foreach (is_array($decoded) ? $decoded : [] as $key => $item) {
            $result[(string) $key] = $item;
        }

        return $result;
    }

    /**
     * The locations of an interim count.
     *
     * @return list<string>
     */
    private static function locations(mixed $value): array
    {
        $locations = [];
        foreach (self::json($value) as $location) {
            $text = LegacyValue::text($location, 60);
            if ($text !== '') {
                $locations[] = $text;
            }
        }

        return $locations;
    }
}
