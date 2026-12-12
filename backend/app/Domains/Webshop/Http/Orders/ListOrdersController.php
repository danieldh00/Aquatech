<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\WebOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * The webshop orders in the app, newest first, searched on number, name or e-mail and filtered on status.
 */
final class ListOrdersController
{
    public function __invoke(ListOrdersRequest $request): JsonResponse
    {
        $query = WebOrder::query()->select(WebOrder::LIST_COLUMNS);

        $search = $request->search();
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function (Builder $match) use ($pattern): void {
                $match->whereLike('number', $pattern)->orWhereLike('name', $pattern)->orWhereLike('email', $pattern);
            });
        }
        $status = $request->status();
        if ($status !== null) {
            $query->where('status', $status);
        }

        $page = $query->orderByDesc('created_at')->orderByDesc('number')->paginate(perPage: $request->perPage(), page: $request->pageNumber());

        $data = [];
        foreach ($page->items() as $order) {
            $data[] = OrderData::summary($order);
        }

        return new JsonResponse([
            'data' => $data,
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
        ]);
    }
}
