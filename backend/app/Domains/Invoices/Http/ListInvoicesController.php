<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\OpenAmount;
use App\Domains\Invoices\Reminders\InvoiceReminder;
use App\Domains\Invoices\Reminders\PaymentReminderSettings;
use App\Domains\Invoices\Visma\VismaInvoice;
use App\Domains\Quotes\DocumentKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * The invoices, newest first, with filters; drafts without number first within their date. Also the open amount of the
 * filtered final invoices, the figures above the old overview (`stats`, over all invoices) and per row the latest sent
 * payment reminder and the Visma state.
 */
final class ListInvoicesController
{
    public function __invoke(ListInvoicesRequest $request): JsonResponse
    {
        $query = Invoice::query()->whereNull('archived_at');

        $search = $request->filter('q');
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function (Builder $match) use ($pattern): void {
                $match->whereLike('number', $pattern)->orWhereLike('customer_name', $pattern)->orWhereLike('reference', $pattern);
            });
        }
        $status = $request->filter('status');
        if ($status === 'open' || $status === 'te_laat') {
            $query->where('status', Invoice::FINAL)->where('kind', Invoice::INVOICE)->whereNull('credited_at')->whereRaw(OpenAmount::SQL.' <> 0');
            if ($status === 'te_laat') {
                $query->where('due_date', '<', CarbonImmutable::now('Europe/Amsterdam')->toDateString());
            }
        } elseif ($status === 'niet_verstuurd') {
            Invoice::undelivered($query);
        } elseif ($status !== '') {
            $query->where('status', $status);
        }
        foreach (['kind' => 'kind', 'customer_id' => 'customer_id', 'debtor_id' => 'debtor_id'] as $field => $column) {
            if ($request->filter($field) !== '') {
                $query->where($column, $request->filter($field));
            }
        }
        if ($request->filter('from') !== '') {
            $query->where('invoice_date', '>=', $request->filter('from'));
        }
        if ($request->filter('to') !== '') {
            $query->where('invoice_date', '<=', $request->filter('to'));
        }

        DocumentKind::filter($query, 'invoices', $request->filter('sales_kind'));

        $open = (clone $query)->where('status', Invoice::FINAL)->selectRaw('COALESCE(SUM('.OpenAmount::SQL.'), 0) AS cents')->toBase()->value('cents');
        DocumentKind::select($query->select(Invoice::LIST_COLUMNS)->selectRaw(OpenAmount::SQL.' AS open_cents'), 'invoices');
        $column = $request->sortColumn();
        if ($column === null) {
            $query->orderByDesc('invoice_date')->orderByRaw('number_sequence desc nulls first')->orderByDesc('created_at')->orderByDesc('id');
        } else {
            // The columns come from the fixed list in the request; empty values (a draft has no number yet) go last either way.
            $direction = $request->sortDescending() ? ' desc' : ' asc';
            foreach (explode(', ', $column) as $name) {
                // @phpstan-ignore argument.type (the column is one of the fixed names in the request, never user text)
                $query->orderByRaw($name.$direction.' nulls last');
            }
            $query->orderByDesc('created_at')->orderByDesc('id');
        }
        $page = $query->paginate(perPage: $request->perPage(), page: $request->pageNumber());

        $ids = array_values(array_map(static fn (Invoice $invoice): string => $invoice->id, $page->items()));
        $reminders = $this->latestReminders($ids);
        $visma = VismaInvoice::query()->select(VismaInvoice::COLUMNS)->whereIn('invoice_id', $ids)->get()->keyBy('invoice_id');

        $data = [];
        foreach ($page->items() as $invoice) {
            $vismaRow = $visma->get($invoice->id);
            $data[] = [
                ...InvoiceData::summary($invoice),
                ...DocumentKind::of($invoice),
                'send_error' => $invoice->send_error,
                'open_cents' => is_numeric($invoice->getAttribute('open_cents')) ? (int) $invoice->getAttribute('open_cents') : 0,
                'reminder' => $reminders[$invoice->id] ?? null,
                'visma' => $vismaRow === null ? null : ['number' => $vismaRow->visma_number, 'synced' => $vismaRow->visma_invoice_id !== null && $vismaRow->visma_invoice_id !== '', 'error' => $vismaRow->error],
            ];
        }

        return new JsonResponse([
            'data' => $data,
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'open_cents' => is_numeric($open) ? (int) $open : 0,
            'stats' => $this->stats(),
        ]);
    }

    /**
     * The four figures above the overview, over all invoices: open (OpenAmount), past the due date, invoiced this month
     * (excluding VAT, drafts excluded) and the number of drafts.
     *
     * @return array{open_cents: int, open_count: int, overdue_cents: int, overdue_count: int, month_excl_cents: int, draft_count: int}
     */
    private function stats(): array
    {
        $today = CarbonImmutable::now('Europe/Amsterdam');
        $row = Invoice::query()
            ->selectRaw(
                'COALESCE(SUM('.OpenAmount::SQL.'), 0) AS open_cents, '
                .'COUNT(*) FILTER (WHERE '.OpenAmount::SQL.' <> 0) AS open_count, '
                .'COALESCE(SUM('.OpenAmount::SQL.') FILTER (WHERE due_date < ?), 0) AS overdue_cents, '
                .'COUNT(*) FILTER (WHERE '.OpenAmount::SQL.' <> 0 AND due_date < ?) AS overdue_count, '
                .'COALESCE(SUM(excl_cents) FILTER (WHERE status != ? AND invoice_date BETWEEN ? AND ?), 0) AS month_excl_cents, '
                .'COUNT(*) FILTER (WHERE status = ?) AS draft_count',
                [
                    $today->toDateString(),
                    $today->toDateString(),
                    Invoice::DRAFT, $today->startOfMonth()->toDateString(), $today->endOfMonth()->toDateString(),
                    Invoice::DRAFT,
                ],
            )
            ->toBase()
            ->first();

        $values = (array) $row;
        $int = static function (string $key) use ($values): int {
            $value = $values[$key] ?? 0;

            return is_numeric($value) ? (int) $value : 0;
        };

        return [
            'open_cents' => $int('open_cents'),
            'open_count' => $int('open_count'),
            'overdue_cents' => $int('overdue_cents'),
            'overdue_count' => $int('overdue_count'),
            'month_excl_cents' => $int('month_excl_cents'),
            'draft_count' => $int('draft_count'),
        ];
    }

    /**
     * The newest sent payment reminder per invoice.
     *
     * @param  list<string>  $invoiceIds
     * @return array<string, array{title: string, sent_at: string}>
     */
    private function latestReminders(array $invoiceIds): array
    {
        $latest = [];
        $rows = InvoiceReminder::query()->select(InvoiceReminder::COLUMNS)->whereIn('invoice_id', $invoiceIds)
            ->where('status', InvoiceReminder::SENT)->orderBy('sent_at')->get();
        foreach ($rows as $row) {
            $latest[$row->invoice_id] = ['title' => PaymentReminderSettings::title($row->step_key), 'sent_at' => $row->sent_at->toIso8601ZuluString()];
        }

        return $latest;
    }
}
