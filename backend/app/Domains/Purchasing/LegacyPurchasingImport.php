<?php

namespace App\Domains\Purchasing;

use App\Support\Legacy\LegacyLinks;
use App\Support\Legacy\LegacySchema;
use App\Support\Legacy\LegacyValue;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Takes the purchasing data of the old app over (ADR 0036): purchase orders with their lines, the articles taken out
 * of the proposals, the history of applied price lists and the last list price per article and supplier.
 *
 * Ids stay the same, so a second run finds what is already here and leaves it alone (work done in the new app is
 * never overwritten). Articles and suppliers must have been imported first; a row that points to one that is not here
 * is left out and counted. Automatic proposals (concepts with origin `voorstel`) are not copied: they are built again
 * from the stock. Amounts become whole cents. The freight amount on the slip of an order comes along (ADR 0120); its
 * spread over the layers and the freight invoices come with voorraad:import-oud. Future price changes have no place
 * here yet and are only counted.
 */
final class LegacyPurchasingImport
{
    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * @return array<string, int> counts for the report
     */
    public function run(LegacySchema $legacy, string $legacyTenantId, bool $dryRun): array
    {
        $counts = [
            'orders' => 0, 'orders_existing' => 0, 'orders_proposals_skipped' => 0, 'orders_without_supplier' => 0,
            'orders_number_taken' => 0, 'orders_without_lines' => 0, 'orders_other_origin' => 0,
            'lines' => 0, 'lines_without_article' => 0, 'lines_invalid' => 0,
            'dismissals' => 0, 'price_lists' => 0, 'supplier_prices' => 0, 'discount_rules' => 0, 'discount_rules_skipped' => 0, 'price_changes' => 0, 'price_changes_skipped' => 0,
        ];
        if (! $legacy->has('purchase_orders') || ! $legacy->has('purchase_order_lines')) {
            return $counts;
        }

        $tenantId = $this->tenancy->id();
        DB::beginTransaction();
        try {
            $articles = $this->idSet('articles', $tenantId);
            $suppliers = $this->idSet('suppliers', $tenantId);
            $this->importOrders($legacy, $legacyTenantId, $tenantId, $articles, $suppliers, $counts);
            $this->importDismissals($legacy, $legacyTenantId, $tenantId, $articles, $counts);
            $this->importPriceLists($legacy, $legacyTenantId, $tenantId, $suppliers, $counts);
            $this->importSupplierPrices($legacy, $legacyTenantId, $tenantId, $articles, $suppliers, $counts);
            $this->importDiscountRules($legacy, $legacyTenantId, $tenantId, $articles, $suppliers, $counts);
            $this->importPriceChanges($legacy, $legacyTenantId, $tenantId, $articles, $suppliers, $counts);
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        return $counts;
    }

    /**
     * @param  array<string, bool>  $articles
     * @param  array<string, bool>  $suppliers
     * @param  array<string, int>  $counts
     */
    private function importOrders(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array $articles, array $suppliers, array &$counts): void
    {
        $existing = $this->idSet('purchase_orders', $tenantId);
        // The webshop orders come later; their importer fills the link then (LegacyLinks::restore, Melding: TAK-0199).
        $webOrders = LegacyLinks::existing('web_orders', $tenantId);
        $numbers = DB::table('purchase_orders')->where('tenant_id', $tenantId)->pluck('number')->map(static fn (mixed $number): string => LegacyValue::text($number, 20))->flip()->all();
        $users = $this->idSet('users', $tenantId);

        $lines = [];
        // Purchase packs on lines (Melding: TAK-0030) exist only after the old migration that added them.
        $lineColumns = ['id', 'order_id', 'item_id', 'position', 'code', 'name', 'unit', 'supplier_sku', 'qty', 'unit_cost', 'received_qty'];
        if ($legacy->hasColumn('purchase_order_lines', 'pack_name') && $legacy->hasColumn('purchase_order_lines', 'pack_qty')) {
            $lineColumns = [...$lineColumns, 'pack_name', 'pack_qty'];
        }
        // The manufacturer name and the note of a line (Melding: TAK-0086) exist only after the old migration that added them.
        if ($legacy->hasColumn('purchase_order_lines', 'supplier_product_name') && $legacy->hasColumn('purchase_order_lines', 'supplier_note')) {
            $lineColumns = [...$lineColumns, 'supplier_product_name', 'supplier_note'];
        }
        foreach ($legacy->table('purchase_order_lines')->where('tenant_id', $legacyTenantId)->orderBy('position')->get($lineColumns) as $line) {
            $lines[LegacyValue::id($line->order_id)][] = $line;
        }

        $orderRows = [];
        $lineRows = [];
        $query = $legacy->table('purchase_orders')->where('tenant_id', $legacyTenantId)->orderBy('created_at');
        foreach ($query->get() as $old) {
            $id = LegacyValue::id($old->id);
            if (isset($existing[$id])) {
                $counts['orders_existing']++;

                continue;
            }
            $status = LegacyValue::text($old->status, 20);
            $origin = LegacyValue::text($old->origin ?? '', 20);
            if ($origin === PurchaseOrder::PROPOSAL && $status === PurchaseOrder::CONCEPT) {
                $counts['orders_proposals_skipped']++;

                continue;
            }
            $supplierId = LegacyValue::id($old->supplier_id);
            if (! isset($suppliers[$supplierId])) {
                $counts['orders_without_supplier']++;

                continue;
            }
            $number = LegacyValue::text($old->number, 20);
            if ($number === '' || isset($numbers[$number]) || ! in_array($status, PurchaseOrder::STATUSES, true)) {
                $counts['orders_number_taken']++;

                continue;
            }
            $kept = $this->orderLines($lines[$id] ?? [], $articles, $counts);
            if ($kept === []) {
                $counts['orders_without_lines']++;

                continue;
            }
            // An order for a customer order (Melding: TAK-0022) keeps its customer order, delivery, tracking code and mail.
            $customerOrder = $this->customerOrderFields($old);
            if ($origin === PurchaseOrder::CUSTOMER_ORDER && $customerOrder['web_order_id'] === null) {
                $origin = PurchaseOrder::MANUAL;
            }
            $customerOrder['web_order_id'] = LegacyLinks::keep($customerOrder['web_order_id'] ?? '', $webOrders);
            if (! in_array($origin, [PurchaseOrder::MANUAL, PurchaseOrder::PROPOSAL, PurchaseOrder::RECEIPT, PurchaseOrder::CUSTOMER_ORDER], true)) {
                $counts['orders_other_origin']++;
                $origin = PurchaseOrder::MANUAL;
            }
            $createdBy = LegacyValue::id($old->created_by);
            $createdAt = LegacyValue::moment($old->created_at) ?? now();
            $numbers[$number] = true;
            $orderRows[] = [
                'id' => $id, 'tenant_id' => $tenantId, 'number' => $number, 'supplier_id' => $supplierId, 'status' => $status, 'origin' => $origin,
                'expected_on' => LegacyValue::day($old->expected_date), 'supplier_reference' => LegacyValue::text($old->supplier_reference ?? '', 60),
                'notes' => LegacyValue::text($old->notes, 5000), 'created_by' => isset($users[$createdBy]) ? $createdBy : null,
                'ordered_at' => LegacyValue::moment($old->ordered_at), 'closed_at' => LegacyValue::moment($old->closed_at),
                'created_at' => $createdAt, 'updated_at' => LegacyValue::moment($old->updated_at) ?? $createdAt,
                // Freight on the slip of a receipt (ADR 0120); its spread is on the stock layers (voorraad:import-oud).
                'freight_cents' => LegacyValue::cents($old->freight_amount ?? null), 'freight_note' => LegacyValue::text($old->freight_note ?? '', 200),
                ...$customerOrder,
            ];
            foreach ($kept as $line) {
                $lineRows[] = [...$line, 'order_id' => $id, 'tenant_id' => $tenantId, 'created_at' => $createdAt, 'updated_at' => $createdAt];
            }
            $counts['orders']++;
            $counts['lines'] += count($kept);
        }

        foreach (array_chunk($orderRows, 500) as $chunk) {
            DB::table('purchase_orders')->insert($chunk);
        }
        foreach (array_chunk($lineRows, 500) as $chunk) {
            DB::table('purchase_order_lines')->insert($chunk);
        }
    }

    /**
     * The lines of one order that can be kept: a known article, a positive quantity, one line per article.
     *
     * @param  list<\stdClass>  $lines
     * @param  array<string, bool>  $articles
     * @param  array<string, int>  $counts
     * @return list<array<string, mixed>>
     */
    private function orderLines(array $lines, array $articles, array &$counts): array
    {
        $kept = [];
        $seen = [];
        foreach ($lines as $line) {
            $articleId = LegacyValue::id($line->item_id);
            if (! isset($articles[$articleId])) {
                $counts['lines_without_article']++;

                continue;
            }
            $quantity = is_numeric($line->qty) ? (float) $line->qty : 0.0;
            $packName = LegacyValue::text($line->pack_name ?? '', 40);
            $packQty = is_numeric($line->pack_qty ?? null) && (int) $line->pack_qty >= 2 ? (int) $line->pack_qty : null;
            $packName = $packQty === null ? '' : $packName;
            $key = $articleId.'|'.mb_strtolower($packName).'|'.($packQty ?? '');
            if ($quantity <= 0 || isset($seen[$key])) {
                $counts['lines_invalid']++;

                continue;
            }
            $seen[$key] = true;
            $kept[] = [
                'id' => LegacyValue::id($line->id), 'article_id' => $articleId, 'position' => count($kept),
                'code' => LegacyValue::text($line->code, 40), 'name' => LegacyValue::text($line->name, 200) ?: LegacyValue::text($line->code, 200),
                'unit' => LegacyValue::text($line->unit, 20) ?: 'st', 'supplier_sku' => LegacyValue::text($line->supplier_sku, 60),
                'quantity' => LegacyValue::quantity($quantity), 'unit_cost_cents' => LegacyValue::cents($line->unit_cost),
                'received_quantity' => LegacyValue::quantity(is_numeric($line->received_qty) ? max(0.0, (float) $line->received_qty) : 0.0),
                'pack_name' => $packName, 'pack_qty' => $packQty,
                'supplier_product_name' => LegacyValue::text($line->supplier_product_name ?? '', 200), 'supplier_note' => LegacyValue::text($line->supplier_note ?? '', 1000),
            ];
        }

        return $kept;
    }

    /**
     * The customer order fields of an old order (Melding: TAK-0022): the old columns exist only after its migration 121,
     * the mail columns after migration 77. The delivery address is JSON text there, jsonb here (without the kind).
     *
     * @return array{web_order_id: string|null, delivery_kind: string, delivery_to: string|null, tracking_code: string, tracking_at: CarbonImmutable|null, tracking_mailed_at: CarbonImmutable|null, tracking_mailed_code: string, mail_sent_at: CarbonImmutable|null, mail_sent_to: string}
     */
    private function customerOrderFields(object $old): array
    {
        $webOrderId = LegacyValue::id($old->web_order_id ?? null);
        $kind = LegacyValue::text($old->delivery_kind ?? '', 10);
        $raw = json_decode(LegacyValue::text($old->delivery_to ?? '', 2000), true);
        $address = null;
        if ($webOrderId !== '' && is_array($raw)) {
            $field = static fn (string $key, int $length): string => LegacyValue::text($raw[$key] ?? '', $length);
            $address = ['name' => $field('name', 120), 'street' => $field('street', 120), 'postcode' => $field('postcode', 12), 'city' => $field('city', 80), 'country' => $field('country', 2) !== '' ? $field('country', 2) : 'NL'];
        }

        return [
            'web_order_id' => $webOrderId !== '' ? $webOrderId : null,
            'delivery_kind' => $webOrderId !== '' && in_array($kind, PurchaseOrder::DELIVERY_KINDS, true) ? $kind : '',
            'delivery_to' => $address === null ? null : (string) json_encode($address),
            'tracking_code' => LegacyValue::text($old->tracking_code ?? '', 60),
            'tracking_at' => LegacyValue::moment($old->tracking_at ?? null),
            'tracking_mailed_at' => $mailedAt = LegacyValue::moment($old->tracking_mailed_at ?? null),
            'tracking_mailed_code' => $mailedAt !== null ? LegacyValue::text($old->tracking_code ?? '', 60) : '',
            'mail_sent_at' => LegacyValue::moment($old->mail_sent_at ?? null),
            'mail_sent_to' => LegacyValue::text($old->mail_sent_to ?? '', 400),
        ];
    }

    /**
     * @param  array<string, bool>  $articles
     * @param  array<string, int>  $counts
     */
    private function importDismissals(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array $articles, array &$counts): void
    {
        if (! $legacy->has('purchase_proposal_dismissals')) {
            return;
        }
        $existing = DB::table('purchase_proposal_dismissals')->where('tenant_id', $tenantId)->pluck('article_id')->map(static fn (mixed $id): string => LegacyValue::id($id))->flip()->all();
        $rows = [];
        foreach ($legacy->table('purchase_proposal_dismissals')->where('tenant_id', $legacyTenantId)->get(['item_id', 'dismissed_at']) as $old) {
            $articleId = LegacyValue::id($old->item_id);
            if (! isset($articles[$articleId]) || isset($existing[$articleId])) {
                continue;
            }
            $existing[$articleId] = true;
            $at = LegacyValue::moment($old->dismissed_at) ?? now();
            $rows[] = ['id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'article_id' => $articleId, 'dismissed_at' => $at, 'created_at' => $at, 'updated_at' => $at];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('purchase_proposal_dismissals')->insert($chunk);
        }
        $counts['dismissals'] = count($rows);
    }

    /**
     * The history of applied price lists; the column choice of the old app is not known, so it starts empty.
     *
     * @param  array<string, bool>  $suppliers
     * @param  array<string, int>  $counts
     */
    private function importPriceLists(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array $suppliers, array &$counts): void
    {
        if (! $legacy->has('supplier_price_lists')) {
            return;
        }
        $existing = $this->idSet('supplier_price_lists', $tenantId);
        $rows = [];
        foreach ($legacy->table('supplier_price_lists')->where('tenant_id', $legacyTenantId)->orderBy('created_at')->get(['id', 'supplier_id', 'file_name', 'changed', 'added', 'skipped', 'created_at']) as $old) {
            $id = LegacyValue::id($old->id);
            $supplierId = LegacyValue::id($old->supplier_id);
            if (isset($existing[$id]) || ! isset($suppliers[$supplierId])) {
                continue;
            }
            $at = LegacyValue::moment($old->created_at) ?? now();
            $rows[] = [
                'id' => $id, 'tenant_id' => $tenantId, 'supplier_id' => $supplierId, 'file_name' => LegacyValue::text($old->file_name, 200), 'mapping' => '{}',
                'changed' => is_numeric($old->changed) ? (int) $old->changed : 0, 'added' => is_numeric($old->added) ? (int) $old->added : 0,
                'skipped' => is_numeric($old->skipped) ? (int) $old->skipped : 0, 'created_at' => $at, 'updated_at' => $at,
            ];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('supplier_price_lists')->insert($chunk);
        }
        $counts['price_lists'] = count($rows);
    }

    /**
     * The last list price per article and supplier (gross, discount, net), so the next list can see an article price
     * that was changed by hand since. Only links that came from a price list.
     *
     * @param  array<string, bool>  $articles
     * @param  array<string, bool>  $suppliers
     * @param  array<string, int>  $counts
     */
    private function importSupplierPrices(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array $articles, array $suppliers, array &$counts): void
    {
        if (! $legacy->has('item_suppliers') || ! $legacy->hasColumn('item_suppliers', 'price_list_at')) {
            return;
        }
        $existing = [];
        foreach (DB::table('supplier_prices')->where('tenant_id', $tenantId)->get(['article_id', 'supplier_id']) as $row) {
            $existing[LegacyValue::id($row->article_id).'|'.LegacyValue::id($row->supplier_id)] = true;
        }
        $rows = [];
        $links = $legacy->table('item_suppliers')->where('tenant_id', $legacyTenantId)->whereNotNull('price_list_at')->whereNotNull('cost_price')
            ->get(['item_id', 'supplier_id', 'gross_price', 'discount_pct', 'cost_price', 'price_list_at']);
        foreach ($links as $old) {
            $articleId = LegacyValue::id($old->item_id);
            $supplierId = LegacyValue::id($old->supplier_id);
            $cost = LegacyValue::cents($old->cost_price);
            $key = $articleId.'|'.$supplierId;
            if ($cost === null || ! isset($articles[$articleId]) || ! isset($suppliers[$supplierId]) || isset($existing[$key])) {
                continue;
            }
            $existing[$key] = true;
            $at = LegacyValue::moment($old->price_list_at) ?? now();
            $rows[] = [
                'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'article_id' => $articleId, 'supplier_id' => $supplierId, 'price_list_id' => null,
                'gross_price_cents' => LegacyValue::cents($old->gross_price), 'discount_pct' => LegacyValue::percentage($old->discount_pct),
                'cost_price_cents' => $cost, 'applied_at' => $at, 'created_at' => $at, 'updated_at' => $at,
            ];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('supplier_prices')->insert($chunk);
        }
        $counts['supplier_prices'] = count($rows);
    }

    /**
     * Discount rules per article or category (ADR 0127). A rule for an article or category that did not come along is
     * counted and left out; an existing rule for the same target stays.
     *
     * @param  array<string, bool>  $articles
     * @param  array<string, bool>  $suppliers
     * @param  array<string, int>  $counts
     */
    private function importDiscountRules(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array $articles, array $suppliers, array &$counts): void
    {
        if (! $legacy->has('supplier_discount_rules')) {
            return;
        }
        $categories = $this->idSet('item_categories', $tenantId);
        $existing = [];
        foreach (DB::table('supplier_discount_rules')->where('tenant_id', $tenantId)->get(['supplier_id', 'article_id', 'category_id']) as $row) {
            $existing[LegacyValue::id($row->supplier_id).'|'.LegacyValue::id($row->article_id ?? $row->category_id)] = true;
        }
        $rows = [];
        foreach ($legacy->table('supplier_discount_rules')->where('tenant_id', $legacyTenantId)->get(['supplier_id', 'item_id', 'category_id', 'discount_pct', 'created_at']) as $old) {
            $supplierId = LegacyValue::id($old->supplier_id);
            $articleId = $old->item_id === null ? null : LegacyValue::id($old->item_id);
            $categoryId = $old->category_id === null ? null : LegacyValue::id($old->category_id);
            $pct = LegacyValue::percentage($old->discount_pct);
            $target = $articleId ?? $categoryId;
            $known = $articleId !== null ? isset($articles[$articleId]) : ($categoryId !== null && isset($categories[$categoryId]));
            if ($pct === null || (float) $pct >= 100 || $target === null || ! $known || ! isset($suppliers[$supplierId]) || isset($existing[$supplierId.'|'.$target])) {
                $counts['discount_rules_skipped']++;

                continue;
            }
            $existing[$supplierId.'|'.$target] = true;
            $at = LegacyValue::moment($old->created_at) ?? now();
            $rows[] = [
                'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'supplier_id' => $supplierId, 'article_id' => $articleId,
                'category_id' => $articleId === null ? $categoryId : null, 'discount_pct' => $pct, 'created_at' => $at, 'updated_at' => $at,
            ];
        }
        DB::table('supplier_discount_rules')->insert($rows);
        $counts['discount_rules'] = count($rows);
    }

    /**
     * Prices from price lists that still wait for their effective date (ADR 0127). A change that is already due is taken
     * along as well: the hourly round applies it.
     *
     * @param  array<string, bool>  $articles
     * @param  array<string, bool>  $suppliers
     * @param  array<string, int>  $counts
     */
    private function importPriceChanges(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array $articles, array $suppliers, array &$counts): void
    {
        if (! $legacy->has('supplier_price_changes')) {
            return;
        }
        $existing = [];
        foreach (DB::table('supplier_price_changes')->where('tenant_id', $tenantId)->get(['article_id', 'supplier_id']) as $row) {
            $existing[LegacyValue::id($row->article_id).'|'.LegacyValue::id($row->supplier_id)] = true;
        }
        $rows = [];
        $changes = $legacy->table('supplier_price_changes')->where('tenant_id', $legacyTenantId)
            ->get(['item_id', 'supplier_id', 'effective_on', 'supplier_sku', 'gross_price', 'discount_pct', 'cost_price', 'created_at']);
        foreach ($changes as $old) {
            $articleId = LegacyValue::id($old->item_id);
            $supplierId = LegacyValue::id($old->supplier_id);
            $cost = LegacyValue::cents($old->cost_price);
            $gross = LegacyValue::cents($old->gross_price);
            $day = LegacyValue::day($old->effective_on);
            $key = $articleId.'|'.$supplierId;
            if ($cost === null || $cost <= 0 || ($gross !== null && $gross <= 0) || $day === null || ! isset($articles[$articleId]) || ! isset($suppliers[$supplierId]) || isset($existing[$key])) {
                $counts['price_changes_skipped']++;

                continue;
            }
            $existing[$key] = true;
            $at = LegacyValue::moment($old->created_at) ?? now();
            $rows[] = [
                'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'supplier_id' => $supplierId, 'article_id' => $articleId, 'price_list_id' => null,
                'effective_on' => $day, 'supplier_sku' => LegacyValue::text($old->supplier_sku, 60), 'gross_price_cents' => $gross,
                'discount_pct' => LegacyValue::percentage($old->discount_pct), 'cost_price_cents' => $cost, 'created_by' => null, 'created_at' => $at, 'updated_at' => $at,
            ];
        }
        DB::table('supplier_price_changes')->insert($rows);
        $counts['price_changes'] = count($rows);
    }

    /**
     * The ids present in a table of this database for this organisation.
     *
     * @return array<string, bool>
     */
    private function idSet(string $table, string $tenantId): array
    {
        return DB::table($table)->where('tenant_id', $tenantId)->pluck('id')->mapWithKeys(static fn (mixed $id): array => [LegacyValue::id($id) => true])->all();
    }
}
