<?php

namespace App\Domains\Purchasing;

use Throwable;

/**
 * What follows on a booked receipt: the orders that wait for the goods get them first (Melding: TAK-0543). The receipt is
 * already committed, so a problem here is reported and never makes a receipt look failed.
 */
final class ReceiptTurns
{
    public function __construct(private readonly WaitingOrders $waiting) {}

    /**
     * @param  list<array{line_id: string, quantity: string}>|null  $entries  what was received per line; null = the whole order
     * @return list<array{id: string, number: string}> the orders that can go now
     */
    public function after(PurchaseOrder $order, ?array $entries = null): array
    {
        try {
            $given = $entries === null ? null : array_column($entries, 'quantity', 'line_id');
            $units = [];
            foreach (PurchaseOrderLine::query()->where('order_id', $order->id)->get() as $line) {
                $received = $given === null ? $line->receivedUnits() : Quantity::toUnits($given[$line->id] ?? '0');
                if ($received > 0) {
                    $units[$line->article_id] = ($units[$line->article_id] ?? 0) + $received;
                }
            }

            return $units === [] ? [] : $this->waiting->serve(array_map(Quantity::format(...), $units), $order->web_order_id);
        } catch (Throwable $error) {
            report($error);

            return [];
        }
    }
}
