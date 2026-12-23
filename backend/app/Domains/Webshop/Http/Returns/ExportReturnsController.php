<?php

namespace App\Domains\Webshop\Http\Returns;

use App\Domains\Invoices\Invoice;
use App\Domains\Team\SensitiveData;
use App\Domains\Webshop\Orders\WebOrderLine;
use App\Domains\Webshop\Returns\WebReturn;
use App\Domains\Webshop\Returns\WebReturnLine;
use App\Support\Spreadsheet\XlsxWriter;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

/**
 * GET /api/webshop/returns/export: the returns as Excel, one row per returned line, with the same status filter as the
 * list, newest first, at most MAX_RETURNS returns (a last row says so when there are more).
 */
final class ExportReturnsController
{
    public const int MAX_RETURNS = 5000;

    private const array HEADER = ['Retour', 'Aangevraagd', 'Status', 'Bestelling', 'Klant', 'E-mail', 'Reden', 'Artikelnummer', 'Omschrijving', 'Aantal', 'Prijs excl. btw', 'Terug op voorraad', 'Creditnota'];

    private const array REASONS = ['niet_nodig' => 'Niet meer nodig', 'verkeerd' => 'Verkeerd artikel', 'defect' => 'Defect', 'anders' => 'Anders'];

    public function __invoke(ExportReturnsRequest $request, XlsxWriter $writer): Response
    {
        $input = $request->validated();
        $query = WebReturn::query()->join('web_orders', 'web_orders.id', '=', 'web_returns.web_order_id')
            ->where('web_orders.tenant_id', app(Tenancy::class)->id());
        if (is_string($input['status'] ?? null)) {
            $query->where('web_returns.status', $input['status']);
        }
        /** @var Collection<int, object{id: string, number: string, status: string, reason: string, restocked: mixed, created_at: string, order_number: string, customer_name: string, customer_email: string}> $returns */
        $returns = $query->select(['web_returns.id', 'web_returns.number', 'web_returns.status', 'web_returns.reason', 'web_returns.restocked', 'web_returns.created_at', 'web_orders.number as order_number', 'web_orders.name as customer_name', 'web_orders.email as customer_email'])
            ->orderByDesc('web_returns.created_at')->orderByDesc('web_returns.number')->limit(self::MAX_RETURNS + 1)->toBase()->get();
        $truncated = $returns->count() > self::MAX_RETURNS;
        $returns = $returns->take(self::MAX_RETURNS);
        $returnIds = [];
        foreach ($returns as $return) {
            $returnIds[] = $return->id;
        }

        /** @var array<string, list<WebReturnLine>> $lines */
        $lines = [];
        $orderLineIds = [];
        foreach (WebReturnLine::query()->select(WebReturnLine::COLUMNS)->whereIn('web_return_id', $returnIds)->get() as $line) {
            $lines[$line->web_return_id][] = $line;
            $orderLineIds[$line->web_order_line_id] = true;
        }
        /** @var array<string, WebOrderLine> $orderLines */
        $orderLines = [];
        foreach (WebOrderLine::query()->select(['id', 'code', 'name', 'unit_excl_cents'])->whereIn('id', array_keys($orderLineIds))->get() as $orderLine) {
            $orderLines[$orderLine->id] = $orderLine;
        }
        /** @var array<string, string> $credits */
        $credits = [];
        foreach (Invoice::query()->select(['web_return_id', 'number'])->whereIn('web_return_id', $returnIds)->whereNotNull('number')->orderBy('created_at')->orderBy('id')->get() as $credit) {
            if ($credit->web_return_id !== null && $credit->number !== null) {
                // One credit note per invoice of the order.
                $credits[$credit->web_return_id] = isset($credits[$credit->web_return_id]) ? $credits[$credit->web_return_id].', '.$credit->number : $credit->number;
            }
        }

        $rows = [];
        foreach ($returns as $return) {
            foreach ($lines[$return->id] ?? [] as $line) {
                $orderLine = $orderLines[$line->web_order_line_id] ?? null;
                $rows[] = [
                    $return->number,
                    CarbonImmutable::parse($return->created_at)->timezone('Europe/Amsterdam')->format('Y-m-d H:i'),
                    ucfirst($return->status), $return->order_number, $return->customer_name, $return->customer_email,
                    self::REASONS[$return->reason] ?? $return->reason, $orderLine?->code, $orderLine?->name, $line->qty,
                    $orderLine === null ? null : $orderLine->unit_excl_cents / 100,
                    $return->status === WebReturn::COMPLETED ? ($return->restocked ? 'ja' : 'nee') : '',
                    $credits[$return->id] ?? '',
                ];
            }
        }
        if ($truncated) {
            $rows[] = array_pad(['Let op: alleen de nieuwste '.self::MAX_RETURNS.' retouren staan in dit bestand. Kies een status om te beperken.'], count(self::HEADER), null);
        }

        return new Response($writer->build(SensitiveData::sheets([['name' => 'Retouren', 'header' => self::HEADER, 'rows' => $rows]], [
            SensitiveData::PROJECT => ['Prijs excl. btw'],
            SensitiveData::CONTACT => ['E-mail'],
        ], $request->user())), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="webshop-retouren-'.now()->timezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
