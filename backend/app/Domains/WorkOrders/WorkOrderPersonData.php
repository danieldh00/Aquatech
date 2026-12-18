<?php

namespace App\Domains\WorkOrders;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\PersonData\CustomerRecordSource;
use App\Domains\Klanten\PersonData\PersonDataSource;
use App\Domains\Klanten\PersonData\PersonScrub;
use App\Domains\Klanten\PersonData\PersonSheet;
use Illuminate\Database\Eloquent\Builder;

/**
 * The work orders of a customer under the AVG (Melding: TAK-0188): exported, and on erasure the name, contact data,
 * work address, site notes, appointment reactions and the public link are erased and the photos (of the customer's
 * garden and house) are deleted. Hours, material and stock bookings stay. A work order that is not done or cancelled
 * blocks erasing: it still has to be carried out at that address.
 */
final class WorkOrderPersonData implements PersonDataSource
{
    private const int EXPORT_LIMIT = 2000;

    public function tables(): array
    {
        return ['work_orders', 'work_order_photos'];
    }

    public function sheets(Customer $customer): array
    {
        $rows = [];
        $numbers = [];
        foreach ($this->query($customer)->select(['id', 'number', 'status', 'planned_date', 'customer', 'customer_name', 'address', 'site_notes', 'sent_to'])
            ->orderBy('number')->limit(self::EXPORT_LIMIT)->get() as $workOrder) {
            $numbers[$workOrder->id] = $workOrder->number;
            $snapshot = $workOrder->customer;
            $rows[] = [
                $workOrder->number, WorkOrder::STATUSES[$workOrder->status] ?? $workOrder->status, $workOrder->planned_date?->toDateString(),
                $workOrder->customer_name, $snapshot['email'] ?? null, $snapshot['phone'] ?? null, $workOrder->address,
                $workOrder->site_notes, $workOrder->sent_to,
            ];
        }
        $photos = [];
        foreach (WorkOrderPhoto::query()->whereIn('work_order_id', array_keys($numbers))->orderBy('created_at')->limit(self::EXPORT_LIMIT)
            ->get(['id', 'work_order_id', 'caption', 'kind', 'taken_at', 'created_at']) as $photo) {
            $photos[] = [$numbers[$photo->work_order_id] ?? '', $photo->caption, $photo->kind, $photo->taken_at?->toIso8601String(), $photo->created_at?->toIso8601String()];
        }

        return [
            new PersonSheet('Werkorders', ['Nummer', 'Status', 'Gepland op', 'Naam', 'E-mailadres', 'Telefoon', 'Werkadres', 'Notities locatie', 'Verzonden aan'], $rows),
            new PersonSheet("Werkorderfoto's", ['Werkorder', 'Bijschrift', 'Soort', 'Gemaakt op', 'Toegevoegd op'], $photos),
        ];
    }

    public function blockers(Customer $customer): array
    {
        $numbers = PersonScrub::strings($this->query($customer)->whereNull('deleted_at')->whereIn('status', WorkOrder::OPEN_STATUSES)->orderBy('number')->pluck('number')->all());

        return $numbers === [] ? [] : ['Werkorder nog niet gereed of geannuleerd: '.implode(', ', $numbers)];
    }

    public function retainedDebtorIds(Customer $customer): array
    {
        return [];
    }

    public function anonymize(Customer $customer): array
    {
        $photos = PersonScrub::count(WorkOrderPhoto::query()->whereIn('work_order_id', $this->query($customer)->select('id'))->delete());
        $count = 0;
        foreach ($this->query($customer)->select(['id', 'customer'])->get() as $workOrder) {
            $workOrder->forceFill([
                'customer' => PersonScrub::customer($workOrder->customer),
                'customer_name' => CustomerRecordSource::ANONYMOUS_NAME,
                'address' => '', 'site_notes' => '', 'sent_to' => null, 'appointment' => [],
                'share_hash' => null, 'share_token' => null,
            ])->save();
            $count++;
        }

        return ['work_orders' => $count, 'work_order_photos' => $photos];
    }

    /**
     * Every work order of the customer, also archived and deleted ones.
     *
     * @return Builder<WorkOrder>
     */
    private function query(Customer $customer): Builder
    {
        return WorkOrder::query()->where('customer_id', $customer->id);
    }
}
