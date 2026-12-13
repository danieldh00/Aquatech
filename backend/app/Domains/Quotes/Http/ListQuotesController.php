<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Invoices\QuoteInvoices;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * The quotes, newest first: search on number, title and customer, filter on status and archive. Without the right
 * `offertes.alle` only the own quotes.
 */
final class ListQuotesController
{
    public function __invoke(ListQuotesRequest $request, QuoteInvoices $invoices): JsonResponse
    {
        $user = QuoteAccess::user($request);
        $query = Quote::query()->alive();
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
        if ($request->filter('status') !== '') {
            $query->where('status', $request->filter('status'));
        }
        match ($request->archiveMode()) {
            'alleen' => $query->whereNotNull('archived_at'),
            'toon' => $query,
            default => $query->whereNull('archived_at'),
        };
        $stats = $this->stats($query);

        $page = $query->select(Quote::LIST_COLUMNS)->orderByDesc('quote_date')->orderByDesc('number')
            ->paginate(perPage: ListQuotesRequest::PER_PAGE, page: $request->pageNumber());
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
        $open = (clone $query)->whereIn('status', [Quote::DRAFT, Quote::SENT]);
        $won = (clone $query)->where('status', Quote::ACCEPTED);

        return [
            'open_cents' => (int) $open->sum('excl_cents'),
            'open_count' => $open->count(),
            'won_cents' => (int) $won->sum('excl_cents'),
            'won_count' => $won->count(),
        ];
    }
}
