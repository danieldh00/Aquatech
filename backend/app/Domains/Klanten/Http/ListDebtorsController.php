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
    /** @var array{invoice_count: int, open_cents: int, last_invoice: string|null} */
    public const array NO_INVOICES = ['invoice_count' => 0, 'open_cents' => 0, 'last_invoice' => null];

    public function __invoke(ListDebtorsRequest $request): JsonResponse
    {
        $page = self::filtered($request)->orderByDesc('number')->paginate(perPage: $request->perPage(), page: $request->pageNumber());

        $totals = self::totalsOf(array_values(array_map(static fn (Debtor $debtor): string => $debtor->id, $page->items())));

        $data = [];
        foreach ($page->items() as $debtor) {
            $data[] = DebtorData::from($debtor) + ($totals[$debtor->id] ?? self::NO_INVOICES);
        }

        return new JsonResponse([
            'data' => $data,
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
        ]);
    }

    /**
     * The debtors that match the search of the request (also used by the Excel export).
     *
     * @return Builder<Debtor>
     */
    public static function filtered(ListDebtorsRequest $request): Builder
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

        return $query;
    }

    /**
     * Per debtor id the number of invoices, the open amount (final invoices) and the date of the latest invoice, in one query.
     *
     * @param  list<string>  $ids
     * @return array<string, array{invoice_count: int, open_cents: int, last_invoice: string|null}>
     */
    public static function totalsOf(array $ids): array
    {
        $totals = [];
        if ($ids === []) {
            return $totals;
        }
        $rows = Invoice::query()
            ->whereIn('debtor_id', $ids)
            ->groupBy('debtor_id')
            ->selectRaw('debtor_id, count(*) as invoice_count, coalesce(sum(case when status = ? then total_cents else 0 end), 0) as open_cents, max(invoice_date) as last_date', [Invoice::FINAL])
            ->toBase()
            ->get();
        foreach ($rows as $row) {
            if (! is_string($row->debtor_id)) {
                continue;
            }
            $totals[$row->debtor_id] = [
                'invoice_count' => is_numeric($row->invoice_count) ? (int) $row->invoice_count : 0,
                'open_cents' => is_numeric($row->open_cents) ? (int) $row->open_cents : 0,
                'last_invoice' => is_string($row->last_date) ? substr($row->last_date, 0, 10) : null,
            ];
        }

        return $totals;
    }
}
