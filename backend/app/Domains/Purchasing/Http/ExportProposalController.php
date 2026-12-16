<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\Quantity;
use App\Domains\Purchasing\ReorderProposal;
use App\Domains\Purchasing\StockGateway;
use App\Domains\Suppliers\SupplierDirectory;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Http\Response;

/**
 * The live purchase proposal (articles below their minimum) as Excel: the sheet Bestelvoorstel with location, reserved,
 * order-up-to and backorder, and the sheet "Per leverancier" with the lines and the amount per supplier (TAK-0112).
 */
final class ExportProposalController
{
    /** @var list<string> */
    public const array HEADER = ['Code', 'Naam', 'Eenheid', 'Locatie', 'Beschikbaar', 'Gereserveerd', 'Minimum', 'Bestellen tot', 'Onderweg', 'Backorder', 'Backorder bij bestelling', 'Bestellen', 'Leverancier', 'Art.nr. leverancier', 'Prijs (EUR)', 'Bedrag (EUR)'];

    /** @var list<string> */
    public const array SUPPLIER_HEADER = ['Leverancier', 'Regels', 'Bedrag (EUR)', 'Opmerking'];

    public function __invoke(ReorderProposal $proposal, SupplierDirectory $suppliers, StockGateway $stock, XlsxWriter $writer): Response
    {
        $items = $proposal->items();
        $names = $suppliers->names(array_values(array_unique(array_filter(array_column($items, 'supplier_id'), is_string(...)))));
        $articleIds = array_map(static fn (array $item): string => $item['article_id'], $items);
        $locations = $stock->locations($articleIds);
        $levels = $stock->levels($articleIds);
        $rows = [];
        /** @var array<string, array{lines: int, cents: int, unknown: int}> $perSupplier */
        $perSupplier = [];
        foreach ($items as $item) {
            $supplierId = $item['supplier_id'];
            $cost = $item['unit_cost_cents'];
            $amount = $item['amount_cents'];
            $supplierName = $supplierId === null ? '' : ($names[$supplierId] ?? '');
            $group = $perSupplier[$supplierName] ?? ['lines' => 0, 'cents' => 0, 'unknown' => 0];
            $perSupplier[$supplierName] = [
                'lines' => $group['lines'] + 1,
                'cents' => $group['cents'] + ($amount ?? 0),
                'unknown' => $group['unknown'] + ($amount === null ? 1 : 0),
            ];
            $rows[] = [
                $item['code'], $item['name'], $item['unit'], $locations[$item['article_id']] ?? '',
                Quantity::format($item['available_units']), Quantity::format(Quantity::toUnits($levels[$item['article_id']]['reserved'] ?? '0')), Quantity::format($item['min_units']),
                Quantity::format($item['target_units']), Quantity::format($item['incoming_units']),
                Quantity::format($item['backorder_units']), implode(', ', $item['backorder_orders']), Quantity::format($item['order_units']),
                $supplierName, $item['supplier_sku'],
                $cost === null ? '' : number_format($cost / 100, 2, ',', ''), $amount === null ? '' : number_format($amount / 100, 2, ',', ''),
            ];
        }
        ksort($perSupplier);
        $supplierRows = [];
        foreach ($perSupplier as $name => $group) {
            $supplierRows[] = [$name === '' ? '(geen voorkeursleverancier)' : $name, $group['lines'], number_format($group['cents'] / 100, 2, ',', ''), $group['unknown'] > 0 ? $group['unknown'].' regel(s) zonder prijs' : ''];
        }
        $bytes = $writer->build([[
            'name' => 'Bestelvoorstel',
            'header' => self::HEADER,
            'rows' => $rows,
        ], [
            'name' => 'Per leverancier',
            'header' => self::SUPPLIER_HEADER,
            'rows' => $supplierRows,
        ]]);

        return new Response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="bestelvoorstel.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
