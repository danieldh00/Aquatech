<?php

namespace App\Domains\Stock\Freight;

use App\Domains\Settings\Legacy\ParkedSettings;
use App\Domains\Stock\CostLayers;
use App\Support\Legacy\LegacySchema;
use App\Support\Legacy\LegacyValue;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Takes the freight of the old app over (ADR 0120), as part of voorraad:import-oud, after the layers and movements:
 * - the setting `freightSettings` (default percentage and units) from the archive of old settings, when not set here;
 * - the freight rules of articles and categories that do not have one here yet;
 * - the freight of the imported layers (amount over the whole received quantity and its source) and the link from a
 *   layer to its movement, so a freight invoice on an old purchase order still finds its receipts;
 * - the booked freight invoices and their share per layer, for the layers that are here.
 * Every part leaves what is already here alone, so a second run changes nothing.
 */
final class LegacyFreightImport
{
    private const array SOURCES = [CostLayers::ESTIMATED, CostLayers::MANUAL, CostLayers::INVOICE];

    public function __construct(private readonly FreightSetup $setup, private readonly ParkedSettings $parked) {}

    /**
     * @param  array<string, int>  $counts
     */
    public function run(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array &$counts): void
    {
        $counts += ['freight_settings' => 0, 'freight_rules' => 0, 'freight_layers' => 0, 'layers_linked' => 0, 'freight_invoices' => 0, 'freight_invoice_layers' => 0];
        $this->settings($counts);
        $this->rules($legacy, $legacyTenantId, $tenantId, 'stock_items', 'article_id', 'articles', $counts);
        $this->rules($legacy, $legacyTenantId, $tenantId, 'item_categories', 'category_id', 'item_categories', $counts);
        $this->layers($legacy, $legacyTenantId, $tenantId, $counts);
        $this->invoices($legacy, $legacyTenantId, $tenantId, $counts);
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function settings(array &$counts): void
    {
        $old = $this->parked->value('freightSettings');
        if (! is_array($old) || $this->setup->isStored()) {
            return;
        }
        $pct = Percent::parse($old['defaultPct'] ?? null) ?? FreightSetup::DEFAULT_PCT_BP;
        $units = is_array($old['units'] ?? null) ? FreightSetup::cleanUnits($old['units']) : FreightSetup::DEFAULT_UNITS;
        $this->setup->save($pct, $units);
        $counts['freight_settings'] = 1;
    }

    /**
     * The rules of one level (articles or categories) whose subject is here and has no rule here yet.
     *
     * @param  array<string, int>  $counts
     */
    private function rules(LegacySchema $legacy, string $legacyTenantId, string $tenantId, string $oldTable, string $column, string $table, array &$counts): void
    {
        if (! $legacy->has($oldTable) || ! $legacy->hasColumn($oldTable, 'freight_mode')) {
            return;
        }
        $here = DB::table($table)->where('tenant_id', $tenantId)->pluck('id')->mapWithKeys(static fn (mixed $id): array => [LegacyValue::id($id) => true])->all();
        $taken = DB::table('freight_rules')->where('tenant_id', $tenantId)->whereNotNull($column)->pluck($column)->mapWithKeys(static fn (mixed $id): array => [LegacyValue::id($id) => true])->all();
        $rows = [];
        $query = $legacy->table($oldTable)->where('tenant_id', $legacyTenantId)->whereIn('freight_mode', [FreightRules::PERCENTAGE, FreightRules::PER_UNIT]);
        foreach ($query->get(['id', 'freight_mode', 'freight_pct', 'freight_per_qty', 'freight_unit']) as $old) {
            $id = LegacyValue::id($old->id);
            if (! isset($here[$id]) || isset($taken[$id])) {
                continue;
            }
            $perUnit = $old->freight_mode === FreightRules::PER_UNIT;
            $perQuantity = is_numeric($old->freight_per_qty) && (float) $old->freight_per_qty > 0 ? LegacyValue::quantity($old->freight_per_qty) : null;
            $rows[] = [
                'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'article_id' => $column === 'article_id' ? $id : null, 'category_id' => $column === 'category_id' ? $id : null,
                'mode' => $old->freight_mode, 'pct_bp' => $perUnit ? null : Percent::parse($old->freight_pct),
                'per_quantity' => $perUnit ? $perQuantity : null, 'unit' => $perUnit ? LegacyValue::text($old->freight_unit, 40) : '',
                'created_at' => now(), 'updated_at' => now(),
            ];
            $taken[$id] = true;
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('freight_rules')->insert($chunk);
        }
        $counts['freight_rules'] += count($rows);
    }

    /**
     * Freight and movement of the layers that came over without them (same ids as in the old app).
     *
     * @param  array<string, int>  $counts
     */
    private function layers(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array &$counts): void
    {
        $withFreight = $legacy->hasColumn('stock_layers', 'freight_amount');
        $withMovement = $legacy->hasColumn('stock_layers', 'movement_id');
        if (! $withFreight && ! $withMovement) {
            return;
        }
        $here = [];
        foreach (DB::table('stock_layers')->where('tenant_id', $tenantId)->where(fn (Builder $match) => $match->whereNull('freight_cents')->orWhereNull('movement_id'))
            ->get(['id', 'freight_cents', 'movement_id']) as $row) {
            $here[LegacyValue::id($row->id)] = ['freight' => $row->freight_cents === null, 'movement' => $row->movement_id === null];
        }
        if ($here === []) {
            return;
        }
        $movements = $withMovement
            ? DB::table('stock_movements')->where('tenant_id', $tenantId)->pluck('id')->mapWithKeys(static fn (mixed $id): array => [LegacyValue::id($id) => true])->all()
            : [];
        $columns = ['id', ...($withFreight ? ['freight_amount', 'freight_source'] : []), ...($withMovement ? ['movement_id'] : [])];
        foreach (array_chunk(array_keys($here), 1000) as $chunk) {
            foreach ($legacy->table('stock_layers')->where('tenant_id', $legacyTenantId)->whereIn('id', $chunk)->get($columns) as $old) {
                $id = LegacyValue::id($old->id);
                $update = [];
                $cents = $withFreight ? LegacyValue::cents($old->freight_amount ?? null) : null;
                if ($here[$id]['freight'] && $cents !== null) {
                    $source = LegacyValue::text($old->freight_source ?? '', 10);
                    $update += ['freight_cents' => $cents, 'freight_source' => in_array($source, self::SOURCES, true) ? $source : CostLayers::MANUAL];
                    $counts['freight_layers']++;
                }
                $movementId = $withMovement ? LegacyValue::id($old->movement_id ?? null) : '';
                if ($here[$id]['movement'] && $movementId !== '' && isset($movements[$movementId])) {
                    $update['movement_id'] = $movementId;
                    $counts['layers_linked']++;
                }
                if ($update !== []) {
                    DB::table('stock_layers')->where('tenant_id', $tenantId)->where('id', $id)->update($update);
                }
            }
        }
    }

    /**
     * The booked freight invoices that are not here yet, with their share in the layers that are here.
     *
     * @param  array<string, int>  $counts
     */
    private function invoices(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array &$counts): void
    {
        if (! $legacy->has('freight_invoices') || ! $legacy->has('freight_invoice_layers')) {
            return;
        }
        $existing = DB::table('freight_invoices')->where('tenant_id', $tenantId)->get(['id', 'carrier', 'invoice_number']);
        $ids = [];
        $numbers = [];
        foreach ($existing as $row) {
            $ids[LegacyValue::id($row->id)] = true;
            $numbers[mb_strtolower(LegacyValue::text($row->carrier, 80).'|'.LegacyValue::text($row->invoice_number, 60))] = true;
        }
        $users = DB::table('users')->where('tenant_id', $tenantId)->pluck('id')->mapWithKeys(static fn (mixed $id): array => [LegacyValue::id($id) => true])->all();
        $invoiceRows = [];
        foreach ($legacy->table('freight_invoices')->where('tenant_id', $legacyTenantId)->orderBy('created_at')
            ->get(['id', 'invoice_number', 'carrier', 'invoice_date', 'amount', 'note', 'created_by', 'created_at']) as $old) {
            $id = LegacyValue::id($old->id);
            $carrier = LegacyValue::text($old->carrier, 80);
            $number = LegacyValue::text($old->invoice_number, 60);
            $amount = LegacyValue::cents($old->amount);
            $key = mb_strtolower($carrier.'|'.$number);
            if (isset($ids[$id]) || isset($numbers[$key]) || $number === '' || $amount === null || $amount <= 0) {
                continue;
            }
            $numbers[$key] = true;
            $createdBy = LegacyValue::id($old->created_by);
            $invoiceRows[$id] = [
                'id' => $id, 'tenant_id' => $tenantId, 'invoice_number' => $number, 'carrier' => $carrier,
                'invoice_date' => LegacyValue::day($old->invoice_date) ?? now()->toDateString(), 'amount_cents' => $amount,
                'note' => LegacyValue::text($old->note, 200), 'created_by' => isset($users[$createdBy]) ? $createdBy : null,
                // The old app kept the name of who booked it in created_by.
                'created_by_name' => isset($users[$createdBy]) ? '' : LegacyValue::text($old->created_by, 120),
                'created_at' => LegacyValue::moment($old->created_at) ?? now(),
            ];
        }
        if ($invoiceRows === []) {
            return;
        }
        foreach (array_chunk(array_values($invoiceRows), 500) as $chunk) {
            DB::table('freight_invoices')->insert($chunk);
        }
        $counts['freight_invoices'] = count($invoiceRows);

        $layers = DB::table('stock_layers')->where('tenant_id', $tenantId)->pluck('article_id', 'id')->mapWithKeys(static fn (mixed $article, mixed $layer): array => [LegacyValue::id($layer) => LegacyValue::id($article)])->all();
        $links = [];
        foreach (array_chunk(array_keys($invoiceRows), 1000) as $chunk) {
            foreach ($legacy->table('freight_invoice_layers')->where('tenant_id', $legacyTenantId)->whereIn('invoice_id', $chunk)->get(['invoice_id', 'layer_id', 'amount', 'created_at']) as $old) {
                $layerId = LegacyValue::id($old->layer_id);
                $amount = LegacyValue::cents($old->amount);
                if (! isset($layers[$layerId]) || $amount === null) {
                    continue;
                }
                $links[] = [
                    'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'invoice_id' => LegacyValue::id($old->invoice_id), 'layer_id' => $layerId,
                    'article_id' => $layers[$layerId], 'amount_cents' => $amount, 'created_at' => LegacyValue::moment($old->created_at) ?? now(),
                ];
            }
        }
        foreach (array_chunk($links, 500) as $chunk) {
            DB::table('freight_invoice_layers')->insert($chunk);
        }
        $counts['freight_invoice_layers'] = count($links);
    }
}
