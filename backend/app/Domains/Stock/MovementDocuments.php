<?php

namespace App\Domains\Stock;

use App\Domains\Purchasing\PurchaseOrders;
use App\Domains\StockCounts\StockCounts;
use App\Domains\Webshop\Orders\OrderReferences;
use App\Domains\Webshop\Returns\Returns;
use App\Domains\WorkOrders\WorkOrderReferences;

/**
 * The document behind a stock movement (purchase order, order, work order, count, return or invoice), read from its source,
 * so the log can link to it (Melding: TAK-0543). A document that no longer exists gives no link; an invoice
 * that booked stock is final and always exists.
 *
 * @phpstan-type Document array{type: 'purchase_order'|'order'|'work_order'|'stock_count'|'return'|'invoice', id: string, number: string|null}
 */
final class MovementDocuments
{
    /** Sources with the number of the document behind the colon. */
    private const array BY_NUMBER = [
        'inkoop' => 'purchase_order',
        'webshop' => 'order', 'offerte-order' => 'order', 'bestelling' => 'order',
        'telling' => 'stock_count',
        'retour' => 'return',
    ];

    public function __construct(
        private readonly PurchaseOrders $purchaseOrders,
        private readonly OrderReferences $orders,
        private readonly WorkOrderReferences $workOrders,
        private readonly StockCounts $counts,
        private readonly Returns $returns,
    ) {}

    /**
     * One query per kind of document that occurs.
     *
     * @param  list<StockMovement>  $movements
     * @return array<string, Document> by movement id
     */
    public function of(array $movements): array
    {
        $numbers = [];
        $workOrderIds = [];
        foreach ($movements as $movement) {
            if ($movement->work_order_id !== null) {
                $workOrderIds[$movement->work_order_id] = $movement->work_order_id;

                continue;
            }
            [$kind, $number] = self::parts($movement);
            if (isset(self::BY_NUMBER[$kind])) {
                $numbers[self::BY_NUMBER[$kind]][$number] = $number;
            }
        }
        $workOrders = $this->workOrders->byIds(array_values($workOrderIds));
        $ids = [];
        foreach ($numbers as $type => $wanted) {
            $wanted = array_map(strval(...), array_values($wanted));
            $ids[$type] = match ($type) {
                'purchase_order' => $this->purchaseOrders->idsByNumber($wanted),
                'order' => $this->orders->idsByNumber($wanted),
                'stock_count' => $this->counts->idsByNumber($wanted),
                'return' => $this->returns->idsByNumber($wanted),
            };
        }

        $documents = [];
        foreach ($movements as $movement) {
            if ($movement->work_order_id !== null) {
                if (isset($workOrders[$movement->work_order_id])) {
                    $documents[$movement->id] = ['type' => 'work_order', 'id' => $movement->work_order_id, 'number' => $workOrders[$movement->work_order_id]['number']];
                }

                continue;
            }
            [$kind, $number] = self::parts($movement);
            $type = self::BY_NUMBER[$kind] ?? null;
            if ($type !== null && isset($ids[$type][$number])) {
                $documents[$movement->id] = ['type' => $type, 'id' => $ids[$type][$number], 'number' => $number];
            } elseif ($kind === 'factuur' && preg_match('/^[0-9a-f-]{36}/', $number, $id) === 1) {
                $documents[$movement->id] = ['type' => 'invoice', 'id' => $id[0], 'number' => null];
            }
        }

        return $documents;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function parts(StockMovement $movement): array
    {
        $parts = explode(':', $movement->source, 2);

        return [$parts[0], $parts[1] ?? ''];
    }
}
