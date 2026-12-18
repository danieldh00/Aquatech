<?php

namespace App\Domains\Stock;

use App\Domains\Stock\Freight\LegacyFreightImport;
use App\Support\Legacy\LegacyLinks;
use App\Support\Legacy\LegacySchema;
use App\Support\Legacy\LegacyValue;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Takes the stock of the old app over (ADR 0037): per article the quantity on hand, minimum, "order up to" and
 * location, the open FIFO layers with their purchase price, the movement log and the open reservations.
 *
 * Articles must have been imported first (same ids). A second run leaves what is here alone: an article that already
 * has a stock row keeps it (with its layers), so bookings made in the new app are never overwritten. The layers of an
 * article are checked against its quantity: a shortfall becomes one `beginstand` layer at the cost price of the article
 * (as the old app did), a surplus is only counted. Reservations of work orders and web orders are copied as they are;
 * their orders follow with their own imports. The cost entries are not copied. Freight (setting, rules, freight on the
 * layers and the freight invoices, ADR 0120) comes over through LegacyFreightImport after the layers and movements.
 */
final class LegacyStockImport
{
    public function __construct(private readonly Tenancy $tenancy, private readonly LegacyFreightImport $freight) {}

    /**
     * @return array<string, int> counts for the report
     */
    public function run(LegacySchema $legacy, string $legacyTenantId, bool $dryRun): array
    {
        $counts = [
            'levels' => 0, 'levels_existing' => 0, 'levels_without_article' => 0,
            'layers' => 0, 'layers_beginstand' => 0, 'layers_surplus' => 0,
            'movements' => 0, 'movements_without_article' => 0, 'reservations' => 0, 'reservations_skipped' => 0, 'reservations_waiting' => 0,
        ];
        if (! $legacy->has('stock_items')) {
            return $counts;
        }

        $tenantId = $this->tenancy->id();
        DB::beginTransaction();
        try {
            $articles = $this->articleCosts($tenantId);
            $created = $this->importLevels($legacy, $legacyTenantId, $tenantId, $articles, $counts);
            $this->importLayers($legacy, $legacyTenantId, $tenantId, $articles, $created, $counts);
            $this->importMovements($legacy, $legacyTenantId, $tenantId, $articles, $counts);
            $this->importReservations($legacy, $legacyTenantId, $tenantId, $articles, $counts);
            $this->freight->run($legacy, $legacyTenantId, $tenantId, $counts);
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        return $counts;
    }

    /**
     * Imports the reservations of the old app whose work order or web order was not here yet when the stock came over
     * (Melding: TAK-0199). The importers of work orders and web orders call this after their own rows are in, inside
     * their own transaction. Safe to run any number of times.
     *
     * @return int the number of reservations added
     */
    public function restoreReservations(LegacySchema $legacy, string $legacyTenantId): int
    {
        if (! $legacy->has('stock_reservations')) {
            return 0;
        }
        $counts = ['reservations' => 0, 'reservations_skipped' => 0, 'reservations_waiting' => 0];
        $tenantId = $this->tenancy->id();
        $this->importReservations($legacy, $legacyTenantId, $tenantId, $this->articleCosts($tenantId), $counts);

        return $counts['reservations'];
    }

    /**
     * @param  array<string, int|null>  $articles  article id => cost price in cents
     * @param  array<string, int>  $counts
     * @return array<string, string> article id => quantity on hand, of the levels created now
     */
    private function importLevels(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array $articles, array &$counts): array
    {
        $existing = DB::table('stock_levels')->where('tenant_id', $tenantId)->pluck('article_id')->mapWithKeys(static fn (mixed $id): array => [LegacyValue::id($id) => true])->all();
        $created = [];
        $rows = [];
        $query = $legacy->table('stock_items')->where('tenant_id', $legacyTenantId)->where('is_group', 0);
        foreach ($query->get(['id', 'on_hand', 'min_qty', 'reorder_qty', 'location', 'created_at', 'updated_at']) as $old) {
            $articleId = LegacyValue::id($old->id);
            $onHand = is_numeric($old->on_hand) ? (float) $old->on_hand : 0.0;
            $minimum = is_numeric($old->min_qty) ? max(0.0, (float) $old->min_qty) : 0.0;
            $reorder = is_numeric($old->reorder_qty) && (float) $old->reorder_qty >= 0 ? LegacyValue::quantity($old->reorder_qty) : null;
            $location = LegacyValue::text($old->location, 60);
            if ($onHand === 0.0 && $minimum === 0.0 && $reorder === null && $location === '') {
                continue;
            }
            if (! array_key_exists($articleId, $articles)) {
                $counts['levels_without_article']++;

                continue;
            }
            if (isset($existing[$articleId])) {
                $counts['levels_existing']++;

                continue;
            }
            $created[$articleId] = LegacyValue::quantity($onHand);
            $createdAt = LegacyValue::moment($old->created_at) ?? now();
            $rows[] = [
                'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'article_id' => $articleId, 'on_hand' => $created[$articleId],
                'min_qty' => LegacyValue::quantity($minimum), 'reorder_qty' => $reorder, 'location' => $location,
                'created_at' => $createdAt, 'updated_at' => LegacyValue::moment($old->updated_at) ?? $createdAt,
            ];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('stock_levels')->insert($chunk);
        }
        $counts['levels'] = count($rows);

        return $created;
    }

    /**
     * Open layers of the articles whose level was created now. Layers are only what is left (remaining above zero).
     *
     * @param  array<string, int|null>  $articles
     * @param  array<string, string>  $created
     * @param  array<string, int>  $counts
     */
    private function importLayers(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array $articles, array $created, array &$counts): void
    {
        $rows = [];
        $left = [];
        $query = $legacy->table('stock_layers')->where('tenant_id', $legacyTenantId)->where('remaining', '>', 0)->orderBy('received_at');
        foreach ($query->get(['id', 'item_id', 'received_at', 'qty', 'remaining', 'unit_cost', 'source', 'created_at']) as $old) {
            $articleId = LegacyValue::id($old->item_id);
            $quantity = is_numeric($old->qty) ? (float) $old->qty : 0.0;
            $remaining = is_numeric($old->remaining) ? (float) $old->remaining : 0.0;
            if (! isset($created[$articleId]) || $quantity <= 0 || $remaining <= 0) {
                continue;
            }
            $remaining = min($remaining, $quantity);
            $source = LegacyValue::text($old->source, 12);
            $left[$articleId] = ($left[$articleId] ?? 0.0) + $remaining;
            $receivedAt = LegacyValue::moment($old->received_at) ?? now();
            $rows[] = [
                'id' => LegacyValue::id($old->id), 'tenant_id' => $tenantId, 'article_id' => $articleId, 'movement_id' => null, 'received_at' => $receivedAt,
                'quantity' => LegacyValue::quantity($quantity), 'remaining' => LegacyValue::quantity($remaining), 'unit_cost_cents' => LegacyValue::cents($old->unit_cost),
                'source' => in_array($source, ['ontvangst', 'telling', 'retour', 'correctie', 'beginstand'], true) ? $source : 'ontvangst',
                'created_at' => LegacyValue::moment($old->created_at) ?? $receivedAt,
            ];
        }
        $existingLayers = DB::table('stock_layers')->where('tenant_id', $tenantId)->pluck('id')->mapWithKeys(static fn (mixed $id): array => [LegacyValue::id($id) => true])->all();
        $rows = array_values(array_filter($rows, static fn (array $row): bool => ! isset($existingLayers[$row['id']])));

        // What the layers do not cover of the quantity on hand becomes a start layer at the cost price of the article.
        foreach ($created as $articleId => $onHand) {
            $gap = (float) $onHand - ($left[$articleId] ?? 0.0);
            if ($gap > 0.00005) {
                $rows[] = [
                    'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'article_id' => $articleId, 'movement_id' => null, 'received_at' => now(),
                    'quantity' => LegacyValue::quantity($gap), 'remaining' => LegacyValue::quantity($gap), 'unit_cost_cents' => $articles[$articleId] ?? null,
                    'source' => 'beginstand', 'created_at' => now(),
                ];
                $counts['layers_beginstand']++;
            } elseif ($gap < -0.00005) {
                $counts['layers_surplus']++;
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('stock_layers')->insert($chunk);
        }
        $counts['layers'] = count($rows);
    }

    /**
     * The movement log, as it was: append-only history for the article screen. Layers do not point to it.
     *
     * @param  array<string, int|null>  $articles
     * @param  array<string, int>  $counts
     */
    private function importMovements(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array $articles, array &$counts): void
    {
        $existing = DB::table('stock_movements')->where('tenant_id', $tenantId)->pluck('id')->mapWithKeys(static fn (mixed $id): array => [LegacyValue::id($id) => true])->all();
        $users = DB::table('users')->where('tenant_id', $tenantId)->pluck('id')->mapWithKeys(static fn (mixed $id): array => [LegacyValue::id($id) => true])->all();
        // A work order that is not here yet gets its link when the work orders come over (LegacyLinks::restore).
        $workOrders = LegacyLinks::existing('work_orders', $tenantId);
        $kinds = ['ontvangst', 'afboeking', 'retour', 'correctie', 'telling'];
        $batch = [];
        $query = $legacy->table('stock_movements')->where('tenant_id', $legacyTenantId)->orderBy('created_at');
        foreach ($query->get(['id', 'item_id', 'kind', 'qty', 'balance', 'work_order_id', 'source', 'note', 'user_id', 'user_name', 'created_at'])->all() as $old) {
            $id = LegacyValue::id($old->id);
            $articleId = LegacyValue::id($old->item_id);
            if (isset($existing[$id]) || ! in_array($old->kind, $kinds, true)) {
                continue;
            }
            if (! array_key_exists($articleId, $articles)) {
                $counts['movements_without_article']++;

                continue;
            }
            $userId = LegacyValue::id($old->user_id);
            $batch[] = [
                'id' => $id, 'tenant_id' => $tenantId, 'article_id' => $articleId, 'kind' => $old->kind, 'quantity' => LegacyValue::quantity($old->qty),
                'balance' => LegacyValue::quantity($old->balance), 'source' => LegacyValue::text($old->source, 80) ?: 'handmatig', 'note' => LegacyValue::text($old->note, 300),
                'work_order_id' => LegacyLinks::keep(LegacyValue::id($old->work_order_id), $workOrders), 'user_id' => isset($users[$userId]) ? $userId : null,
                'user_name' => LegacyValue::text($old->user_name, 120), 'created_at' => LegacyValue::moment($old->created_at) ?? now(),
            ];
            $counts['movements']++;
            if (count($batch) >= 500) {
                DB::table('stock_movements')->insert($batch);
                $batch = [];
            }
        }
        if ($batch !== []) {
            DB::table('stock_movements')->insert($batch);
        }
    }

    /**
     * Open reservations of work orders and web orders. Quantities above zero only; one row per owner and article. A
     * reservation whose order is not here yet waits: the order's importer adds it (restoreReservations).
     *
     * @param  array<string, int|null>  $articles
     * @param  array<string, int>  $counts
     */
    private function importReservations(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array $articles, array &$counts): void
    {
        $hasWebOrders = $legacy->hasColumn('stock_reservations', 'web_order_id');
        $existing = [];
        foreach (DB::table('stock_reservations')->where('tenant_id', $tenantId)->get(['article_id', 'work_order_id', 'web_order_id']) as $row) {
            $existing[LegacyValue::id($row->article_id).'|'.LegacyValue::id($row->work_order_id ?? $row->web_order_id)] = true;
        }
        $workOrders = LegacyLinks::existing('work_orders', $tenantId);
        $webOrders = LegacyLinks::existing('web_orders', $tenantId);
        $columns = ['item_id', 'work_order_id', 'qty', 'updated_at'];
        if ($hasWebOrders) {
            $columns[] = 'web_order_id';
        }
        $rows = [];
        foreach ($legacy->table('stock_reservations')->where('tenant_id', $legacyTenantId)->get($columns) as $old) {
            $articleId = LegacyValue::id($old->item_id);
            $workOrderId = LegacyValue::id($old->work_order_id);
            $webOrderId = $hasWebOrders ? LegacyValue::id($old->web_order_id ?? null) : '';
            $owner = $workOrderId !== '' ? $workOrderId : $webOrderId;
            $quantity = is_numeric($old->qty) ? (float) $old->qty : 0.0;
            if (! array_key_exists($articleId, $articles) || $owner === '' || ($workOrderId !== '' && $webOrderId !== '') || $quantity <= 0 || isset($existing[$articleId.'|'.$owner])) {
                $counts['reservations_skipped']++;

                continue;
            }
            if (! isset(($workOrderId !== '' ? $workOrders : $webOrders)[$owner])) {
                $counts['reservations_waiting']++;

                continue;
            }
            $existing[$articleId.'|'.$owner] = true;
            $at = LegacyValue::moment($old->updated_at) ?? now();
            $rows[] = [
                'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'article_id' => $articleId, 'work_order_id' => $workOrderId === '' ? null : $workOrderId,
                'web_order_id' => $workOrderId === '' ? $webOrderId : null, 'quantity' => LegacyValue::quantity($quantity), 'created_at' => $at, 'updated_at' => $at,
            ];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('stock_reservations')->insert($chunk);
        }
        $counts['reservations'] = count($rows);
    }

    /**
     * The articles of this organisation with their cost price in cents.
     *
     * @return array<string, int|null>
     */
    private function articleCosts(string $tenantId): array
    {
        $costs = [];
        foreach (DB::table('articles')->where('tenant_id', $tenantId)->get(['id', 'cost_price_cents']) as $row) {
            $costs[LegacyValue::id($row->id)] = is_numeric($row->cost_price_cents) ? (int) $row->cost_price_cents : null;
        }

        return $costs;
    }
}
