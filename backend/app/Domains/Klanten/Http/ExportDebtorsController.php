<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Debtor;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Http\Response;

/**
 * The debtors of the current search as one Excel sheet: the columns of the list plus the contact details; never
 * more than 5000 rows. The amounts are in euros.
 */
final class ExportDebtorsController
{
    private const int MAX_ROWS = 5000;

    public function __invoke(ListDebtorsRequest $request, XlsxWriter $writer, AuditLog $audit): Response
    {
        $debtors = ListDebtorsController::filtered($request)->orderByDesc('number')->limit(self::MAX_ROWS)->get();
        $totals = ListDebtorsController::totalsOf(array_values($debtors->map(static fn (Debtor $debtor): string => $debtor->id)->all()));

        $rows = [];
        foreach ($debtors as $debtor) {
            $total = $totals[$debtor->id] ?? ListDebtorsController::NO_INVOICES;
            $last = $total['last_invoice'];
            $rows[] = [
                $debtor->number, $debtor->name, $debtor->contact ?? '', $debtor->address ?? '', $debtor->email ?? '', $debtor->phone ?? '',
                $debtor->vat_number ?? '', Debtor::SOURCES[$debtor->source] ?? $debtor->source, $total['invoice_count'],
                $total['open_cents'] / 100, $last === null ? '' : date('d-m-Y', (int) strtotime($last)),
            ];
        }
        $bytes = $writer->build([[
            'name' => 'Debiteuren',
            'header' => ['Nummer', 'Naam', 'Contactpersoon', 'Adres', 'E-mail', 'Telefoon', 'Btw-nummer', 'Bron', 'Facturen', 'Openstaand', 'Laatste factuur'],
            'rows' => $rows,
        ]]);

        $audit->record('klanten.debtors_exported', $request->user()?->id, ['rows' => count($rows)]);

        return new Response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="debiteuren.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
