<?php

namespace App\Domains\Webshop\Orders;

/**
 * Number and customer of orders for the domain Stock, which knows only their ids or numbers (Melding: TAK-0543).
 */
final class OrderReferences
{
    /**
     * `closed`: it holds no stock any more (shipped, cancelled, or taken over by a work order).
     *
     * @param  list<string>  $ids
     * @return array<string, array{number: string, customer: string, closed: bool}>
     */
    public function byIds(array $ids): array
    {
        $found = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (WebOrder::query()->select(['id', 'number', 'name', 'status'])->whereIn('id', $chunk)->get() as $order) {
                $found[$order->id] = ['number' => $order->number, 'customer' => $order->name, 'closed' => $order->status !== WebOrder::NEW];
            }
        }

        return $found;
    }

    /**
     * @param  list<string>  $numbers
     * @return array<string, string> id by number
     */
    public function idsByNumber(array $numbers): array
    {
        $ids = [];
        foreach ($numbers === [] ? [] : WebOrder::query()->select(['id', 'number'])->whereIn('number', $numbers)->get() as $order) {
            $ids[$order->number] = $order->id;
        }

        return $ids;
    }
}
