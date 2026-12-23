<?php

namespace App\Domains\Locations;

use App\Domains\Klanten\Customer;
use App\Domains\Quotes\Quote;
use App\Domains\ServiceRequests\ServiceRequest;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderData;
use App\Domains\WorkOrders\WorkOrderMaterial;
use App\Domains\WorkOrders\WorkOrderPhotos;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Installatiedossier per locatie (ADR 0101): everything of one address together. The work orders (installations) with
 * delivery report, design, zones and photos, the meldingen, the quotes and the placed and used material.
 *
 * There is no table: a location is the address of the work orders and meldingen, made comparable with keyOf() (same
 * normalisation and hash as the old app, so `?locatie=l-…` links keep working). Staff see every location of the
 * tenant; a customer only their own work orders and meldingen, without prices, used material, hours, internal notes or
 * internal photos.
 */
final class Locations
{
    /** Meldingen that still need attention. */
    private const array OPEN_REQUESTS = ['nieuw', 'in_behandeling', 'ingepland'];

    public function __construct(private readonly WorkOrderPhotos $photos) {}

    /** The key of an address: `l-` and 16 hex characters of SHA-256 over the normalised address; null without address. */
    public static function keyOf(?string $address): ?string
    {
        $normalized = mb_strtolower((string) $address);
        $normalized = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $normalized);
        $normalized = (string) preg_replace('/\b(\d{4}) ([a-z]{2})\b/u', '$1$2', $normalized);
        $normalized = trim((string) preg_replace('/\b(\d+) ([a-z])\b/u', '$1$2', $normalized));

        return $normalized === '' ? null : 'l-'.substr(hash('sha256', $normalized), 0, 16);
    }

    /** Whether a text has the shape of a location key. */
    public static function isKey(string $key): bool
    {
        return preg_match('/^l-[0-9a-f]{16}$/', $key) === 1;
    }

    /**
     * Every location of the tenant: one line per address, last active first.
     *
     * @return list<array{key: string, address: string, customers: list<string>, installations: int, completed: int, photos: int, requests: int, open_requests: int, last_completed_on: string, last_activity: string}>
     */
    public function list(): array
    {
        // Only the completion date from `data`, read in SQL: the overview never loads the whole jsonb.
        $workOrders = $this->workOrderQuery()->select(['id', 'status', 'customer_name', 'address', 'updated_at'])
            ->selectRaw("data #>> '{report,completed_on}' as report_completed_on")->get();
        $requests = ServiceRequest::query()->where('status', '<>', 'ingetrokken')
            ->get(['id', 'address', 'status', 'customer_name', 'installation_id', 'work_order_id', 'updated_at']);
        $photoCounts = $this->photos->counts(array_values(array_map(static fn (WorkOrder $workOrder): string => $workOrder->id, $workOrders->all())));

        $byKey = [];
        $keyOfWorkOrder = [];
        foreach ($workOrders as $workOrder) {
            $key = self::keyOf($workOrder->address);
            if ($key === null) {
                continue;
            }
            $keyOfWorkOrder[$workOrder->id] = $key;
            $location = $byKey[$key] ?? self::emptyLocation($key, $workOrder->address);
            $location = self::withCustomer($location, $workOrder->customer_name);
            $location['installations']++;
            if ($workOrder->status === WorkOrder::DONE) {
                $location['completed']++;
            }
            $location['photos'] += $photoCounts[$workOrder->id] ?? 0;
            $reported = $workOrder->getAttribute('report_completed_on');
            $done = self::doneOn(is_string($reported) ? $reported : '', $workOrder);
            if ($done > $location['last_completed_on']) {
                $location['last_completed_on'] = $done;
            }
            $activity = $workOrder->updated_at?->toIso8601String() ?? '';
            if ($activity > $location['last_activity']) {
                $location['last_activity'] = $activity;
                $location['address'] = $workOrder->address;
            }
            $byKey[$key] = $location;
        }
        foreach ($requests as $request) {
            $key = self::requestKey($request, $keyOfWorkOrder);
            if ($key === null) {
                continue;
            }
            $location = self::withCustomer($byKey[$key] ?? self::emptyLocation($key, $request->address), $request->customer_name);
            $location['requests']++;
            if (in_array($request->status, self::OPEN_REQUESTS, true)) {
                $location['open_requests']++;
            }
            $activity = $request->updated_at?->toIso8601String() ?? '';
            if ($activity > $location['last_activity']) {
                $location['last_activity'] = $activity;
            }
            $byKey[$key] = $location;
        }
        $items = array_values($byKey);
        usort($items, static fn (array $left, array $right): int => strcmp($right['last_activity'], $left['last_activity']));

        return $items;
    }

    /**
     * One dossier. With a customer only what that customer may see; withQuotes = the quotes with their total (staff
     * with the right `offertes`). Null when nothing is at this location.
     *
     * @return array<string, mixed>|null
     */
    public function get(string $key, ?Customer $customer = null, bool $withQuotes = true): ?array
    {
        if (! self::isKey($key)) {
            return null;
        }
        $forCustomer = $customer !== null;
        $query = $this->workOrderQuery();
        if ($customer !== null) {
            $query->where('customer_id', $customer->id);
        }
        $candidates = $query->get(['id', 'address']);
        $keyOfWorkOrder = [];
        foreach ($candidates as $candidate) {
            $keyOfWorkOrder[$candidate->id] = self::keyOf($candidate->address);
        }
        $workOrderIds = array_keys(array_filter($keyOfWorkOrder, static fn (?string $candidate): bool => $candidate === $key));

        $requestQuery = ServiceRequest::query();
        $customer !== null ? $requestQuery->where('customer_id', $customer->id) : $requestQuery->where('status', '<>', 'ingetrokken');
        $requestRows = $requestQuery->orderByDesc('created_at')
            ->get(['id', 'number', 'kind', 'urgent', 'subject', 'address', 'status', 'customer_name', 'installation_id', 'work_order_id', 'created_at']);
        $requestRows = $requestRows->filter(static fn (ServiceRequest $request): bool => self::requestKey($request, $keyOfWorkOrder) === $key)->values();
        if ($workOrderIds === [] && $requestRows->isEmpty()) {
            return null;
        }

        $workOrders = $workOrderIds === [] ? [] : array_values(WorkOrder::query()->whereIn('id', $workOrderIds)->get(WorkOrder::COLUMNS)->all());
        $sortDate = static fn (WorkOrder $workOrder): string => self::completedOn($workOrder)
            ?: ($workOrder->planned_date?->toDateString() ?? ($workOrder->created_at?->toIso8601String() ?? ''));
        usort($workOrders, static fn (WorkOrder $left, WorkOrder $right): int => strcmp($sortDate($right), $sortDate($left)));
        $photoLists = $this->photos->listMany($workOrderIds, $forCustomer);
        $assigneeIds = array_values(array_filter(array_map(static fn (WorkOrder $workOrder): ?string => $workOrder->assignee_id, $workOrders), is_string(...)));
        $assignees = $forCustomer || $assigneeIds === [] ? [] : User::query()->whereIn('id', $assigneeIds)->pluck('name', 'id')->all();

        $installations = array_map(fn (WorkOrder $workOrder): array => $this->installation($workOrder, $photoLists[$workOrder->id] ?? [], $forCustomer, $assignees), $workOrders);
        $requests = $requestRows->map(static fn (ServiceRequest $request): array => [
            'id' => $request->id, 'number' => $request->number, 'kind' => $request->kind, 'kind_label' => ServiceRequest::KINDS[$request->kind] ?? $request->kind,
            'urgent' => $request->urgent, 'subject' => $request->subject, 'status' => $request->status,
            'status_label' => ServiceRequest::STATUSES[$request->status] ?? $request->status, 'work_order_id' => $request->work_order_id,
            'created_at' => $request->created_at?->toIso8601String(),
        ])->all();

        $quoteIds = array_values(array_unique(array_filter(array_map(static fn (WorkOrder $workOrder): ?string => $workOrder->quote_id, $workOrders), is_string(...))));
        $quotes = [];
        if ($withQuotes && $quoteIds !== []) {
            $quoteQuery = Quote::query()->whereIn('id', $quoteIds)->whereNull('deleted_at')->orderByDesc('quote_date');
            if ($customer !== null) {
                $quoteQuery->where('customer_id', $customer->id)->where('status', '<>', Quote::DRAFT);
            }
            $quotes = $quoteQuery->get(['id', 'number', 'status', 'title', 'quote_date', 'total_cents'])->map(static fn (Quote $quote): array => [
                'id' => $quote->id, 'number' => $quote->number, 'status' => $quote->status, 'title' => $quote->title, 'quote_date' => $quote->quote_date->toDateString(),
                ...($forCustomer ? [] : ['total_cents' => $quote->total_cents]),
            ])->values()->all();
        }

        $latest = null;
        foreach ($workOrders as $workOrder) {
            if ($latest === null || ($workOrder->updated_at?->toIso8601String() ?? '') > ($latest->updated_at?->toIso8601String() ?? '')) {
                $latest = $workOrder;
            }
        }
        $first = $requestRows->first();
        $dossier = [
            'key' => $key,
            'address' => $latest !== null ? $latest->address : ($first instanceof ServiceRequest ? $first->address : ''),
            'installations' => $installations,
            'plans' => self::plans($workOrders),
            'quotes' => $quotes,
            'requests' => $requests,
            'materials' => $this->materials($workOrders, ! $forCustomer, $forCustomer),
        ];
        if (! $forCustomer) {
            $customers = [];
            $named = array_map(static fn (WorkOrder $workOrder): array => [$workOrder->customer_name, $workOrder->customer_id], $workOrders);
            foreach ($requestRows as $request) {
                $named[] = [$request->customer_name, null];
            }
            foreach ($named as [$name, $customerId]) {
                if ($name !== '' && ! in_array($name, array_column($customers, 'name'), true)) {
                    $customers[] = ['name' => $name, 'customer_id' => $customerId];
                }
            }
            $dossier['customers'] = $customers;
        }

        return $dossier;
    }

    /**
     * @return Builder<WorkOrder>
     */
    private function workOrderQuery(): Builder
    {
        return WorkOrder::query()->whereNull('deleted_at')->where('status', '<>', WorkOrder::CANCELLED);
    }

    /**
     * One installation as a dossier shows it. For a customer only the delivery report, design, zones and shared photos.
     *
     * @param  list<array<string, mixed>>  $photos
     * @param  array<array-key, mixed>  $assignees
     * @return array<string, mixed>
     */
    private function installation(WorkOrder $workOrder, array $photos, bool $forCustomer, array $assignees): array
    {
        $data = $workOrder->data;
        $report = is_array($data['report'] ?? null) ? $data['report'] : [];
        $steps = is_array($data['steps'] ?? null) ? $data['steps'] : [];
        $zones = is_array($data['zones'] ?? null) ? $data['zones'] : [];
        $assignee = $workOrder->assignee_id === null ? '' : $assignees[$workOrder->assignee_id] ?? '';
        $item = [
            'id' => $workOrder->id, 'number' => $workOrder->number, 'status' => $workOrder->status,
            'status_label' => WorkOrder::STATUSES[$workOrder->status] ?? $workOrder->status, 'title' => $workOrder->title, 'address' => $workOrder->address,
            'planned_date' => $workOrder->planned_date?->toDateString(), 'completed_on' => self::completedOn($workOrder),
            'quote_id' => $workOrder->quote_id, 'quote_number' => $workOrder->quote_number ?? '', 'plan_title' => $workOrder->plan_title ?? '',
            'installer' => $workOrder->crew ?? '',
            'report' => [
                'notes' => is_string($report['notes'] ?? null) ? $report['notes'] : '',
                'completed_on' => is_string($report['completed_on'] ?? null) ? $report['completed_on'] : '',
                'signed_by' => is_string($report['signed_by'] ?? null) ? $report['signed_by'] : '',
            ],
            'design' => $forCustomer ? self::designOf($data['design'] ?? null) : (is_array($data['design'] ?? null) ? $data['design'] : null),
            'zones' => array_values(array_map(static fn (mixed $zone): array => [
                'name' => is_array($zone) && is_string($zone['name'] ?? null) ? $zone['name'] : '',
                'kind' => is_array($zone) && is_string($zone['kind'] ?? null) ? $zone['kind'] : '',
                'parts' => is_array($zone) && is_string($zone['parts'] ?? null) ? $zone['parts'] : '',
                ...($forCustomer ? [] : [
                    'flow_lph' => is_array($zone) && is_numeric($zone['flow_lph'] ?? null) ? (int) $zone['flow_lph'] : 0,
                    'pipe_m' => is_array($zone) && is_numeric($zone['pipe_m'] ?? null) ? (float) $zone['pipe_m'] : 0.0,
                    'pressure_bar' => is_array($zone) && is_numeric($zone['pressure_bar'] ?? null) ? (float) $zone['pressure_bar'] : 0.0,
                    'ok' => ! is_array($zone) || ($zone['ok'] ?? true) !== false,
                ]),
            ], $zones)),
            'photos' => $photos,
        ];
        if (! $forCustomer) {
            $item['assignee_name'] = is_string($assignee) ? $assignee : '';
            $item['plan_id'] = $workOrder->plan_id;
            $item['materials'] = $this->materials([$workOrder], false);
            $item['steps'] = [
                'total' => count($steps),
                'done' => count(array_filter($steps, static fn (mixed $step): bool => is_array($step) && ($step['done'] ?? false) === true)),
            ];
        }

        return $item;
    }

    /**
     * Placed material (from the work orders) and, for staff, used material (work log) per article, in hundredths. A
     * customer never sees what stands behind an installation post.
     *
     * @param  list<WorkOrder>  $workOrders
     * @return list<array{code: string, description: string, unit: string, placed_hundredths: int, used_hundredths?: int}>
     */
    private function materials(array $workOrders, bool $withUsage, bool $forCustomer = false): array
    {
        $lines = self::noLines();
        $add = static function (string $code, string $description, string $unit, int $quantity, bool $used) use (&$lines): void {
            $key = $code !== '' ? 'code:'.$code : 'omschrijving:'.mb_strtolower(trim($description));
            $line = $lines[$key] ?? ['code' => $code, 'description' => $description, 'unit' => $unit, 'placed_hundredths' => 0, 'used_hundredths' => 0];
            if ($line['unit'] === '' && $unit !== '') {
                $line['unit'] = $unit;
            }
            if ($used) {
                $line['used_hundredths'] += $quantity;
            } else {
                $line['placed_hundredths'] += $quantity;
            }
            $lines[$key] = $line;
        };
        $text = static fn (mixed $value): string => is_string($value) ? $value : '';
        foreach ($workOrders as $workOrder) {
            $materials = $workOrder->data['materials'] ?? null;
            foreach (is_array($materials) ? $materials : [] as $material) {
                $quantity = is_array($material) && is_int($material['quantity_hundredths'] ?? null) ? $material['quantity_hundredths'] : 0;
                if (is_array($material) && $quantity > 0 && (! $forCustomer || WorkOrderData::customerSees($material))) {
                    $add($text($material['code'] ?? null), $text($material['description'] ?? null), $text($material['unit'] ?? null), $quantity, false);
                }
            }
        }
        $ids = array_map(static fn (WorkOrder $workOrder): string => $workOrder->id, $workOrders);
        if ($withUsage && $ids !== []) {
            $usage = WorkOrderMaterial::query()->whereIn('work_order_id', $ids)
                ->selectRaw('code, description, unit, sum(quantity_hundredths) as quantity')->groupBy('code', 'description', 'unit')->get();
            foreach ($usage as $row) {
                $quantity = $row->getAttribute('quantity');
                $add($text($row->getAttribute('code')), $text($row->getAttribute('description')), $text($row->getAttribute('unit')), is_numeric($quantity) ? (int) $quantity : 0, true);
            }
        }
        $result = array_values($lines);
        usort($result, static fn (array $left, array $right): int => strcoll($left['description'], $right['description']));

        return $withUsage ? $result : array_map(static fn (array $line): array => [
            'code' => $line['code'], 'description' => $line['description'], 'unit' => $line['unit'], 'placed_hundredths' => $line['placed_hundredths'],
        ], $result);
    }

    /**
     * An empty map of material lines, typed for the analysis.
     *
     * @return array<string, array{code: string, description: string, unit: string, placed_hundredths: int, used_hundredths: int}>
     */
    private static function noLines(): array
    {
        return [];
    }

    /**
     * The plans the installations came from (title and the work order number).
     *
     * @param  list<WorkOrder>  $workOrders
     * @return list<array{title: string, work_order_number: string}>
     */
    private static function plans(array $workOrders): array
    {
        $plans = [];
        foreach ($workOrders as $workOrder) {
            if ($workOrder->plan_id !== null && ! isset($plans[$workOrder->plan_id])) {
                $plans[$workOrder->plan_id] = ['title' => ($workOrder->plan_title ?? '') !== '' ? (string) $workOrder->plan_title : 'Beregeningsplan', 'work_order_number' => $workOrder->number];
            }
        }

        return array_values($plans);
    }

    /** The delivery date: from the report, else the last change of a finished work order; empty when not done. */
    private static function completedOn(WorkOrder $workOrder): string
    {
        $data = $workOrder->data;
        $report = is_array($data['report'] ?? null) ? $data['report'] : [];

        return self::doneOn(is_string($report['completed_on'] ?? null) ? $report['completed_on'] : '', $workOrder);
    }

    /** The reported completion date, else the last change of a finished work order, else empty. */
    private static function doneOn(string $reported, WorkOrder $workOrder): string
    {
        if ($reported !== '') {
            return $reported;
        }

        return $workOrder->status === WorkOrder::DONE ? ($workOrder->updated_at?->setTimezone('Europe/Amsterdam')->toDateString() ?? '') : '';
    }

    /**
     * The location of a melding: its own address, else that of the linked installation or work order.
     *
     * @param  array<string, string|null>  $keyOfWorkOrder
     */
    private static function requestKey(ServiceRequest $request, array $keyOfWorkOrder): ?string
    {
        return self::keyOf($request->address)
            ?? ($request->installation_id !== null ? $keyOfWorkOrder[$request->installation_id] ?? null : null)
            ?? ($request->work_order_id !== null ? $keyOfWorkOrder[$request->work_order_id] ?? null : null);
    }

    /**
     * @return array{key: string, address: string, customers: list<string>, installations: int, completed: int, photos: int, requests: int, open_requests: int, last_completed_on: string, last_activity: string}
     */
    private static function emptyLocation(string $key, string $address): array
    {
        return ['key' => $key, 'address' => $address, 'customers' => [], 'installations' => 0, 'completed' => 0, 'photos' => 0, 'requests' => 0, 'open_requests' => 0, 'last_completed_on' => '', 'last_activity' => ''];
    }

    /**
     * @param  array{key: string, address: string, customers: list<string>, installations: int, completed: int, photos: int, requests: int, open_requests: int, last_completed_on: string, last_activity: string}  $location
     * @return array{key: string, address: string, customers: list<string>, installations: int, completed: int, photos: int, requests: int, open_requests: int, last_completed_on: string, last_activity: string}
     */
    private static function withCustomer(array $location, string $name): array
    {
        if ($name !== '' && ! in_array($name, $location['customers'], true)) {
            $location['customers'][] = $name;
        }

        return $location;
    }

    /**
     * The design figures a customer may see, field by field: an internal field added to the design later never reaches the portal.
     *
     * @return array<string, mixed>|null
     */
    public static function designOf(mixed $design): ?array
    {
        if (! is_array($design)) {
            return null;
        }

        return array_intersect_key($design, array_flip(['lawn_m2', 'sprinklers', 'zones', 'pressure_bar', 'flow_m3h', 'main_pipe', 'level']));
    }
}
