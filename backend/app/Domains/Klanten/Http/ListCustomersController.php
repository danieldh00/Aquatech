<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Klanten\Customer;
use App\Domains\Team\SensitiveData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * The customer list, searched, filtered and paged on the server. Every search word must occur in the name, company,
 * e-mail address, phone or address.
 */
final class ListCustomersController
{
    private const array SEARCHED = ['name', 'company_name', 'email', 'phone', 'address'];

    /**
     * The customers that match the search, group and archive filter of the request (shared with the Excel export).
     *
     * @return Builder<Customer>
     */
    public static function filtered(ListCustomersRequest $request): Builder
    {
        $query = Customer::query()->select(Customer::COLUMNS)->with('account');

        $columns = SensitiveData::searchable(self::SEARCHED, $request->user());
        foreach ($request->words() as $word) {
            $pattern = '%'.addcslashes($word, '%_\\').'%';
            $query->where(function (Builder $match) use ($pattern, $columns): void {
                foreach ($columns as $column) {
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

        return $query;
    }

    public function __invoke(ListCustomersRequest $request): JsonResponse
    {
        $page = self::filtered($request)->orderByRaw('lower(name)')->orderBy('id')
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
