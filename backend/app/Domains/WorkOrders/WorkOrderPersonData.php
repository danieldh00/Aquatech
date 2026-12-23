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
 * garden and house) are deleted. The free text of the work order (title, instructions, internal note, delivery notes and
 * who signed, and the notes at posts, steps, hours and material) names the customer too, so it goes as well (Melding: TAK-0394).
 * Steps, hours, material and stock bookings themselves stay. A work order that is not done or cancelled blocks erasing: it
 * still has to be carried out at that address.
 */
final class WorkOrderPersonData implements PersonDataSource
{
    private const int EXPORT_LIMIT = 2000;

    /** The free text in the lists of the document, per list. */
    private const array NOTE_FIELDS = ['posts' => ['note', 'situation_text', 'reason'], 'steps' => ['details'], 'materials' => ['note']];

    public function tables(): array
    {
        return ['work_orders', 'work_order_photos'];
    }

    public function sheets(Customer $customer): array
    {
        $rows = [];
        $numbers = [];
        $logged = [];
        foreach ([WorkOrderHour::query(), WorkOrderMaterial::query()] as $log) {
            foreach ($log->whereIn('work_order_id', $this->query($customer)->select('id'))->where('note', '!=', '')->orderBy('created_at')->limit(self::EXPORT_LIMIT)->get(['id', 'work_order_id', 'note']) as $entry) {
                $logged[$entry->work_order_id][] = $entry->note;
            }
        }
        foreach ($this->query($customer)->select(['id', 'number', 'status', 'planned_date', 'customer', 'customer_name', 'address', 'site_notes', 'sent_to', 'title', 'instructions', 'internal_note', 'data'])
            ->orderBy('number')->limit(self::EXPORT_LIMIT)->get() as $workOrder) {
            $numbers[$workOrder->id] = $workOrder->number;
            $snapshot = $workOrder->customer;
            $report = self::report($workOrder->data);
            $rows[] = [
                $workOrder->number, WorkOrder::STATUSES[$workOrder->status] ?? $workOrder->status, $workOrder->planned_date?->toDateString(),
                $workOrder->customer_name, $snapshot['email'] ?? null, $snapshot['phone'] ?? null, $workOrder->address,
                $workOrder->site_notes, $workOrder->sent_to, $workOrder->title, $workOrder->instructions, $workOrder->internal_note,
                $report['notes'] ?? null, $report['signed_by'] ?? null, implode("\n", [...self::notes($workOrder->data), ...$logged[$workOrder->id] ?? []]),
            ];
        }
        $photos = [];
        foreach (WorkOrderPhoto::query()->whereIn('work_order_id', array_keys($numbers))->orderBy('created_at')->limit(self::EXPORT_LIMIT)
            ->get(['id', 'work_order_id', 'caption', 'kind', 'taken_at', 'created_at']) as $photo) {
            $photos[] = [$numbers[$photo->work_order_id] ?? '', $photo->caption, $photo->kind, $photo->taken_at?->toIso8601String(), $photo->created_at?->toIso8601String()];
        }

        return [
            new PersonSheet('Werkorders', ['Nummer', 'Status', 'Gepland op', 'Naam', 'E-mailadres', 'Telefoon', 'Werkadres', 'Notities locatie', 'Verzonden aan', 'Titel', 'Instructies', 'Interne notitie', 'Opmerkingen bij oplevering', 'Voor gezien', 'Notities bij werk en materiaal'], $rows),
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
        foreach ([WorkOrderHour::query(), WorkOrderMaterial::query()] as $log) {
            $log->whereIn('work_order_id', $this->query($customer)->select('id'))->where('note', '!=', '')->update(['note' => '']);
        }
        $count = 0;
        foreach ($this->query($customer)->select(['id', 'customer', 'data'])->get() as $workOrder) {
            $data = $workOrder->data;
            if (isset($data['report'])) {
                $data['report'] = [...self::report($data), 'notes' => '', 'signed_by' => ''];
            }
            foreach (self::NOTE_FIELDS as $list => $fields) {
                if (is_array($data[$list] ?? null)) {
                    $data[$list] = array_map(static fn (mixed $item): mixed => is_array($item) ? [...$item, ...array_fill_keys($fields, '')] : $item, $data[$list]);
                }
            }
            $workOrder->forceFill([
                'customer' => PersonScrub::customer($workOrder->customer),
                'customer_name' => CustomerRecordSource::ANONYMOUS_NAME,
                'address' => '', 'site_notes' => '', 'sent_to' => null,
                'title' => 'Werkorder ('.mb_strtolower(CustomerRecordSource::ANONYMOUS_NAME).')', 'plan_title' => null, 'instructions' => '', 'internal_note' => '', 'data' => $data, 'appointment' => [],
                'share_hash' => null, 'share_token' => null,
            ])->save();
            $count++;
        }

        return ['work_orders' => $count, 'work_order_photos' => $photos];
    }

    /**
     * The free text at posts, steps and planned material.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private static function notes(array $data): array
    {
        $notes = [];
        foreach (self::NOTE_FIELDS as $list => $fields) {
            foreach (is_array($data[$list] ?? null) ? $data[$list] : [] as $item) {
                foreach ($fields as $field) {
                    if (is_array($item) && is_string($item[$field] ?? null) && $item[$field] !== '') {
                        $notes[] = $item[$field];
                    }
                }
            }
        }

        return $notes;
    }

    /**
     * The delivery report in the document of a work order.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, scalar|null>
     */
    private static function report(array $data): array
    {
        $report = [];
        foreach (is_array($data['report'] ?? null) ? $data['report'] : [] as $key => $value) {
            if (is_scalar($value) || $value === null) {
                $report[(string) $key] = $value;
            }
        }

        return $report;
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
