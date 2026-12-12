<?php

namespace App\Domains\Webshop\Http\Returns;

use App\Domains\Webshop\Returns\WebReturn;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Returns for staff, newest first, optionally by status; with the order number and customer name for the list.
 */
final class ListReturnsController
{
    public function __invoke(Request $request): JsonResponse
    {
        $input = $request->validate([
            'status' => ['nullable', 'string', Rule::in(WebReturn::STATUSES)],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
            'offset' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ]);
        $query = WebReturn::query()->join('web_orders', 'web_orders.id', '=', 'web_returns.web_order_id')
            ->where('web_orders.tenant_id', app(Tenancy::class)->id());
        if (is_string($input['status'] ?? null)) {
            $query->where('web_returns.status', $input['status']);
        }
        $total = (clone $query)->count();
        $rows = $query->select(['web_returns.id', 'web_returns.number', 'web_returns.status', 'web_returns.reason', 'web_returns.created_at', 'web_returns.web_order_id', 'web_orders.number as order_number', 'web_orders.name as customer_name'])
            ->orderByDesc('web_returns.created_at')->orderByDesc('web_returns.number')
            ->limit($request->integer('limit', 50))->offset($request->integer('offset'))->toBase()->get();

        return new JsonResponse([
            'total' => $total,
            'data' => $rows->map(static function (object $row): array {
                /** @var object{id: string, number: string, status: string, reason: string, created_at: string, web_order_id: string, order_number: string, customer_name: string} $row */
                return [
                    'id' => $row->id,
                    'number' => $row->number,
                    'status' => $row->status,
                    'reason' => $row->reason,
                    'created_at' => CarbonImmutable::parse($row->created_at)->toIso8601String(),
                    'order_id' => $row->web_order_id,
                    'order_number' => $row->order_number,
                    'customer_name' => $row->customer_name,
                ];
            })->all(),
        ]);
    }
}
