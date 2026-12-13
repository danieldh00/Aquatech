<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\Quantity;
use App\Domains\Purchasing\ReorderProposal;
use App\Domains\Suppliers\SupplierDirectory;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Http\Response;

/**
 * The live purchase proposal (articles below their minimum) as one Excel sheet (the old "Excel-export").
 */
final class ExportProposalController
{
    public function __invoke(ReorderProposal $proposal, SupplierDirectory $suppliers, XlsxWriter $writer): Response
    {
        $items = $proposal->items();
        $names = $suppliers->names(array_values(array_unique(array_filter(array_column($items, 'supplier_id'), is_string(...)))));
        $rows = [];
        foreach ($items as $item) {
            $supplierId = $item['supplier_id'];
            $cost = $item['unit_cost_cents'];
            $amount = $item['amount_cents'];
            $rows[] = [
                $item['code'], $item['name'], $item['unit'], Quantity::format($item['available_units']), Quantity::format($item['min_units']),
                Quantity::format($item['incoming_units']), Quantity::format($item['order_units']),
                $supplierId === null ? '' : ($names[$supplierId] ?? ''), $item['supplier_sku'] ?? '',
                $cost === null ? '' : number_format($cost / 100, 2, ',', ''), $amount === null ? '' : number_format($amount / 100, 2, ',', ''),
            ];
        }
        $bytes = $writer->build([[
            'name' => 'Bestelvoorstel',
            'header' => ['Code', 'Naam', 'Eenheid', 'Beschikbaar', 'Minimum', 'Onderweg', 'Bestellen', 'Leverancier', 'Art.nr. leverancier', 'Prijs (EUR)', 'Bedrag (EUR)'],
            'rows' => $rows,
        ]]);

        return new Response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="bestelvoorstel.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
