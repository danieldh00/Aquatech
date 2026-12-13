<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderLine;
use App\Domains\Purchasing\Quantity;
use App\Domains\Suppliers\SupplierDirectory;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Http\Response;

/**
 * GET /api/purchasing/orders/{order}/excel: the lines of one purchase order as an Excel sheet to send to the supplier
 * (the old "Excel voor de leverancier"): article number of the supplier, our code, description, quantity, unit, price and amount.
 */
final class OrderExcelController
{
    public function __invoke(PurchaseOrder $order, SupplierDirectory $suppliers, XlsxWriter $writer): Response
    {
        $rows = [];
        $total = 0;
        /** @var PurchaseOrderLine $line */
        foreach ($order->lines()->get() as $line) {
            $amount = $line->unit_cost_cents === null ? null : Quantity::amountCents($line->quantityUnits(), $line->unit_cost_cents);
            $total += $amount ?? 0;
            $rows[] = [
                $line->supplier_sku, $line->code, $line->name, Quantity::format($line->quantityUnits()), $line->unit,
                $line->unit_cost_cents === null ? '' : number_format($line->unit_cost_cents / 100, 2, ',', ''),
                $amount === null ? '' : number_format($amount / 100, 2, ',', ''),
            ];
        }
        $supplier = $suppliers->names([$order->supplier_id])[$order->supplier_id] ?? '';
        $rows[] = ['', '', 'Totaal '.$order->number.($supplier === '' ? '' : ' - '.$supplier), '', '', '', number_format($total / 100, 2, ',', '')];
        $bytes = $writer->build([[
            'name' => substr($order->number, 0, 31),
            'header' => ['Art.nr. leverancier', 'Artikelcode', 'Omschrijving', 'Aantal', 'Eenheid', 'Prijs (EUR)', 'Bedrag (EUR)'],
            'rows' => $rows,
        ]]);

        return new Response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.preg_replace('/[^0-9A-Za-z._-]/', '-', $order->number).'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
