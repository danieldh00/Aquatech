<?php

namespace App\Domains\Suppliers\Http;

use App\Domains\Suppliers\Supplier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * The suppliers, searched, filtered (active or archive) and paged on the server. Someone without the right on purchasing
 * gets the names only, to fill a filter or choice (ADR 0171).
 */
final class ListSuppliersController
{
    public function __invoke(ListSuppliersRequest $request): JsonResponse
    {
        $query = Supplier::query()->select(['id', 'name', 'code', 'contact_name', 'email', 'phone', 'city', 'archived_at']);

        $full = $request->user()?->hasRight('inkoop.inzien') === true;
        $search = $request->search();
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn (Builder $match) => ! $full ? $match->whereLike('name', $pattern) : $match->whereLike('name', $pattern)->orWhereLike('code', $pattern)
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
            $data[] = $full ? SupplierData::summary($supplier) : ['id' => $supplier->id, 'name' => $supplier->name, 'archived' => $supplier->archived_at !== null];
        }

        return new JsonResponse(['data' => $data, 'total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage()]);
    }
}
