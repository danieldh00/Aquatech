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
    public const array HEADER = ['Nummer', 'Status', 'Gepland op', 'Naam', 'E-mailadres', 'Telefoon', 'Werkadres', 'Notities locatie', 'Interne notitie', 'Verzonden aan', 'Titel', 'Instructies', 'Opmerkingen bij oplevering', 'Voor gezien', 'Notities bij werk en materiaal'];

    public const array PHOTO_HEADER = ['Werkorder', 'Bijschrift', 'Soort', 'Gemaakt op', 'Toegevoegd op'];

    private const int EXPORT_LIMIT = 2000;

    /** The free text in the lists of the document, per list. */
    private const array NOTE_FIELDS = ['posts' => ['note', 'situation_text', 'reason'], 'steps' => ['details'], 'materials' => ['note']];

    public function tables(): array
    {
        return ['work_orders', 'work_order_photos'];
    }

    public function sheets(Customer $customer): array
    {
        [$workOrders, $photos] = self::rows($this->query($customer));

        return [
            new PersonSheet('Werkorders', self::HEADER, $workOrders),
            new PersonSheet("Werkorderfoto's", self::PHOTO_HEADER, $photos),
        ];
    }

    /**
     * The rows of the access export: the work orders and their photos.
     *
     * @param  Builder<WorkOrder>  $workOrders
     * @return array{0: list<list<string|null>>, 1: list<list<string|null>>}
     */
    public static function rows(Builder $workOrders): array
    {
        $rows = [];
        $numbers = [];
        $found = $workOrders->select(['id', 'number', 'status', 'planned_date', 'customer', 'customer_name', 'address', 'site_notes', 'internal_note', 'sent_to', 'title', 'instructions', 'data'])
            ->orderBy('number')->limit(self::EXPORT_LIMIT)->get();
        $logged = [];
        foreach ([WorkOrderHour::query(), WorkOrderMaterial::query()] as $log) {
            foreach ($log->whereIn('work_order_id', $found->modelKeys())->where('note', '!=', '')->orderBy('created_at')->limit(self::EXPORT_LIMIT)->get(['id', 'work_order_id', 'note']) as $entry) {
                $logged[$entry->work_order_id][] = $entry->note;
            }
        }
        foreach ($found as $workOrder) {
            $numbers[$workOrder->id] = $workOrder->number;
            $snapshot = $workOrder->customer;
            $report = self::report($workOrder->data);
            $rows[] = [
                $workOrder->number, WorkOrder::STATUSES[$workOrder->status] ?? $workOrder->status, $workOrder->planned_date?->toDateString(),
                $workOrder->customer_name, $snapshot['email'] ?? null, $snapshot['phone'] ?? null, $workOrder->address,
                $workOrder->site_notes, $workOrder->internal_note, $workOrder->sent_to, $workOrder->title, $workOrder->instructions,
                self::filled($report['notes'] ?? null), self::filled($report['signed_by'] ?? null), implode("\n", [...self::notes($workOrder->data), ...$logged[$workOrder->id] ?? []]),
            ];
        }
        $photos = [];
        foreach (WorkOrderPhoto::query()->whereIn('work_order_id', array_keys($numbers))->orderBy('created_at')->limit(self::EXPORT_LIMIT)
            ->get(['id', 'work_order_id', 'caption', 'kind', 'taken_at', 'created_at']) as $photo) {
            $photos[] = [$numbers[$photo->work_order_id] ?? '', $photo->caption, $photo->kind, $photo->taken_at?->toIso8601String(), $photo->created_at?->toIso8601String()];
        }

        return [$rows, $photos];
    }

    public function blockers(Customer $customer): array
    {
        return self::unfinished($this->query($customer));
    }

    /**
     * Why these work orders cannot be erased yet: one that is not done still has to be carried out at that address.
     *
     * @param  Builder<WorkOrder>  $workOrders
     * @return list<string>
     */
    public static function unfinished(Builder $workOrders): array
    {
        $numbers = PersonScrub::strings($workOrders->whereNull('deleted_at')->whereIn('status', WorkOrder::OPEN_STATUSES)->orderBy('number')->pluck('number')->all());

        return $numbers === [] ? [] : ['Werkorder nog niet gereed of geannuleerd: '.implode(', ', $numbers)];
    }

    public function retainedDebtorIds(Customer $customer): array
    {
        return [];
    }

    public function anonymize(Customer $customer): array
    {
        return self::scrub($this->query($customer));
    }

    /**
     * Erases the person from these work orders and deletes their photos. The free text goes too:
     * it names the person, and the internal note can hold the remark of a sales order.
     *
     * @param  Builder<WorkOrder>  $workOrders
     * @return array{work_orders: int, work_order_photos: int}
     */
    public static function scrub(Builder $workOrders): array
    {
        $rows = $workOrders->select(['id', 'customer', 'data'])->lockForUpdate()->get();
        $photos = PersonScrub::count(WorkOrderPhoto::query()->whereIn('work_order_id', $rows->modelKeys())->delete());
        foreach ([WorkOrderHour::query(), WorkOrderMaterial::query()] as $log) {
            $log->whereIn('work_order_id', $rows->modelKeys())->where('note', '!=', '')->update(['note' => '']);
        }
        foreach ($rows as $workOrder) {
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
                'address' => '', 'site_notes' => '', 'internal_note' => '', 'sent_to' => null, 'appointment' => [],
                'title' => 'Werkorder ('.mb_strtolower(CustomerRecordSource::ANONYMOUS_NAME).')', 'plan_title' => null, 'instructions' => '',
                'share_hash' => null, 'share_token' => null, 'data' => $data,
            ])->save();
        }

        return ['work_orders' => $rows->count(), 'work_order_photos' => $photos];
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

    /** A value of the delivery report as an export cell. */
    private static function filled(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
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
