<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Quotes\DocumentKind;
use App\Domains\Team\SensitiveData;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\WebOrder;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * The webshop orders in the app, newest first, searched on number, name, e-mail or quote number and filtered on source, status, payment and period.
 */
final class ListOrdersController
{
    public function __invoke(ListOrdersRequest $request): JsonResponse
    {
        $query = self::filtered($request, WebOrder::query()->select(WebOrder::LIST_COLUMNS));

        $page = DocumentKind::select($query, 'web_orders')->orderByDesc('created_at')->orderByDesc('number')->paginate(perPage: $request->perPage(), page: $request->pageNumber());

        $data = [];
        foreach ($page->items() as $order) {
            $data[] = [...OrderData::summary($order), ...DocumentKind::of($order), 'waiting_days' => $order->waitingDays()];
        }

        return new JsonResponse([
            'data' => $data,
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'counts' => self::counts(),
        ]);
    }

    /**
     * The search and the filters of the list, shared with the Excel export.
     *
     * @param  Builder<WebOrder>  $query
     * @return Builder<WebOrder>
     */
    public static function filtered(ListOrdersRequest $request, Builder $query): Builder
    {
        // Archived orders are out of the list and the Excel export (Beheer > Archief brings them back).
        $query->whereNull('archived_at');
        $search = $request->search();
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function (Builder $match) use ($pattern, $request): void {
                foreach (SensitiveData::searchable(['number', 'name', 'email'], $request->user()) as $column) {
                    $match->orWhereLike($column, $pattern);
                }
                $match->orWhereIn('quote_id', DB::table('quotes')->select('id')->where('tenant_id', app(Tenancy::class)->id())->whereLike('number', $pattern));
            });
        }
        $source = $request->source();
        if ($source !== null) {
            $query->where('source', $source);
        }
        $status = $request->status();
        if ($status !== null) {
            $query->where('status', $status);
        }
        if ($request->waiting()) {
            WebOrder::awaitingPayment($query);
        }
        $from = $request->from();
        if ($from !== null) {
            $query->where('created_at', '>=', $from);
        }
        $until = $request->until();
        if ($until !== null) {
            $query->where('created_at', '<', $until);
        }

        return DocumentKind::filter($query, 'web_orders', $request->salesKind());
    }

    /**
     * The number of orders per status over all orders (the line under the filters of the screen), zero for a status
     * without orders.
     *
     * @return array<string, int>
     */
    private static function counts(): array
    {
        $counts = array_fill_keys(WebOrder::STATUSES, 0);
        foreach (WebOrder::query()->whereNull('archived_at')->selectRaw('status, count(*) as total')->groupBy('status')->get() as $row) {
            $total = $row->getAttribute('total');
            $counts[$row->status] = is_numeric($total) ? (int) $total : 0;
        }

        return $counts;
    }
}
