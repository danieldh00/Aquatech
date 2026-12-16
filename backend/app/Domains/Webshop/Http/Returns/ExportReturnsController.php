<?php

namespace App\Domains\Webshop\Http\Returns;

use App\Domains\Invoices\Invoice;
use App\Domains\Webshop\Orders\WebOrderLine;
use App\Domains\Webshop\Returns\WebReturn;
use App\Domains\Webshop\Returns\WebReturnLine;
use App\Support\Spreadsheet\XlsxWriter;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * GET /api/webshop/returns/export: the returns as Excel, one row per returned line, with the same status filter as the
 * list, newest first, at most MAX_RETURNS returns (a last row says so when there are more).
 */
final class ExportReturnsController
{
    public const int MAX_RETURNS = 5000;

    private const array HEADER = ['Retour', 'Aangevraagd', 'Status', 'Bestelling', 'Klant', 'E-mail', 'Reden', 'Artikelnummer', 'Omschrijving', 'Aantal', 'Prijs excl. btw', 'Terug op voorraad', 'Creditnota'];

    private const array REASONS = ['niet_nodig' => 'Niet meer nodig', 'verkeerd' => 'Verkeerd artikel', 'defect' => 'Defect', 'anders' => 'Anders'];

    public function __invoke(Request $request, XlsxWriter $writer): Response
    {
        $input = $request->validate(['status' => ['nullable', 'string', Rule::in(WebReturn::STATUSES)]]);
        $query = WebReturn::query()->join('web_orders', 'web_orders.id', '=', 'web_returns.web_order_id')
            ->where('web_orders.tenant_id', app(Tenancy::class)->id());
        if (is_string($input['status'] ?? null)) {
            $query->where('web_returns.status', $input['status']);
        }
        $returns = $query->select(['web_returns.id', 'web_returns.number', 'web_returns.status', 'web_returns.reason', 'web_returns.restocked', 'web_returns.created_at', 'web_orders.number as order_number', 'web_orders.name as customer_name', 'web_orders.email as customer_email'])
            ->orderByDesc('web_returns.created_at')->orderByDesc('web_returns.number')->limit(self::MAX_RETURNS + 1)->toBase()->get();
        $truncated = $returns->count() > self::MAX_RETURNS;
        $returns = $returns->take(self::MAX_RETURNS);
        $returnIds = $returns->pluck('id')->all();

        $lines = [];
        foreach (WebReturnLine::query()->select(WebReturnLine::COLUMNS)->whereIn('web_return_id', $returnIds)->get() as $line) {
            $lines[$line->web_return_id][] = $line;
        }
        $orderLines = [];
        foreach (WebOrderLine::query()->select(['id', 'code', 'name', 'unit_excl_cents'])->whereIn('id', array_values(array_unique(array_map(static fn (WebReturnLine $line): string => $line->web_order_line_id, array_merge([], ...array_values($lines))))))->get() as $orderLine) {
            $orderLines[$orderLine->id] = $orderLine;
        }
        $credits = [];
        foreach (Invoice::query()->select(['web_return_id', 'number'])->whereIn('web_return_id', $returnIds)->whereNotNull('number')->get() as $credit) {
            $credits[$credit->web_return_id] = $credit->number;
        }

        $rows = [];
        foreach ($returns as $return) {
            /** @var object{id: string, number: string, status: string, reason: string, restocked: mixed, created_at: string, order_number: string, customer_name: string, customer_email: string} $return */
            foreach ($lines[$return->id] ?? [] as $line) {
                $orderLine = $orderLines[$line->web_order_line_id] ?? null;
                $rows[] = [
                    CarbonImmutable::parse($return->created_at)->timezone('Europe/Amsterdam')->format('Y-m-d H:i'),
                    $return->number, ucfirst($return->status), $return->order_number, $return->customer_name, $return->customer_email,
                    self::REASONS[$return->reason] ?? $return->reason, $orderLine?->code, $orderLine?->name, $line->qty,
                    $orderLine === null ? null : $orderLine->unit_excl_cents / 100,
                    $return->status === WebReturn::COMPLETED ? ($return->restocked ? 'ja' : 'nee') : '',
                    $credits[$return->id] ?? '',
                ];
            }
        }
        // Column order of the old export: number first, then the moment.
        $rows = array_map(static fn (array $row): array => [$row[1], $row[0], ...array_slice($row, 2)], $rows);
        if ($truncated) {
            $rows[] = ['Let op: alleen de nieuwste '.self::MAX_RETURNS.' retouren staan in dit bestand. Kies een status om te beperken.', ...array_fill(0, count(self::HEADER) - 1, null)];
        }

        return new Response($writer->build([['name' => 'Retouren', 'header' => self::HEADER, 'rows' => $rows]]), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="webshop-retouren-'.now()->timezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
