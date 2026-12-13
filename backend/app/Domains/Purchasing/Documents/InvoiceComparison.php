<?php

namespace App\Domains\Purchasing\Documents;

use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderLine;
use App\Domains\Purchasing\Quantity;

/**
 * Compares an invoice (or other document) read later with what a receipt booked (Melding: TAK-0021): per order line
 * the difference in quantity and price, document lines with an article that is not on the order, lines without an
 * article and order lines the document does not have. Writes nothing. A document line counted in packs of a pack line
 * (Melding: TAK-0030) is converted to pieces first: quantity times the pieces per pack, price divided by them.
 */
final class InvoiceComparison
{
    /**
     * @param  array<int, PurchaseOrderLine>  $orderLines
     * @param  array{kind: string, document_number: string, document_date: string|null, freight_cents: int|null, lines: list<array{description: string, supplier_sku: string, ean: string, quantity: string|null, unit: string, unit_cost_cents: int|null, discount_pct: string|null, article_id: string|null, article_code: string|null, article_name: string|null, article_unit: string|null, match: string}>}  $proposal
     * @return array<string, mixed>
     */
    public static function compare(PurchaseOrder $order, array $orderLines, array $proposal, int $bookedFreightCents): array
    {
        $linesByArticle = [];
        foreach ($orderLines as $line) {
            $linesByArticle[$line->article_id][] = $line;
        }
        $rows = [];
        $extra = [];
        $unmatched = [];
        $seen = [];
        foreach ($proposal['lines'] as $read) {
            $articleId = $read['article_id'];
            if ($articleId === null) {
                $unmatched[] = ['description' => $read['description'], 'supplier_sku' => $read['supplier_sku'], 'ean' => $read['ean'], 'quantity' => $read['quantity'], 'unit_cost_cents' => $read['unit_cost_cents']];

                continue;
            }
            [$booked, $sure] = self::pick($linesByArticle[$articleId] ?? [], $seen, $read['supplier_sku'], $read['quantity']);
            if ($booked === null) {
                $extra[] = ['article_id' => $articleId, 'code' => $read['article_code'], 'name' => $read['article_name'], 'quantity' => $read['quantity'], 'unit_cost_cents' => $read['unit_cost_cents'], 'match' => $read['match']];

                continue;
            }
            $seen[$booked->id] = true;
            $bookedUnits = self::bookedUnits($booked);
            $documentPack = null;
            $packQty = self::packCounted($booked, $read['unit'], $read['quantity']);
            if ($packQty !== null) {
                $documentPack = ['name' => $booked->pack_name, 'qty' => $packQty, 'quantity' => $read['quantity'], 'unit_cost_cents' => $read['unit_cost_cents']];
                $read['quantity'] = $read['quantity'] === null ? null : Quantity::format(Quantity::toUnits($read['quantity']) * $packQty);
                $read['unit_cost_cents'] = $read['unit_cost_cents'] === null ? null : (int) round($read['unit_cost_cents'] / $packQty);
            }
            $rows[] = [
                'line_id' => $booked->id,
                'article_id' => $articleId,
                'code' => $booked->code,
                'name' => $booked->name,
                'unit' => $booked->unit,
                // More lines of the article (packs) without a clear choice: never preselected as a sure match.
                'match' => $sure ? $read['match'] : ($read['match'] === 'sure' ? 'suggestion' : $read['match']),
                'booked_quantity' => Quantity::format($bookedUnits),
                'document_quantity' => $read['quantity'],
                'quantity_diff' => $read['quantity'] === null ? null : Quantity::format(Quantity::toUnits($read['quantity']) - $bookedUnits),
                'booked_cost_cents' => $booked->unit_cost_cents,
                'document_cost_cents' => $read['unit_cost_cents'],
                'cost_diff_cents' => $booked->unit_cost_cents === null || $read['unit_cost_cents'] === null ? null : $read['unit_cost_cents'] - $booked->unit_cost_cents,
                // Set when the document counted in packs: what it said, before the conversion to pieces above.
                'document_pack' => $documentPack,
            ];
        }
        $missing = [];
        foreach ($orderLines as $line) {
            // A line that was not received yet (partly received order) is not expected on the invoice.
            if (! isset($seen[$line->id]) && $line->receivedUnits() > 0) {
                $missing[] = ['line_id' => $line->id, 'code' => $line->code, 'name' => $line->name];
            }
        }

        return [
            'order_id' => $order->id,
            'kind' => $proposal['kind'],
            'document_number' => $proposal['document_number'],
            'document_date' => $proposal['document_date'],
            'freight_cents' => $proposal['freight_cents'],
            'booked_freight_cents' => $bookedFreightCents,
            'rows' => $rows,
            'extra' => $extra,
            'unmatched' => $unmatched,
            'missing' => $missing,
        ];
    }

    /**
     * The order line a document line belongs to, with whether that choice is clear. One article can be on the order in
     * more packs: then the line with the same supplier number wins, else the one with the same quantity; otherwise the
     * first unused line, but not as a clear choice.
     *
     * @param  list<PurchaseOrderLine>  $candidates
     * @param  array<string, true>  $seen
     * @return array{0: PurchaseOrderLine|null, 1: bool}
     */
    private static function pick(array $candidates, array $seen, string $supplierSku, ?string $quantity): array
    {
        $free = array_values(array_filter($candidates, fn (PurchaseOrderLine $line): bool => ! isset($seen[$line->id])));
        if (count($candidates) <= 1) {
            return [$free[0] ?? null, true];
        }
        $sku = mb_strtolower(trim($supplierSku));
        if ($sku !== '') {
            $bySku = array_values(array_filter($free, fn (PurchaseOrderLine $line): bool => mb_strtolower(trim($line->supplier_sku)) === $sku));
            if (count($bySku) === 1) {
                return [$bySku[0], true];
            }
        }
        if ($quantity !== null) {
            $units = Quantity::toUnits($quantity);
            $byQuantity = array_values(array_filter($free, function (PurchaseOrderLine $line) use ($units): bool {
                $booked = self::bookedUnits($line);
                $packQty = self::packQty($line);

                return $booked === $units || ($packQty !== null && $units * $packQty === $booked);
            }));
            if (count($byQuantity) === 1) {
                return [$byQuantity[0], true];
            }
        }

        return [$free[0] ?? null, false];
    }

    /** The quantity of an order line the invoice is about: what was received, or the ordered quantity before a receipt. */
    private static function bookedUnits(PurchaseOrderLine $line): int
    {
        return $line->receivedUnits() > 0 ? $line->receivedUnits() : $line->quantityUnits();
    }

    /** The pieces per pack of a pack line, or null for a plain line. */
    private static function packQty(PurchaseOrderLine $line): ?int
    {
        return $line->pack_name !== '' && $line->pack_qty !== null && $line->pack_qty >= 2 ? $line->pack_qty : null;
    }

    /**
     * The pieces per pack when a document line counts in packs of this order line, else null. In packs when the unit on
     * the document is the pack name, or when its quantity times the pieces per pack is what was booked (and the plain
     * quantity is not). Otherwise the line is taken as pieces, as the order is.
     */
    private static function packCounted(PurchaseOrderLine $line, string $unit, ?string $quantity): ?int
    {
        $packQty = self::packQty($line);
        if ($packQty === null) {
            return null;
        }
        if (mb_strtolower(trim($unit)) === mb_strtolower(trim($line->pack_name))) {
            return $packQty;
        }
        if ($quantity === null) {
            return null;
        }
        $units = Quantity::toUnits($quantity);
        $booked = self::bookedUnits($line);

        return $units !== $booked && $units * $packQty === $booked ? $packQty : null;
    }
}
