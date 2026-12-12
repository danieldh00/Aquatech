<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * The invoices, newest first, with filters; drafts without number first within their date. Also the open amount of the
 * filtered final invoices.
 */
final class ListInvoicesController
{
    public function __invoke(ListInvoicesRequest $request): JsonResponse
    {
        $query = Invoice::query();

        $search = $request->filter('q');
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function (Builder $match) use ($pattern): void {
                $match->whereLike('number', $pattern)->orWhereLike('customer_name', $pattern)->orWhereLike('reference', $pattern);
            });
        }
        $status = $request->filter('status');
        if ($status === 'open' || $status === 'te_laat') {
            $query->where('status', Invoice::FINAL)->where('kind', Invoice::INVOICE);
            if ($status === 'te_laat') {
                $query->where('due_date', '<', CarbonImmutable::now('Europe/Amsterdam')->toDateString());
            }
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

        $open = (clone $query)->where('status', Invoice::FINAL)->sum('total_cents');
        $page = $query->select(Invoice::LIST_COLUMNS)
            ->orderByDesc('invoice_date')->orderByRaw('number_sequence desc nulls first')->orderByDesc('created_at')
            ->paginate(perPage: $request->perPage(), page: $request->pageNumber());

        $data = [];
        foreach ($page->items() as $invoice) {
            $data[] = InvoiceData::summary($invoice);
        }

        return new JsonResponse([
            'data' => $data,
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'open_cents' => (int) $open,
        ]);
    }
}
