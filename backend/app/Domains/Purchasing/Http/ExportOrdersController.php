<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\Ids;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderLine;
use App\Domains\Suppliers\SupplierDirectory;
use App\Support\LocalDay;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

/**
 * The purchase orders of the current filter as one Excel sheet (the old "Excel" button). More than 5000 orders is
 * refused with a message instead of silently cutting the file.
 */
final class ExportOrdersController
{
    private const int MAX_ROWS = 5000;

    /** @var list<string> */
    public const array HEADER = ['Nummer', 'Leverancier', 'Status', 'Herkomst', 'Aangemaakt', 'Besteld op', 'Verwacht', 'Referentie leverancier', 'Regels', 'Totaal (EUR)', 'Nog open'];

    /** @var list<string> */
    public const array SUPPLIER_HEADER = ['Leverancier', 'Orders', 'Totaal (EUR)'];

    public function __invoke(ListOrdersRequest $request, OrderData $data, SupplierDirectory $suppliers, XlsxWriter $writer): Response|JsonResponse
    {
        $query = ListOrdersController::filtered($request);
        if ($query->count() > self::MAX_ROWS) {
            return new JsonResponse(['message' => 'Meer dan '.self::MAX_ROWS.' inkooporders: beperk het filter en probeer opnieuw.'], 422);
        }
        /** @var list<PurchaseOrder> $orders */
        $orders = array_values($query->with('parcels')->select(['id', 'number', 'supplier_id', 'status', 'origin', 'expected_on', 'supplier_reference', 'created_at', 'ordered_at', 'closed_at'])->get()->all());
        $linesByOrder = [];
        foreach (array_chunk(array_map(fn (PurchaseOrder $order): string => $order->id, $orders), 500) as $ids) {
            foreach (PurchaseOrderLine::query()->select(['order_id', 'quantity', 'received_quantity', 'unit_cost_cents'])->whereIn('order_id', $ids)->get() as $line) {
                $linesByOrder[$line->order_id][] = $line;
            }
        }
        $names = $suppliers->names(Ids::list(array_map(fn (PurchaseOrder $order): string => $order->supplier_id, $orders)));

        $rows = [];
        /** @var array<string, array{orders: int, cents: int}> $perSupplier */
        $perSupplier = [];
        foreach ($orders as $order) {
            $summary = $data->summary($order, new Collection($linesByOrder[$order->id] ?? []), $names);
            $total = is_numeric($summary['total_cents'] ?? null) ? (int) $summary['total_cents'] : null;
            $supplierName = self::supplierName($summary);
            $group = $perSupplier[$supplierName] ?? ['orders' => 0, 'cents' => 0];
            $perSupplier[$supplierName] = ['orders' => $group['orders'] + 1, 'cents' => $group['cents'] + ($total ?? 0)];
            $rows[] = [
                self::text($summary['number']), self::text($supplierName), self::text($summary['status']), self::text($summary['origin']),
                LocalDay::of(self::text($summary['created_at'])), LocalDay::of(self::text($summary['ordered_at'])), self::text($summary['expected_on']), self::text($summary['supplier_reference']),
                self::number($summary['line_count']), $total === null ? '' : number_format($total / 100, 2, ',', ''), self::text($summary['open_quantity']),
            ];
        }
        ksort($perSupplier);
        $supplierRows = [];
        foreach ($perSupplier as $name => $group) {
            $supplierRows[] = [$name, $group['orders'], number_format($group['cents'] / 100, 2, ',', '')];
        }
        $bytes = $writer->build([[
            'name' => 'Inkooporders',
            'header' => self::HEADER,
            'rows' => $rows,
        ], [
            'name' => 'Per leverancier',
            'header' => self::SUPPLIER_HEADER,
            'rows' => $supplierRows,
        ]]);

        return new Response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="inkooporders.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private static function supplierName(array $summary): string
    {
        $supplier = $summary['supplier'] ?? null;

        return is_array($supplier) ? self::text($supplier['name'] ?? null) : '';
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function number(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
