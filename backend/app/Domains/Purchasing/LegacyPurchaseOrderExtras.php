<?php

namespace App\Domains\Purchasing;

use App\Domains\Articles\Media\PdfCheck;
use App\Domains\WorkOrders\LegacyWorkOrderImport;
use App\Support\Legacy\LegacySchema;
use App\Support\Legacy\LegacyValue;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * What the first purchasing takeover left behind (TAK-0098): the stored supplier PDF of a purchase order (old
 * `purchase_order_documents`, sealed with the master key of the old app, context `<tenant>:order-pdf:<id>`) and the
 * manufacturer name and note of a purchase order line (TAK-0086 fields, not read by the first import on live).
 *
 * Safe to run again: a document comes only to an order that has none here (one per order here; a second old document
 * of the same order is counted as `documents_extra`), and a line field is only filled while it is empty here.
 * Without the master key the documents wait (`documents_waiting`), so the caller runs again.
 */
final class LegacyPurchaseOrderExtras
{
    /**
     * @return array<string, int>
     */
    public function run(LegacySchema $legacy, string $legacyTenantId, bool $dryRun = false, ?string $masterKey = null): array
    {
        $counts = [
            'lines_filled' => 0,
            'documents' => 0, 'documents_existing' => 0, 'documents_extra' => 0, 'documents_without_order' => 0,
            'documents_unreadable' => 0, 'documents_refused' => 0, 'documents_waiting' => 0,
        ];
        DB::beginTransaction();
        try {
            if ($legacy->has('purchase_order_lines') && $legacy->hasColumn('purchase_order_lines', 'supplier_product_name') && $legacy->hasColumn('purchase_order_lines', 'supplier_note')) {
                $this->fillLines($legacy, $legacyTenantId, $counts);
            }
            if ($legacy->has('purchase_order_documents')) {
                $this->importDocuments($legacy, $legacyTenantId, $masterKey, $counts);
            }
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        return $counts;
    }

    /**
     * Manufacturer name and note of the lines that came over before these fields were read; never overwrites.
     *
     * @param  array<string, int>  $counts
     */
    private function fillLines(LegacySchema $legacy, string $legacyTenantId, array &$counts): void
    {
        $legacy->table('purchase_order_lines')->where('tenant_id', $legacyTenantId)
            ->where(fn (Builder $match) => $match->where('supplier_product_name', '<>', '')->orWhere('supplier_note', '<>', ''))
            ->select(['id', 'supplier_product_name', 'supplier_note'])->orderBy('id')
            ->chunk(500, function ($rows) use (&$counts): void {
                $old = [];
                foreach ($rows as $row) {
                    $old[LegacyValue::id($row->id)] = $row;
                }
                $here = PurchaseOrderLine::query()->whereIn('id', array_keys($old))->get(['id', 'supplier_product_name', 'supplier_note']);
                foreach ($here as $line) {
                    $row = $old[$line->id];
                    $update = [];
                    if ($line->supplier_product_name === '' && LegacyValue::text($row->supplier_product_name, 200) !== '') {
                        $update['supplier_product_name'] = LegacyValue::text($row->supplier_product_name, 200);
                    }
                    if ($line->supplier_note === '' && LegacyValue::text($row->supplier_note, 1000) !== '') {
                        $update['supplier_note'] = LegacyValue::text($row->supplier_note, 1000);
                    }
                    if ($update !== []) {
                        PurchaseOrderLine::query()->whereKey($line->id)->update($update);
                        $counts['lines_filled']++;
                    }
                }
            });
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function importDocuments(LegacySchema $legacy, string $legacyTenantId, ?string $masterKey, array &$counts): void
    {
        $withDocument = PurchaseOrderDocument::query()->pluck('order_id')->flip()->all();
        $added = [];
        $orders = [];
        foreach (PurchaseOrder::query()->get(['id', 'number']) as $order) {
            $orders[$order->id] = $order->number;
        }
        $ids = $legacy->table('purchase_order_documents')->where('tenant_id', $legacyTenantId)->orderBy('created_at')->orderBy('id')->pluck('id')->all();
        foreach (array_chunk($ids, 10) as $chunk) {
            $rows = $legacy->table('purchase_order_documents')->where('tenant_id', $legacyTenantId)->whereIn('id', $chunk)
                ->orderBy('created_at')->orderBy('id')->get(['id', 'order_id', 'data', 'created_at']);
            foreach ($rows as $old) {
                $orderId = LegacyValue::id($old->order_id);
                if (! isset($orders[$orderId])) {
                    $counts['documents_without_order']++;

                    continue;
                }
                if (isset($added[$orderId])) {
                    $counts['documents_extra']++;

                    continue;
                }
                if (isset($withDocument[$orderId])) {
                    $counts['documents_existing']++;

                    continue;
                }
                if ($masterKey === null) {
                    $counts['documents_waiting']++;

                    continue;
                }
                $id = LegacyValue::id($old->id);
                $bytes = is_string($old->data) ? LegacyWorkOrderImport::openFile($old->data, $masterKey, $legacyTenantId.':order-pdf:'.$id) : null;
                if ($bytes === null) {
                    $counts['documents_unreadable']++;

                    continue;
                }
                if (PdfCheck::problem($bytes) !== null) {
                    $counts['documents_refused']++;

                    continue;
                }
                $document = new PurchaseOrderDocument;
                $moment = LegacyValue::moment($old->created_at) ?? now();
                $document->forceFill([
                    'id' => $id,
                    'order_id' => $orderId,
                    'name' => 'Document '.$orders[$orderId].'.pdf',
                    'size' => strlen($bytes),
                    'content_hash' => hash('sha256', $bytes),
                    'data' => Crypt::encryptString($bytes),
                    'created_by' => null,
                    'created_at' => $moment,
                    'updated_at' => $moment,
                ])->save();
                $added[$orderId] = true;
                $counts['documents']++;
            }
        }
    }
}
