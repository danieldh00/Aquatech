<?php

namespace App\Domains\Suppliers\Http;

use App\Domains\Suppliers\Supplier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * The suppliers, searched, filtered (active or archive) and paged on the server.
 */
final class ListSuppliersController
{
    public function __invoke(ListSuppliersRequest $request): JsonResponse
    {
        $query = Supplier::query()->select(['id', 'name', 'code', 'contact_name', 'email', 'phone', 'city', 'archived_at']);

        $search = $request->search();
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn (Builder $match) => $match->whereLike('name', $pattern)->orWhereLike('code', $pattern)
                ->orWhereLike('contact_name', $pattern)->orWhereLike('city', $pattern));
        }
        if ($request->status() === ListSuppliersRequest::ARCHIVED) {
            $query->whereNotNull('archived_at');
        } else {
            $query->whereNull('archived_at');
        }

        $page = $query->orderBy('name')->orderBy('id')->paginate(perPage: $request->perPage(), page: $request->pageNumber());

        $data = [];
        foreach ($page->items() as $supplier) {
            $data[] = SupplierData::summary($supplier);
        }

        return new JsonResponse(['data' => $data, 'total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage()]);
    }
}
