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
        $totals = $ids === [] ? [] : Invoice::query()
            ->whereIn('debtor_id', $ids)
            ->groupBy('debtor_id')
            ->selectRaw('debtor_id, count(*) as invoice_count, coalesce(sum(case when status = ? then total_cents else 0 end), 0) as open_cents, max(invoice_date) as last_date', [Invoice::FINAL])
            ->get()
            ->keyBy('debtor_id')
            ->all();

        $data = [];
        foreach ($page->items() as $debtor) {
            $row = $totals[$debtor->id] ?? null;
            $data[] = DebtorData::from($debtor) + [
                'invoice_count' => $row === null ? 0 : (int) $row->invoice_count,
                'open_cents' => $row === null ? 0 : (int) $row->open_cents,
                'last_invoice' => $row === null || $row->last_date === null ? null : substr((string) $row->last_date, 0, 10),
            ];
        }

        return new JsonResponse([
            'data' => $data,
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
        ]);
    }
}
