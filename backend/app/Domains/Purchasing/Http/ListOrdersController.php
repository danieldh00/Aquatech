<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\Ids;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderLine;
use App\Domains\Suppliers\SupplierDirectory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The purchase orders, newest first, filtered on status (or `open`), supplier, origin, creation date or number and paged on the server.
 */
final class ListOrdersController
{
    public function __invoke(ListOrdersRequest $request, OrderData $data, SupplierDirectory $suppliers): JsonResponse
    {
        $query = self::filtered($request)->with('parcels')->select(['id', 'number', 'supplier_id', 'status', 'origin', 'expected_on', 'supplier_reference', 'created_at', 'ordered_at', 'closed_at']);

        $page = $query->paginate(perPage: $request->perPage(), page: $request->pageNumber());
        /** @var list<PurchaseOrder> $orders */
        $orders = array_values($page->items());
        $linesByOrder = [];
        $orderIds = array_map(fn (PurchaseOrder $order): string => $order->id, $orders);
        foreach (PurchaseOrderLine::query()->select(['order_id', 'quantity', 'received_quantity', 'unit_cost_cents'])->whereIn('order_id', $orderIds)->get() as $line) {
            $linesByOrder[$line->order_id][] = $line;
        }
        $names = $suppliers->names(Ids::list(array_map(fn (PurchaseOrder $order): string => $order->supplier_id, $orders)));

        $rows = [];
        foreach ($orders as $order) {
            $rows[] = $data->summary($order, new Collection($linesByOrder[$order->id] ?? []), $names);
        }

        return new JsonResponse(['data' => $rows, 'total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage()]);
    }

    /**
     * The orders of the request's filters, newest first, without a column choice (the list and the Excel export share it).
     *
     * @return Builder<PurchaseOrder>
     */
    public static function filtered(ListOrdersRequest $request): Builder
    {
        $query = PurchaseOrder::query();
        $status = $request->status();
        if ($status === ListOrdersRequest::OPEN) {
            $query->whereIn('status', PurchaseOrder::OPEN_STATUSES);
        } elseif ($status !== '') {
            $query->where('status', $status);
        }
        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->string('supplier_id')->toString());
        }
        if ($request->filled('origin')) {
            $query->where('origin', $request->string('origin')->toString());
        }
        if ($request->filled('from')) {
            $query->where('created_at', '>=', Carbon::parse($request->string('from')->toString(), 'Europe/Amsterdam')->startOfDay()->toIso8601String());
        }
        if ($request->filled('to')) {
            $query->where('created_at', '<', Carbon::parse($request->string('to')->toString(), 'Europe/Amsterdam')->addDay()->startOfDay()->toIso8601String());
        }
        $search = $request->string('q')->trim()->toString();
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn ($match) => $match->whereLike('number', $pattern)->orWhereLike('supplier_reference', $pattern));
        }

        return $query->orderByDesc('created_at')->orderByDesc('number');
    }
}
