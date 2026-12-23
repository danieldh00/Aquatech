<?php

namespace App\Domains\WorkOrders;

use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Team\SensitiveData;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Makes and changes work orders (ADR 0080): from an accepted quote (steps from the labour lines, material from the
 * material lines), from a sales order or on its own, saving, planning, deleting (soft) and restoring. Every change keeps the
 * reservation in step (WorkOrderStock) in the same transaction. A work order from a sales order takes the material of an
 * untouched order over, and gives it back when it is cancelled or deleted (ADR 0170).
 *
 * @phpstan-import-type Document from WorkOrderData
 * @phpstan-import-type OrderForWorkOrder from OrderSource
 *
 * @phpstan-type QuotePost array{id: string, kind: string, situation: string, situation_text: string, normal_minutes: int, expected_minutes: int, reason: string, materials: list<array{article_id: string|null, code: string|null, description: string, quantity_hundredths: int, unit: string|null, note: string|null, prefab?: bool}>, costs: list<array{description: string, quantity_hundredths: int, unit_price_cents: int, vat_rate: int}>, work: list<string>}
 * @phpstan-type QuoteJob array{days: int, travel: array<string, int>, crew: list<array<string, mixed>>}
 * @phpstan-type QuoteForWorkOrder array{id: string, number: string, status: string, title: string, owner_id: string|null, customer_id: string|null, customer: array<string, string|null>, plan_id: string|null, plan_title: string|null, internal_note: string|null, lines: list<array{section: string, article_id: string|null, code: string|null, description: string, quantity_hundredths: int, unit: string|null, note?: string|null, prefab?: bool, post?: QuotePost|null}>, job?: QuoteJob|null, workshop_minutes?: int|null}
 * @phpstan-type Input array{title?: string, customer?: array<string, string>, customer_id?: string|null, assignee_id?: string|null, status?: string, planned_date?: string|null, start_time?: string|null, end_time?: string|null, days?: int, crew?: string, instructions?: string, site_notes?: string, internal_note?: string, data?: array<array-key, mixed>, revision?: int|null}
 */
final class WorkOrderBook
{
    public const string PREFIX = 'WO-';

    /** The key in `data` of a wiped work order: it only keeps its number. */
    public const string PURGED = 'purged';

    /** Customer fields on a work order and their maximum length. */
    public const array CUSTOMER_FIELDS = ['name' => 200, 'contact' => 200, 'address' => 400, 'email' => 200, 'phone' => 40];

    /** Order on the site: connection and trenches first, then valve box and heads, then control and adjusting. */
    private const array ORDER = [
        ['/wateraansluiting|hoofdafsluiter/i', 1], ['/sleuv|leiding/i', 2], ['/ventielkast|ventiel/i', 3], ['/waterpunt/i', 4],
        ['/sproeier|rotor|kop/i', 5], ['/druppelslang/i', 6], ['/druppelaar/i', 7], ['/computer|besturing|stuurkabel/i', 8], ['/inregel|test|oplever/i', 9],
    ];

    public function __construct(
        private readonly Tenancy $tenancy,
        private readonly WorkOrderStock $stock,
        private readonly CustomerDirectory $customers,
        private readonly OrderSource $orders,
        private readonly QuoteSource $quotes,
    ) {}

    /**
     * A work order from an accepted quote.
     *
     * @param  QuoteForWorkOrder  $quote
     * @param  Input  $input  extra fields from the screen (assignee, planning); empty for the automatic one
     * @param  OrderForWorkOrder|null  $order  the sales order it was asked from
     *
     * @throws WorkOrderRefused
     */
    public function fromQuote(array $quote, array $input, ?User $actor, ?string $ownerId = null, ?array $order = null): WorkOrder
    {
        if ($quote['status'] !== 'akkoord') {
            throw WorkOrderRefused::because('not_accepted');
        }

        return DB::transaction(function () use ($quote, $input, $actor, $ownerId, $order): WorkOrder {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['work-order-quote:'.$quote['id']]);
            if (WorkOrder::live()->where('quote_id', $quote['id'])->exists()) {
                throw WorkOrderRefused::because('has_work_order');
            }
            $customer = $quote['customer'];
            $workOrder = new WorkOrder;
            $workOrder->forceFill([
                'quote_id' => $quote['id'], 'quote_number' => $quote['number'], 'web_order_id' => $order['id'] ?? null, 'web_order_number' => $order['number'] ?? null, 'plan_id' => $quote['plan_id'], 'plan_title' => $quote['plan_title'],
                'owner_id' => $ownerId ?? ($actor !== null ? $actor->id : $quote['owner_id']), 'customer_id' => $quote['customer_id'],
                'title' => mb_substr(trim($quote['title']) !== '' ? $quote['title'] : 'Werkorder '.$quote['number'], 0, 200),
                'internal_note' => mb_substr((string) ($quote['internal_note'] ?? ''), 0, 2000),
            ]);
            $workOrder->customer = self::cleanCustomer($customer);
            $workOrder->data = WorkOrderData::clean([...InstallationWork::fromQuote($quote), 'steps' => self::stepsFromQuote($quote['lines']), 'materials' => self::materialsFromQuote($quote['lines'])]);
            $workOrder->days = max(1, min(20, $quote['job']['days'] ?? 1));

            return $this->insert($workOrder, $input, $actor);
        });
    }

    /**
     * A work order from a sales order. An order has one work order: a second attempt gives that one back. An order nothing
     * was done with hands its material over; any other order is only linked. An order made from a quote gets the
     * work order of that quote, with the labour (the order delivers the material).
     *
     * @param  Input  $input
     * @return array{work_order: WorkOrder, existing: bool}
     *
     * @throws WorkOrderRefused
     */
    public function fromOrder(string $orderId, array $input, User $actor): array
    {
        return DB::transaction(function () use ($orderId, $input, $actor): array {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['work-order-order:'.$orderId]);
            $order = $this->orders->forWorkOrder($orderId) ?? throw WorkOrderRefused::because('order_not_found');
            $existing = $this->ofOrder($order['id'], $order['quote_id']);
            if ($existing !== null) {
                return ['work_order' => $existing, 'existing' => true];
            }
            if ($order['quote_id'] !== null && ($quote = $this->quotes->forWorkOrder($order['quote_id'])) !== null && $quote['status'] === 'akkoord') {
                // The work order shows texts of the quote, so the rights on that quote count here too.
                if (! $actor->hasRight('offertes.inzien') || ($quote['owner_id'] !== $actor->id && ! $actor->hasRight('offertes.alle'))) {
                    throw WorkOrderRefused::because('order_from_quote');
                }

                return ['work_order' => $this->fromQuote($quote, $input, $actor, null, $order), 'existing' => false];
            }
            $workOrder = new WorkOrder;
            $workOrder->forceFill([
                'owner_id' => $actor->id, 'customer_id' => $order['customer_id'], 'web_order_id' => $order['id'], 'web_order_number' => $order['number'],
                'title' => 'Bestelling '.$order['number'], 'internal_note' => mb_substr($order['note'], 0, 2000),
            ]);
            $workOrder->customer = self::cleanCustomer($order['customer']);
            $workOrder->data = WorkOrderData::clean([]);
            $this->takeOrder($workOrder);

            return ['work_order' => $this->insert($workOrder, $input, $actor), 'existing' => false];
        });
    }

    /**
     * The live work order of a sales order, or of the quote the order came from; a cancelled one does not count, so the
     * order can get a new one (Melding: TAK-0404).
     */
    public function ofOrder(string $orderId, ?string $quoteId): ?WorkOrder
    {
        return self::forOrder(WorkOrder::live(), $orderId, $quoteId);
    }

    /**
     * The work order the screen of a sales order names: the live one, else the last cancelled one.
     */
    public function shownWithOrder(string $orderId, ?string $quoteId): ?WorkOrder
    {
        return $this->ofOrder($orderId, $quoteId) ?? self::forOrder(WorkOrder::query()->whereNull('deleted_at')->where('status', WorkOrder::CANCELLED), $orderId, $quoteId);
    }

    /**
     * @param  Builder<WorkOrder>  $query
     */
    private static function forOrder(Builder $query, string $orderId, ?string $quoteId): ?WorkOrder
    {
        return $query->select(WorkOrder::COLUMNS)
            ->where(static fn ($query) => $query->where('web_order_id', $orderId)->when($quoteId !== null, static fn ($query) => $query->orWhere('quote_id', $quoteId)))
            ->orderByRaw('(web_order_id is null)')->orderByDesc('created_at')->first();
    }

    /**
     * A work order without a quote (repair, maintenance, the AI connection, a report of a customer).
     *
     * @param  Input  $input
     *
     * @throws WorkOrderRefused
     */
    public function standalone(array $input, ?User $actor): WorkOrder
    {
        return DB::transaction(function () use ($input, $actor): WorkOrder {
            $workOrder = new WorkOrder;
            $workOrder->forceFill(['owner_id' => $actor?->id]);
            $workOrder->customer = self::cleanCustomer([]);
            $workOrder->data = WorkOrderData::clean([]);

            return $this->insert($workOrder, $input, $actor);
        });
    }

    /**
     * Saves a work order. Without the right `planning` the date, times, days and assignee stay as they are,
     * and without the right to see project amounts the prices do (`$canPrice`).
     *
     * @param  Input  $input
     *
     * @throws WorkOrderRefused
     */
    public function update(WorkOrder $workOrder, array $input, ?User $actor, bool $canPlan, bool $canPrice = true): WorkOrder
    {
        return DB::transaction(function () use ($workOrder, $input, $actor, $canPlan, $canPrice): WorkOrder {
            $locked = $this->lock($workOrder->id);
            $base = $input['revision'] ?? null;
            if ($base !== null && $base !== $locked->revision) {
                throw WorkOrderRefused::because('conflict', extra: ['revision' => $locked->revision]);
            }
            if (! $canPlan) {
                unset($input['planned_date'], $input['start_time'], $input['end_time'], $input['days'], $input['assignee_id']);
            }
            if (isset($input['data'])) {
                $input['data'] = self::keepProtected($locked->data, $input['data'], $canPrice, $actor);
            }
            $before = self::planningOf($locked);
            $status = $locked->status;
            $this->fill($locked, $input);
            $this->statusChanged($locked, $status);
            $locked->revision++;
            $locked->save();
            $this->stock->sync($locked);
            $this->announcePlanning($locked, $before, $actor);

            return $this->fresh($locked->id);
        });
    }

    /**
     * Planning from the agenda: date, times, days and assignee only. A new work order with a date becomes Gepland;
     * without a date Gepland goes back to Nieuw.
     *
     * @param  array{planned_date?: string|null, start_time?: string|null, end_time?: string|null, days?: int, assignee_id?: string|null}  $input
     *
     * @throws WorkOrderRefused
     */
    public function schedule(WorkOrder $workOrder, array $input, ?User $actor): WorkOrder
    {
        return DB::transaction(function () use ($workOrder, $input, $actor): WorkOrder {
            $locked = $this->lock($workOrder->id);
            $before = self::planningOf($locked);
            $this->fill($locked, $input);
            $locked->revision++;
            $locked->save();
            $this->announcePlanning($locked, $before, $actor);

            return $this->fresh($locked->id);
        });
    }

    /**
     * Deletes (soft). With hours, material, an invoice or status Gereed only for whoever has the right `planning`.
     *
     * @throws WorkOrderRefused
     */
    public function delete(WorkOrder $workOrder, ?User $actor, bool $canPlan, bool $hasInvoice, ?string $confirm = null): void
    {
        DB::transaction(function () use ($workOrder, $canPlan, $hasInvoice, $confirm): void {
            $locked = $this->lock($workOrder->id);
            if (! $canPlan && ($locked->status === WorkOrder::DONE || $hasInvoice
                || WorkOrderHour::query()->where('work_order_id', $locked->id)->exists()
                || WorkOrderMaterial::query()->where('work_order_id', $locked->id)->exists())) {
                throw WorkOrderRefused::because('has_registrations');
            }
            // Booked hours or material are only deleted after typing the work order number (old app FU-14).
            if ($confirm !== $locked->number && (WorkOrderHour::query()->where('work_order_id', $locked->id)->exists()
                || WorkOrderMaterial::query()->where('work_order_id', $locked->id)->exists())) {
                throw WorkOrderRefused::because('confirm_required');
            }
            $this->release($locked);
            $locked->deleted_at = CarbonImmutable::now();
            $locked->save();
            $this->stock->sync($locked);
        });
    }

    /**
     * Restores a deleted work order, unless another live work order of the same quote exists meanwhile.
     *
     * @throws WorkOrderRefused
     */
    public function restore(string $id, ?User $actor): WorkOrder
    {
        return DB::transaction(function () use ($id): WorkOrder {
            $row = WorkOrder::query()->select(WorkOrder::COLUMNS)->whereKey($id)->whereNotNull('deleted_at')->lockForUpdate()->first();
            if ($row === null || ($row->data[self::PURGED] ?? false) === true) {
                throw WorkOrderRefused::because('not_found');
            }
            if ($row->status !== WorkOrder::CANCELLED) {
                $this->refuseSecond($row);
                $this->takeOrder($row);
            }
            $row->deleted_at = null;
            $row->save();
            $this->stock->sync($row);

            return $this->fresh($row->id);
        });
    }

    /**
     * After a work order came back from a backup (ADR 0156): the backup says who had the material of the sales order then, the order
     * itself what is true now. Only one of the two may hold it, so the work order takes it again when it can, and an order
     * whose work order does not hold it (any more) is new again. Then the reservations follow.
     */
    public function reconcileRestored(string $id): void
    {
        DB::transaction(function () use ($id): void {
            $row = WorkOrder::query()->select(WorkOrder::COLUMNS)->whereKey($id)->lockForUpdate()->first();
            if ($row === null) {
                return;
            }
            $orderId = $row->web_order_id;
            $live = $row->deleted_at === null && $row->status !== WorkOrder::CANCELLED;
            if ($orderId !== null && $live && $row->order_material && ! $this->orders->handedOver($orderId)) {
                $this->takeOrder($row);
            } elseif ($orderId !== null && ! ($live && $row->order_material)) {
                $row->order_material = false;
                // What was booked off or invoiced is delivered; and another work order can hold the material of this order meanwhile.
                if (! WorkOrderInvoicer::invoiced($row) && $this->stock->bookedOff($id) === [] && ! WorkOrder::live()->whereKeyNot($id)->where('web_order_id', $orderId)->exists()) {
                    $this->stock->release($row);
                    $this->orders->takeBack($orderId);
                }
            }
            $row->save();
            $this->stock->sync($row);
        });
    }

    /**
     * Wipes a work order for good (a request under the privacy law): photos, hours and material go, the reservation is
     * released and every personal field of the row is emptied. The empty row stays (marked `purged` in its data), so
     * the number never comes back and the quote can get a new work order.
     *
     * @throws WorkOrderRefused
     */
    public function purge(string $id, ?User $actor): WorkOrder
    {
        return DB::transaction(function () use ($id): WorkOrder {
            $row = WorkOrder::query()->select(WorkOrder::COLUMNS)->whereKey($id)->lockForUpdate()->first();
            if ($row === null) {
                throw WorkOrderRefused::because('not_found');
            }
            WorkOrderPhoto::query()->where('work_order_id', $id)->delete();
            WorkOrderHour::query()->where('work_order_id', $id)->delete();
            WorkOrderMaterial::query()->where('work_order_id', $id)->delete();
            WorkOrderExtra::query()->where('work_order_id', $id)->delete();
            WorkOrderCostingRecord::query()->where('work_order_id', $id)->delete();
            $this->stock->release($row);
            // Material that was booked off or invoiced is delivered: the order must not do that again.
            if ($row->order_material && $row->web_order_id !== null && ! WorkOrderInvoicer::invoiced($row) && $this->stock->bookedOff($id) === []) {
                $this->orders->takeBack($row->web_order_id);
            }
            $row->order_material = false;
            $row->web_order_id = null;
            $row->web_order_number = null;
            $row->deleted_at ??= CarbonImmutable::now();
            $row->title = '';
            $row->customer = self::cleanCustomer([]);
            $row->customer_name = '';
            $row->customer_id = null;
            $row->address = '';
            $row->quote_id = null;
            $row->quote_number = null;
            $row->plan_id = null;
            $row->plan_title = null;
            $row->assignee_id = null;
            $row->crew = '';
            $row->instructions = '';
            $row->site_notes = '';
            $row->internal_note = '';
            $row->data = [self::PURGED => true];
            $row->share_hash = null;
            $row->share_token = null;
            $row->shared_at = null;
            $row->viewed_at = null;
            $row->sent_at = null;
            $row->sent_to = null;
            $row->appointment = [];
            $row->save();
            $this->stock->sync($row);

            return $row;
        });
    }

    public function lock(string $id): WorkOrder
    {
        $row = WorkOrder::query()->select(WorkOrder::COLUMNS)->whereKey($id)->whereNull('deleted_at')->lockForUpdate()->first();
        if ($row === null) {
            throw WorkOrderRefused::because('not_found');
        }

        return $row;
    }

    public function fresh(string $id): WorkOrder
    {
        return WorkOrder::query()->select(WorkOrder::COLUMNS)->whereKey($id)->firstOrFail();
    }

    /**
     * Staff a work order can be assigned to: active users whose role has the right `uitvoerder`.
     *
     * @return list<array{id: string, name: string}>
     */
    public function staff(): array
    {
        $staff = [];
        foreach (User::query()->select(['id', 'name', 'role_id', 'right_changes', 'disabled_at'])->with('role')->whereNull('disabled_at')->orderBy('name')->get() as $user) {
            if ($user->hasRight('werkorders.uitvoerder')) {
                $staff[] = ['id' => $user->id, 'name' => $user->name];
            }
        }

        return $staff;
    }

    /**
     * What the screen may not change on its own: which lines came from the order, prices the user cannot see, and what comes
     * from the installation posts of the quote.
     *
     * @param  array<string, mixed>  $stored
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private static function keepProtected(array $stored, array $data, bool $canPrice, ?User $actor): array
    {
        $data = InstallationWork::keep(WorkOrderData::clean($stored), $data, $actor === null || $actor->hasRight('beheer'), ! SensitiveData::hides(SensitiveData::COSTING, $actor));
        if (! $canPrice) {
            unset($data['other_costs']);
        }
        if (! is_array($data['materials'] ?? null)) {
            return $data;
        }
        $known = array_column(WorkOrderData::clean($stored)['materials'], null, 'id');
        foreach ($data['materials'] as $index => $material) {
            if (! is_array($material)) {
                continue;
            }
            $old = is_string($material['id'] ?? null) ? ($known[$material['id']] ?? null) : null;
            $material['from_order'] = $old['from_order'] ?? false;
            if (! $canPrice) {
                $material['unit_price_cents'] = $old['unit_price_cents'] ?? null;
                $material['vat_rate'] = $old['vat_rate'] ?? null;
            }
            $data['materials'][$index] = $material;
        }

        return $data;
    }

    /**
     * A final nacalculatie closes the work order; cancelling gives a taken over order back and reopening takes it again.
     *
     * @throws WorkOrderRefused
     */
    private function statusChanged(WorkOrder $workOrder, string $before): void
    {
        if ($workOrder->status === $before) {
            return;
        }
        if ($workOrder->status === WorkOrder::CANCELLED) {
            $this->release($workOrder);

            return;
        }
        if (WorkOrderCostingRecord::isFinal($workOrder->id)) {
            throw WorkOrderRefused::because('costing_final');
        }
        if ($before === WorkOrder::CANCELLED) {
            $this->refuseSecond($workOrder);
            $this->takeOrder($workOrder);
        }
        $empty = $workOrder->status === WorkOrder::DONE ? InstallationWork::withoutMaterial(WorkOrderData::clean($workOrder->data)) : [];
        if ($empty !== []) {
            throw WorkOrderRefused::because('post_without_material', 'Nog geen materiaal ingevuld bij: '.implode(', ', $empty).'. Vul het in, of laat de Beheerder "geen materiaal" aanvinken.');
        }
    }

    /**
     * Before a cancelled or deleted work order comes back: its quote or sales order may have a new one meanwhile. The same
     * locks as fromQuote() and fromOrder(), so a work order that is made at the same moment waits.
     *
     * @throws WorkOrderRefused
     */
    private function refuseSecond(WorkOrder $workOrder): void
    {
        $others = static fn (): Builder => WorkOrder::live()->whereKeyNot($workOrder->id);
        if ($workOrder->web_order_id !== null) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['work-order-order:'.$workOrder->web_order_id]);
            if ($others()->where('web_order_id', $workOrder->web_order_id)->exists()) {
                throw WorkOrderRefused::because('has_work_order', 'Van deze bestelling is al een andere werkorder.');
            }
        }
        if ($workOrder->quote_id !== null) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['work-order-quote:'.$workOrder->quote_id]);
            if ($others()->where('quote_id', $workOrder->quote_id)->exists()) {
                throw WorkOrderRefused::because('has_work_order');
            }
        }
    }

    /**
     * Before cancelling or deleting: nothing a final nacalculatie booked may stay behind, and a taken over order is new again.
     *
     * @throws WorkOrderRefused
     */
    private function release(WorkOrder $workOrder): void
    {
        if (WorkOrderCostingRecord::isFinal($workOrder->id) && $this->stock->bookedOff($workOrder->id) !== []) {
            throw WorkOrderRefused::because('costing_booked');
        }
        $orderId = $workOrder->web_order_id;
        if (! $workOrder->order_material || $orderId === null) {
            return;
        }
        if (WorkOrderInvoicer::invoiced($workOrder)) {
            throw WorkOrderRefused::because('order_invoiced');
        }
        // First free what the work order reserves, or the order finds nothing left to reserve.
        $this->stock->release($workOrder);
        $this->orders->takeBack($orderId);
        $workOrder->order_material = false;
        // Its lines go back with it; reopening takes the lines the order has then.
        $data = WorkOrderData::clean($workOrder->data);
        $workOrder->data = [...$data, 'materials' => array_values(array_filter($data['materials'], static fn (array $material): bool => ! $material['from_order']))];
    }

    /**
     * Takes the material of the linked sales order over when that is still possible, with the lines the order has now.
     * Otherwise the order keeps it, and the work order holds no line of it.
     */
    private function takeOrder(WorkOrder $workOrder): void
    {
        if ($workOrder->web_order_id === null) {
            return;
        }
        $order = $this->orders->forWorkOrder($workOrder->web_order_id);
        $workOrder->order_material = $order !== null && $order['movable'] && $this->orders->handOver($order['id']);
        $data = WorkOrderData::clean($workOrder->data);
        $own = array_values(array_filter($data['materials'], static fn (array $material): bool => ! $material['from_order']));
        $taken = [];
        foreach ($workOrder->order_material ? $order['lines'] ?? [] : [] as $index => $line) {
            $taken[] = [...$line, 'id' => 'b'.($index + 1), 'from_order' => true];
        }
        $workOrder->data = WorkOrderData::clean([...$data, 'materials' => [...$taken, ...$own]]);
    }

    /**
     * Fills a work order from the input (only what is given) and derives the status: a date makes Nieuw Gepland, the
     * first ticked step makes it In uitvoering, unless a status is given.
     *
     * @param  Input  $input
     *
     * @throws WorkOrderRefused
     */
    private function fill(WorkOrder $workOrder, array $input): void
    {
        foreach (['title' => 200, 'crew' => 200, 'instructions' => 4000, 'site_notes' => 2000, 'internal_note' => 2000] as $field => $max) {
            if (isset($input[$field])) {
                $workOrder->setAttribute($field, mb_substr($field === 'title' ? trim((string) preg_replace('/\s+/u', ' ', $input[$field])) : $input[$field], 0, $max));
            }
        }
        if (isset($input['customer'])) {
            $workOrder->customer = self::cleanCustomer($input['customer']);
        }
        if (array_key_exists('customer_id', $input)) {
            $customerId = $input['customer_id'];
            if ($customerId !== null && $this->customers->invoiceProfile($customerId) === null) {
                throw WorkOrderRefused::because('customer_not_found');
            }
            $workOrder->customer_id = $customerId;
        }
        if (array_key_exists('assignee_id', $input)) {
            $assignee = $input['assignee_id'];
            if ($assignee !== null && ! in_array($assignee, array_column($this->staff(), 'id'), true)) {
                throw WorkOrderRefused::because('invalid_assignee');
            }
            $workOrder->assignee_id = $assignee;
        }
        if (array_key_exists('planned_date', $input)) {
            $date = WorkOrderData::date($input['planned_date']);
            $workOrder->planned_date = $date === null ? null : CarbonImmutable::parse($date);
        }
        foreach (['start_time', 'end_time'] as $field) {
            if (array_key_exists($field, $input)) {
                $workOrder->setAttribute($field, WorkOrderData::time($input[$field]));
            }
        }
        if (isset($input['days'])) {
            $workOrder->days = max(1, min(20, $input['days']));
        }
        if (isset($input['data'])) {
            // The screen sends steps, materials and report; the design, zones and heads from the plan stay as they are.
            $workOrder->data = WorkOrderData::clean([...$workOrder->data, ...$input['data']]);
        }
        $workOrder->customer_name = trim($workOrder->customer['name'] ?? '');
        $workOrder->address = trim((string) preg_replace('/\s*\n\s*/', ', ', $workOrder->customer['address'] ?? ''));
        if ($workOrder->title === '') {
            $workOrder->title = 'Werkorder';
        }

        $status = $input['status'] ?? null;
        if (is_string($status) && isset(WorkOrder::STATUSES[$status]) && $status !== $workOrder->status) {
            $workOrder->status = $status;
        } elseif ($workOrder->status === WorkOrder::OPEN && $workOrder->planned_date !== null) {
            $workOrder->status = WorkOrder::PLANNED;
        } elseif ($workOrder->status === WorkOrder::PLANNED && $workOrder->planned_date === null) {
            $workOrder->status = WorkOrder::OPEN;
        }
        if (in_array($workOrder->status, [WorkOrder::OPEN, WorkOrder::PLANNED], true) && ! is_string($status) && WorkOrderData::progress($workOrder->data)['done'] > 0) {
            $workOrder->status = WorkOrder::BUSY;
        }
        $workOrder->completed_at = $workOrder->status === WorkOrder::DONE ? ($workOrder->completed_at ?? CarbonImmutable::now()) : null;
        // An archived work order that is worked on again leaves the archive.
        if ($workOrder->archived_at !== null && ! in_array($workOrder->status, [WorkOrder::DONE, WorkOrder::CANCELLED], true)) {
            $workOrder->archived_at = null;
        }
    }

    /**
     * @param  Input  $input
     *
     * @throws WorkOrderRefused
     */
    private function insert(WorkOrder $workOrder, array $input, ?User $actor): WorkOrder
    {
        if (isset($input['data'])) {
            $input['data'] = self::keepProtected($workOrder->data, $input['data'], true, $actor);
            if ($workOrder->order_material && is_array($input['data']['materials'] ?? null)) {
                $input['data']['materials'] = [...WorkOrderData::clean($workOrder->data)['materials'], ...$input['data']['materials']];
            }
        }
        $this->fill($workOrder, $input);
        $workOrder->number = $this->nextNumber(CarbonImmutable::now('Europe/Amsterdam')->year);
        $workOrder->save();
        $this->stock->sync($workOrder);
        $this->announcePlanning($workOrder, null, $actor);

        return $this->fresh($workOrder->id);
    }

    /**
     * The planning of a work order as the assignee sees it: who, which day, from what time. Null while it is not planned
     * for someone.
     *
     * @return array{assignee: string, moment: string}|null
     */
    private static function planningOf(WorkOrder $workOrder): ?array
    {
        if ($workOrder->assignee_id === null || $workOrder->planned_date === null) {
            return null;
        }

        return ['assignee' => $workOrder->assignee_id, 'moment' => $workOrder->planned_date->toDateString().' '.($workOrder->start_time ?? '')];
    }

    /**
     * After the commit: tells the assignee (push notification, Melding: TAK-0146) that the work order was planned for
     * them or moved, when the planning really changed and the work is still to do.
     *
     * @param  array{assignee: string, moment: string}|null  $before
     */
    private function announcePlanning(WorkOrder $workOrder, ?array $before, ?User $actor): void
    {
        $after = self::planningOf($workOrder);
        if ($after === null || $after === $before || ! in_array($workOrder->status, WorkOrder::OPEN_STATUSES, true) || $workOrder->deleted_at !== null) {
            return;
        }
        $moved = $before !== null && $before['assignee'] === $after['assignee'];
        $event = new WorkOrderScheduled($workOrder->id, $workOrder->number, $workOrder->title, $workOrder->planned_date?->toDateString() ?? '',
            $workOrder->start_time, $after['assignee'], $actor?->id, $moved);
        DB::afterCommit(static fn () => event($event));
    }

    /**
     * Next number of the year (`WO-<year>-0001`); a number never comes back, also not after deleting.
     */
    private function nextNumber(int $year): string
    {
        $head = self::PREFIX.$year.'-';
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['work-orders:'.$this->tenancy->id().':'.$head]);
        $max = 0;
        foreach (WorkOrder::query()->where('number', 'like', $head.'%')->pluck('number') as $number) {
            $rest = is_string($number) ? substr($number, strlen($head)) : '';
            if (preg_match('/^\d+$/', $rest) === 1) {
                $max = max($max, (int) $rest);
            }
        }

        return $head.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array<array-key, mixed>  $customer
     * @return array<string, string>
     */
    public static function cleanCustomer(array $customer): array
    {
        $clean = [];
        foreach (self::CUSTOMER_FIELDS as $field => $max) {
            $clean[$field] = WorkOrderData::text($customer[$field] ?? '', $max);
        }

        return $clean;
    }

    /**
     * Steps from the labour lines of a quote, in the order of the site, with fixed preparation and close-out steps.
     *
     * @param  list<array{section: string, article_id: string|null, code: string|null, description: string, quantity_hundredths: int, unit: string|null, note?: string|null, post?: QuotePost|null}>  $lines
     * @return list<array<string, mixed>>
     */
    public static function stepsFromQuote(array $lines): array
    {
        $labour = [];
        foreach ($lines as $index => $line) {
            if ($line['section'] === 'arbeid' || ($line['post'] ?? null) !== null) {
                $labour[] = ['line' => $line, 'index' => $index, 'rank' => self::rank($line['description'])];
            }
        }
        usort($labour, static fn (array $left, array $right): int => $left['rank'] <=> $right['rank'] ?: $left['index'] <=> $right['index']);
        $counter = 0;
        $id = static function () use (&$counter): string {
            $counter++;

            return 's'.$counter;
        };
        $steps = [
            ['id' => $id(), 'phase' => 'voorbereiding', 'title' => 'Materialen verzamelen en laden volgens de materiaallijst', 'hours' => 0],
            ['id' => $id(), 'phase' => 'voorbereiding', 'title' => 'KLIC-melding controleren en kabels en leidingen in het tracé markeren', 'hours' => 0],
            ['id' => $id(), 'phase' => 'voorbereiding', 'title' => 'Tracé van leidingen, ventielkast en sproeiers uitzetten volgens het plan', 'hours' => 0],
        ];
        foreach ($labour as $item) {
            $line = $item['line'];
            $hours = preg_match('/^u(ur|ren)?$/i', trim((string) $line['unit'])) === 1 ? $line['quantity_hundredths'] / 100 : 0;
            $post = $line['post'] ?? null;
            if ($post !== null) {
                $steps[] = [
                    'id' => $id(), 'phase' => 'uitvoering', 'title' => $line['description'] !== '' ? $line['description'] : 'Werkzaamheden', 'hours' => $post['expected_minutes'] / 6000,
                    'details' => implode("\n", array_filter([trim($post['situation'].' '.$post['situation_text']), ...$post['work']], static fn (string $text): bool => $text !== '')), 'post_id' => $post['id'],
                ];

                continue;
            }
            $steps[] = ['id' => $id(), 'phase' => $item['rank'] === 9.0 ? 'oplevering' : 'uitvoering', 'title' => $line['description'] !== '' ? $line['description'] : 'Werkzaamheden', 'hours' => $hours];
        }
        if (array_filter($labour, static fn (array $item): bool => $item['rank'] === 9.0) === []) {
            $steps[] = ['id' => $id(), 'phase' => 'oplevering', 'title' => 'Installatie testen, inregelen en met de klant doorlopen', 'hours' => 0];
        }
        $steps[] = ['id' => $id(), 'phase' => 'oplevering', 'title' => 'Werkplek opruimen en de werkbon laten aftekenen', 'hours' => 0];

        return $steps;
    }

    /**
     * @param  list<array{section: string, article_id: string|null, code: string|null, description: string, quantity_hundredths: int, unit: string|null, note?: string|null, post?: QuotePost|null}>  $lines
     * @return list<array<string, mixed>>
     */
    public static function materialsFromQuote(array $lines): array
    {
        $materials = [];
        foreach ($lines as $line) {
            $post = $line['post'] ?? null;
            foreach ($line['section'] === 'materiaal' ? [$line] : $post['materials'] ?? [] as $material) {
                $materials[] = [
                    'id' => 'm'.(count($materials) + 1), 'article_id' => $material['article_id'], 'code' => $material['code'] ?? '', 'description' => $material['description'],
                    'quantity_hundredths' => $material['quantity_hundredths'], 'unit' => $material['unit'] ?? '', 'picked' => false,
                    'post_id' => $post['id'] ?? '', 'note' => $material['note'] ?? '', 'prefab' => $material['prefab'] ?? false,
                ];
            }
        }

        return $materials;
    }

    private static function rank(string $text): float
    {
        foreach (self::ORDER as [$pattern, $order]) {
            if (preg_match($pattern, $text) === 1) {
                return (float) $order;
            }
        }

        return 5.5;
    }

    /** A new random id for a step or material line. */
    public static function newId(): string
    {
        return Str::lower(Str::random(8));
    }
}
