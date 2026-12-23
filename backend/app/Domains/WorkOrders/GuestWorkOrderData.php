<?php

namespace App\Domains\WorkOrders;

use App\Domains\Klanten\PersonData\GuestDataSource;
use App\Domains\Klanten\PersonData\PersonSheet;
use App\Domains\Webshop\GuestOrderData;
use Illuminate\Database\Eloquent\Builder;

/**
 * The work orders of a guest without customer card under the AVG (Melding: TAK-0422): a work order made from a guest order
 * copies the name, contact data and remark of that order. Found by the e-mail address on the work order or on its order;
 * exported and erased like those of a customer (WorkOrderPersonData). Registered before GuestOrderData, which erases the
 * e-mail address of the order.
 */
final class GuestWorkOrderData implements GuestDataSource
{
    public function __construct(private readonly GuestOrderData $orders) {}

    public function sheets(string $email): array
    {
        [$workOrders, $photos] = WorkOrderPersonData::rows($this->query($email));

        return [
            new PersonSheet('Gastwerkorders', WorkOrderPersonData::HEADER, $workOrders),
            new PersonSheet("Gastwerkorderfoto's", WorkOrderPersonData::PHOTO_HEADER, $photos),
        ];
    }

    public function blockers(string $email): array
    {
        return WorkOrderPersonData::unfinished($this->query($email));
    }

    public function anonymize(string $email): array
    {
        return WorkOrderPersonData::scrub($this->query($email));
    }

    /**
     * The work orders of the guest orders past the retention period (`Invoices\GuestRetention` anonymises them before those orders).
     *
     * @return Builder<WorkOrder>
     */
    public function retention(int $days): Builder
    {
        return $this->guests()->whereIn('web_order_id', $this->orders->retention($days)->select('id'));
    }

    /**
     * The work orders of this guest.
     *
     * @return Builder<WorkOrder>
     */
    public function query(string $email): Builder
    {
        return $this->guests()->where(fn (Builder $query): Builder => $query->whereRaw("lower(customer->>'email') = ?", [$email])
            ->orWhereIn('web_order_id', $this->orders->orders($email)->select('id')));
    }

    /**
     * @return Builder<WorkOrder>
     */
    private function guests(): Builder
    {
        return WorkOrder::query()->whereNull('customer_id');
    }
}
