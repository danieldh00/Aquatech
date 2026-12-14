<?php

namespace App\Domains\Webshop\Orders;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One page of "Mijn bestellingen" of a customer, newest first (ADR 0090). `?page=` (from 1) and `?per_page=` (1-50,
 * default 20); the answer has `meta` with page, per_page, total and has_more. Without `page` the first page.
 */
final class CustomerOrderPage
{
    public const int PER_PAGE = 20;

    public const int MAX_PER_PAGE = 50;

    /** Pages beyond this are never asked by the shop; it keeps OFFSET cheap. */
    public const int MAX_PAGE = 500;

    public static function respond(?string $customerId, Request $request, ?OrderBackorders $backorders = null): JsonResponse
    {
        $page = max(1, min(self::MAX_PAGE, $request->integer('page', 1)));
        $perPage = max(1, min(self::MAX_PER_PAGE, $request->integer('per_page', self::PER_PAGE)));
        if ($customerId === null) {
            return self::answer([], $page, $perPage, 0);
        }
        $query = WebOrder::query()->where('customer_id', $customerId);
        $total = (clone $query)->count();
        $orders = $query
            ->select(WebOrder::LIST_COLUMNS)
            ->orderByDesc('created_at')
            ->orderByDesc('number')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        // The label "Deels in backorder" per order (TAK-0046), from one query for the whole page.
        $flagged = ($backorders ?? app(OrderBackorders::class))->withOpenBackorder(array_values(array_map(static fn (WebOrder $order): string => $order->id, $orders->all())));

        return self::answer(array_values($orders->map(fn (WebOrder $order) => [...OrderData::summary($order), 'has_backorder' => isset($flagged[$order->id])])->all()), $page, $perPage, $total);
    }

    /**
     * @param  list<array<string, mixed>>  $data
     */
    private static function answer(array $data, int $page, int $perPage, int $total): JsonResponse
    {
        return new JsonResponse([
            'data' => $data,
            'meta' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'has_more' => $page * $perPage < $total],
        ]);
    }
}
