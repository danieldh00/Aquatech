<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Invoices\Invoice;
use App\Domains\Klanten\Debtor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * The debtors, highest number first, searched on name, e-mail address or exact debtor number. With, per debtor, the number of invoices,
 * the open amount (final invoices) and the date of the latest invoice, read in one query for the page.
 */
final class ListDebtorsController
{
    public function __invoke(ListDebtorsRequest $request): JsonResponse
    {
        $query = Debtor::query()->select(Debtor::COLUMNS);

        $search = $request->search();
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function (Builder $match) use ($pattern, $search): void {
                $match->whereLike('name', $pattern)->orWhereLike('email', $pattern);
                if (preg_match('/^\d{1,9}$/', $search) === 1) {
                    $match->orWhere('number', (int) $search);
                }
            });
        }

        $page = $query->orderByDesc('number')->paginate(perPage: $request->perPage(), page: $request->pageNumber());

        $ids = array_map(static fn (Debtor $debtor): string => $debtor->id, $page->items());
        /** @var array<string, array{invoice_count: int, open_cents: int, last_invoice: string|null}> $totals */
        $totals = [];
        if ($ids !== []) {
            $rows = Invoice::query()
                ->whereIn('debtor_id', $ids)
                ->groupBy('debtor_id')
                ->selectRaw('debtor_id, count(*) as invoice_count, coalesce(sum(case when status = ? then total_cents else 0 end), 0) as open_cents, max(invoice_date) as last_date', [Invoice::FINAL])
                ->toBase()
                ->get();
            foreach ($rows as $row) {
                $totals[is_string($row->debtor_id) ? $row->debtor_id : ''] = [
                    'invoice_count' => is_numeric($row->invoice_count) ? (int) $row->invoice_count : 0,
                    'open_cents' => is_numeric($row->open_cents) ? (int) $row->open_cents : 0,
                    'last_invoice' => is_string($row->last_date) ? substr($row->last_date, 0, 10) : null,
                ];
            }
        }

        $data = [];
        foreach ($page->items() as $debtor) {
            $data[] = DebtorData::from($debtor) + ($totals[$debtor->id] ?? ['invoice_count' => 0, 'open_cents' => 0, 'last_invoice' => null]);
        }

        return new JsonResponse([
            'data' => $data,
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
        ]);
    }
}
