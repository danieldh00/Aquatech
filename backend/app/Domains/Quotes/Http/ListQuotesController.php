<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Invoices\QuoteInvoices;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteData;
use App\Domains\Quotes\QuoteStates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * The quotes, newest first unless a column is chosen: search on number, title and customer, filter on status and archive. Without the right
 * `offertes.alle` only the own quotes.
 */
final class ListQuotesController
{
    public function __invoke(ListQuotesRequest $request, QuoteInvoices $invoices): JsonResponse
    {
        $user = QuoteAccess::user($request);
        $query = $request->archiveMode() === ListQuotesRequest::DELETED ? Quote::query()->whereNotNull('deleted_at') : Quote::query()->alive();
        if (! QuoteAccess::seesAll($user) || ! $request->wantsAll()) {
            $query->where('owner_id', $user->id);
        }
        $search = $request->filter('search');
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function (Builder $match) use ($pattern): void {
                $match->whereLike('number', $pattern)->orWhereLike('title', $pattern)->orWhereLike('customer_name', $pattern);
            });
        }
        $status = $request->filter('status');
        if (in_array($status, QuoteStates::ALL, true)) {
            QuoteStates::only($query->getQuery(), $status);
        } elseif ($status !== '') {
            $query->where('status', $status);
        }
        if ($request->filter('kind') !== '') {
            $query->where('kind', $request->filter('kind'));
        }
        if ($request->filter('source') !== '') {
            $query->where('source', $request->filter('source'));
        }
        match ($request->archiveMode()) {
            'alleen' => $query->whereNotNull('archived_at'),
            'toon', ListQuotesRequest::DELETED => $query,
            default => $query->whereNull('archived_at'),
        };
        $stats = $this->stats($query);

        $query->select(Quote::LIST_COLUMNS);
        $column = $request->sortColumn();
        if ($column === null) {
            $query->orderByDesc('quote_date')->orderByDesc('number');
        } else {
            // The column comes from the fixed list in the request; empty values go last either way.
            // @phpstan-ignore argument.type (the column is one of the fixed names in the request, never user text)
            $query->orderByRaw($column.($request->sortDescending() ? ' desc' : ' asc').' nulls last')->orderByDesc('number');
        }
        $page = $query->paginate(perPage: ListQuotesRequest::PER_PAGE, page: $request->pageNumber());
        /** @var list<Quote> $items */
        $items = array_values($page->items());
        $ids = array_map(static fn (Quote $quote): string => $quote->id, $items);
        $owners = QuoteAccess::owners(array_values(array_filter(array_map(static fn (Quote $quote): ?string => $quote->owner_id, $items))));
        $invoiced = $invoices->quotesWithInvoice($ids);
        $data = [];
        foreach ($items as $quote) {
            $data[] = QuoteData::summary($quote, $quote->owner_id === null ? null : ($owners[$quote->owner_id] ?? null), isset($invoiced[$quote->id]));
        }

        return new JsonResponse(['data' => $data, 'total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'stats' => $stats]);
    }

    /**
     * The three figures above the overview, over everything the filters select: the number of quotes, the open ones
     * (draft or sent) and the accepted ones, both excluding VAT.
     *
     * @param  Builder<Quote>  $query
     * @return array{open_cents: int, open_count: int, won_cents: int, won_count: int}
     */
    private function stats(Builder $query): array
    {
        $row = (clone $query)
            ->reorder()
            ->toBase()
            ->selectRaw(
                'COALESCE(SUM(excl_cents) FILTER (WHERE status IN (?, ?)), 0) AS open_cents, '
                .'COUNT(*) FILTER (WHERE status IN (?, ?)) AS open_count, '
                .'COALESCE(SUM(excl_cents) FILTER (WHERE status = ?), 0) AS won_cents, '
                .'COUNT(*) FILTER (WHERE status = ?) AS won_count',
                [Quote::DRAFT, Quote::SENT, Quote::DRAFT, Quote::SENT, Quote::ACCEPTED, Quote::ACCEPTED],
            )
            ->first();

        $values = (array) $row;
        $int = static function (string $key) use ($values): int {
            $value = $values[$key] ?? 0;

            return is_numeric($value) ? (int) $value : 0;
        };

        return [
            'open_cents' => $int('open_cents'),
            'open_count' => $int('open_count'),
            'won_cents' => $int('won_cents'),
            'won_count' => $int('won_count'),
        ];
    }
}
