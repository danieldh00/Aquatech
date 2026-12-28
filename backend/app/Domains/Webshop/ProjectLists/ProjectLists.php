<?php

namespace App\Domains\Webshop\ProjectLists;

use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\Orders\OrderRefused;
use App\Domains\Webshop\ShopPricer;
use Illuminate\Support\Facades\DB;

/**
 * Project lists of a business customer in the webshop (TAK-0044): save a cart under a name and a note, read it back with
 * the CURRENT customer price (never frozen), change, copy and delete it. A list only keeps article codes and
 * quantities; every price comes from ShopPricer for this buyer. A customer has at most MAX_LISTS lists.
 *
 * @phpstan-import-type PricedLine from ShopPricer
 */
final class ProjectLists
{
    public const int MAX_LISTS = 50;

    public function __construct(private readonly ShopPricer $pricer) {}

    /**
     * The lists of the customer, newest change first, with the number of lines and an indicative value excl. VAT: the
     * current unit price (quantity 1) of each article times the quantity, so a quantity tier can make it differ from the
     * total of the opened list.
     *
     * @return list<array{id: string, name: string, note: string|null, status: string, line_count: int, value_excl_cents: int, updated_at: string}>
     */
    public function overview(string $customerId, Buyer $buyer): array
    {
        $lists = ProjectList::query()->where('customer_id', $customerId)->orderByDesc('updated_at')->limit(self::MAX_LISTS)->get();
        if ($lists->isEmpty()) {
            return [];
        }
        $lines = ProjectListLine::query()->whereIn('project_list_id', $lists->pluck('id')->all())->get(['project_list_id', 'code', 'qty']);
        $codes = [];
        foreach ($lines as $line) {
            $codes[$line->code] = true;
        }
        $wanted = [];
        foreach (array_keys($codes) as $code) {
            $wanted[] = ['code' => (string) $code, 'qty' => 1];
        }
        $unit = [];
        // The pricer takes at most MAX_LINES codes at a time.
        foreach (array_chunk($wanted, ShopPricer::MAX_LINES) as $chunk) {
            $current = $this->pricer->price($chunk, $buyer)['lines'];
            $gone = $this->pricer->undeliverable($current);
            foreach ($current as $priced) {
                // The same sum as inside the list, where an article that cannot be ordered has no price.
                $unit[$priced['code']] = in_array($priced['code'], $gone, true) ? 0 : $priced['unit_excl_cents'];
            }
        }
        $count = [];
        $value = [];
        foreach ($lines as $line) {
            $count[$line->project_list_id] = ($count[$line->project_list_id] ?? 0) + 1;
            $value[$line->project_list_id] = ($value[$line->project_list_id] ?? 0) + ($unit[$line->code] ?? 0) * $line->qty;
        }

        $out = [];
        foreach ($lists as $list) {
            $out[] = [
                'id' => $list->id, 'name' => $list->name, 'note' => $list->note, 'status' => $list->status,
                'line_count' => $count[$list->id] ?? 0, 'value_excl_cents' => $value[$list->id] ?? 0,
                'updated_at' => $list->updated_at?->toIso8601String() ?? '',
            ];
        }

        return $out;
    }

    /**
     * One list with its lines priced now for this buyer. A line whose article cannot be bought anymore stays, marked
     * `available: false` ("niet meer leverbaar").
     *
     * @return array<string, mixed>
     *
     * @throws OrderRefused
     */
    public function show(string $customerId, string $id, Buyer $buyer): array
    {
        $list = $this->find($customerId, $id);
        $stored = ProjectListLine::query()->where('project_list_id', $list->id)->orderBy('position')->get(['code', 'qty']);
        $wanted = [];
        foreach ($stored as $line) {
            $wanted[] = ['code' => $line->code, 'qty' => $line->qty];
        }
        $current = $wanted === [] ? [] : $this->pricer->price($wanted, $buyer)['lines'];
        $gone = $this->pricer->undeliverable($current);
        $priced = [];
        $names = [];
        foreach ($current as $line) {
            $names[$line['code']] = $line['name'];
            if (! in_array($line['code'], $gone, true)) {
                $priced[$line['code']] = $line;
            }
        }

        $lines = [];
        $total = 0;
        foreach ($stored as $line) {
            $found = $priced[$line->code] ?? null;
            $total += $found['line_excl_cents'] ?? 0;
            $lines[] = $found === null
                ? ['code' => $line->code, 'qty' => $line->qty, 'available' => false, 'name' => $names[$line->code] ?? $line->code, 'unit' => '', 'unit_excl_cents' => null, 'line_excl_cents' => null, 'in_stock' => null]
                : ['code' => $line->code, 'qty' => $line->qty, 'available' => true, 'name' => $found['name'], 'unit' => $found['unit'], 'unit_excl_cents' => $found['unit_excl_cents'], 'line_excl_cents' => $found['line_excl_cents'], 'in_stock' => $found['enough']];
        }

        return [
            'id' => $list->id, 'name' => $list->name, 'note' => $list->note, 'status' => $list->status,
            'updated_at' => $list->updated_at?->toIso8601String() ?? '', 'lines' => $lines, 'total_excl_cents' => $total,
        ];
    }

    /**
     * Saves a cart as a new list.
     *
     * @param  list<array{code: string, qty: int}>  $lines
     * @return string the id of the new list
     *
     * @throws OrderRefused
     */
    public function create(string $customerId, string $name, ?string $note, array $lines): string
    {
        return DB::transaction(function () use ($customerId, $name, $note, $lines): string {
            // Serialised per customer: the limit holds for two saves at once.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['webshop:project-lists:'.$customerId]);
            if (ProjectList::query()->where('customer_id', $customerId)->count() >= self::MAX_LISTS) {
                throw new OrderRefused(409, 'project_list_limit');
            }
            $list = ProjectList::query()->create(['customer_id' => $customerId, 'name' => $name, 'note' => $note, 'status' => ProjectList::CONCEPT]);
            $this->storeLines($list, $lines);

            return $list->id;
        });
    }

    /**
     * Changes the name, the note and/or the lines (the lines are replaced as a whole). Any change of a list that was
     * quote-requested sets it back to concept.
     *
     * @param  array{name?: string, note?: string|null, lines?: list<array{code: string, qty: int}>}  $changes
     *
     * @throws OrderRefused
     */
    public function update(string $customerId, string $id, array $changes): void
    {
        DB::transaction(function () use ($customerId, $id, $changes): void {
            $list = $this->find($customerId, $id, true);
            if (array_key_exists('name', $changes)) {
                $list->name = $changes['name'];
            }
            if (array_key_exists('note', $changes)) {
                $list->note = $changes['note'];
            }
            if (isset($changes['lines'])) {
                ProjectListLine::query()->where('project_list_id', $list->id)->delete();
                $this->storeLines($list, $changes['lines']);
            }
            $list->status = ProjectList::CONCEPT;
            $list->save();
        });
    }

    /**
     * Copies a list under a new name (default: the name and " (kopie)").
     *
     * @return string the id of the copy
     *
     * @throws OrderRefused
     */
    public function copy(string $customerId, string $id): string
    {
        $list = $this->find($customerId, $id);
        $lines = [];
        foreach (ProjectListLine::query()->where('project_list_id', $list->id)->orderBy('position')->get(['code', 'qty']) as $line) {
            $lines[] = ['code' => $line->code, 'qty' => $line->qty];
        }

        return $this->create($customerId, mb_substr($list->name, 0, 120 - 9).' (kopie)', $list->note, $lines);
    }

    /**
     * Deletes a list with its lines.
     *
     * @throws OrderRefused
     */
    public function delete(string $customerId, string $id): void
    {
        $this->find($customerId, $id)->delete();
    }

    /**
     * @throws OrderRefused
     */
    private function find(string $customerId, string $id, bool $lock = false): ProjectList
    {
        $query = ProjectList::query()->where('customer_id', $customerId)->whereKey($id);

        return ($lock ? $query->lockForUpdate() : $query)->first() ?? throw new OrderRefused(404, 'project_list_not_found');
    }

    /**
     * @param  list<array{code: string, qty: int}>  $lines
     */
    private function storeLines(ProjectList $list, array $lines): void
    {
        $merged = [];
        foreach ($lines as $line) {
            $merged[$line['code']] = ($merged[$line['code']] ?? 0) + $line['qty'];
        }
        $position = 0;
        foreach ($merged as $code => $qty) {
            // Merged duplicates never go above the highest quantity per line.
            ProjectListLine::query()->create(['project_list_id' => $list->id, 'position' => $position++, 'code' => (string) $code, 'qty' => min($qty, ShopPricer::MAX_QTY)]);
        }
    }
}
