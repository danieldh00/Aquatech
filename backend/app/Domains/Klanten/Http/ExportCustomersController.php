<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Audit\AuditLog;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Http\Response;

/**
 * The customers of the current filter as one Excel sheet (the old "Exporteer naar Excel"): the same columns as the
 * list plus the business fields; never more than 5000 rows.
 */
final class ExportCustomersController
{
    private const int MAX_ROWS = 5000;

    /** @var list<string> */
    public const array HEADER = ['Naam', 'Bedrijf', 'Adres', 'E-mail', 'Telefoon', 'Groep', 'Groothandel', 'Groothandelskorting %', 'Inlog', 'KvK-nummer', 'Btw-nummer', 'Betaaltermijn (dagen)', 'Documenttaal'];

    public function __invoke(ListCustomersRequest $request, XlsxWriter $writer, AuditLog $audit): Response
    {
        $rows = [];
        foreach (ListCustomersController::filtered($request)->orderByRaw('lower(name)')->orderBy('id')->limit(self::MAX_ROWS)->get() as $customer) {
            $card = CustomerData::from($customer);
            $rows[] = [
                $card['name'], $card['company_name'] ?? '', $card['address'] ?? '', $card['email'] ?? '', $card['phone'] ?? '',
                $card['customer_group'], $card['wholesale'] ? 'ja' : 'nee', $card['wholesale_discount_bp'] / 100, $card['login'], $card['kvk_number'] ?? '', $card['vat_number'] ?? '',
                $card['payment_days'] === null ? '' : (string) $card['payment_days'], $card['document_language'],
            ];
        }
        $bytes = $writer->build([[
            'name' => 'Klanten',
            'header' => self::HEADER,
            'rows' => $rows,
        ]]);

        $audit->record('klanten.customers_exported', $request->user()?->id, ['rows' => count($rows)]);

        return new Response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="klanten.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
