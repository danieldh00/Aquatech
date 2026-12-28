<?php

namespace App\Domains\Stock;

use App\Domains\Webshop\Orders\OrderReferences;
use App\Domains\WorkOrders\WorkOrderReferences;
use App\Models\User;

/**
 * Number and customer of the work orders and orders that hold stock (Melding: TAK-0543). The customer is there only for
 * whoever may read work orders or orders.
 *
 * @phpstan-type Owner array{number: string, customer: string|null}
 */
final class ReservationOwners
{
    public function __construct(private readonly WorkOrderReferences $workOrders, private readonly OrderReferences $orders) {}

    /**
     * @param  list<string|null>  $workOrderIds
     * @param  list<string|null>  $orderIds
     * @return array<string, Owner> by id
     */
    public function of(array $workOrderIds, array $orderIds, ?User $user): array
    {
        $owners = [];
        foreach ([[$this->workOrders, $workOrderIds, 'werkorders.inzien'], [$this->orders, $orderIds, 'verkooporders.inzien']] as [$references, $ids, $right]) {
            foreach ($references->byIds(array_values(array_unique(array_filter($ids, is_string(...))))) as $id => $owner) {
                $owners[$id] = ['number' => $owner['number'], 'customer' => $user?->hasRight($right) === true ? $owner['customer'] : null];
            }
        }

        return $owners;
    }
}
