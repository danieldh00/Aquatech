<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Klanten\Debtor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * The debtors, highest number first, searched on name, e-mail address or exact debtor number. The number of invoices
 * and the open amount join here when the invoices move (domain Facturen).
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

        $data = [];
        foreach ($page->items() as $debtor) {
            $data[] = DebtorData::from($debtor);
        }

        return new JsonResponse([
            'data' => $data,
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
        ]);
    }
}
