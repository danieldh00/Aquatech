<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Klanten\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * The customer list, searched, filtered and paged on the server. Every search word must occur in the name, company,
 * e-mail address, phone or address.
 */
final class ListCustomersController
{
    private const array SEARCHED = ['name', 'company_name', 'email', 'phone', 'address'];

    public function __invoke(ListCustomersRequest $request): JsonResponse
    {
        $query = Customer::query()->select(Customer::COLUMNS)->with('account');

        foreach ($request->words() as $word) {
            $pattern = '%'.addcslashes($word, '%_\\').'%';
            $query->where(function (Builder $match) use ($pattern): void {
                foreach (self::SEARCHED as $column) {
                    $match->orWhereLike($column, $pattern);
                }
            });
        }

        $group = $request->group();
        if ($group === Customer::PRIVATE || $group === Customer::BUSINESS) {
            $query->where('customer_group', $group);
        } elseif ($group === 'groothandel') {
            $query->where('wholesale', true);
        } elseif ($group === 'aanvraag') {
            $query->whereNotNull('business_requested_at');
        }

        $archive = $request->archive();
        if ($archive === ListCustomersRequest::ARCHIVE_ONLY) {
            $query->whereNotNull('archived_at');
        } elseif ($archive !== ListCustomersRequest::ARCHIVE_ALL) {
            $query->whereNull('archived_at');
        }

        $page = $query->orderByRaw('lower(name)')->orderBy('id')
            ->paginate(perPage: $request->perPage(), page: $request->pageNumber());

        $data = [];
        foreach ($page->items() as $customer) {
            $data[] = CustomerData::from($customer);
        }

        return new JsonResponse([
            'data' => $data,
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
        ]);
    }
}
