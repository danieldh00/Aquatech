<?php

namespace App\Domains\WorkOrders;

use App\Domains\Klanten\CustomerDirectory;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Makes and changes work orders (ADR 0080): from an accepted quote (steps from the labour lines, material from the
 * material lines) or on its own, saving, planning, deleting (soft) and restoring. Every change keeps the stock in step
 * (WorkOrderStock) in the same transaction.
 *
 * @phpstan-import-type Document from WorkOrderData
 *
 * @phpstan-type QuoteForWorkOrder array{id: string, number: string, status: string, title: string, owner_id: string|null, customer_id: string|null, customer: array<string, string|null>, plan_id: string|null, plan_title: string|null, internal_note: string|null, lines: list<array{section: string, article_id: string|null, code: string|null, description: string, quantity_hundredths: int, unit: string|null}>}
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
    ) {}

    /**
     * A work order from an accepted quote.
     *
     * @param  QuoteForWorkOrder  $quote
     * @param  Input  $input  extra fields from the screen (assignee, planning); empty for the automatic one
     *
     * @throws WorkOrderRefused
     */
    public function fromQuote(array $quote, array $input, ?User $actor, ?string $ownerId = null): WorkOrder
    {
        if ($quote['status'] !== 'akkoord') {
            throw WorkOrderRefused::because('not_accepted');
        }

        return DB::transaction(function () use ($quote, $input, $actor, $ownerId): WorkOrder {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['work-order-quote:'.$quote['id']]);
            if (WorkOrder::query()->where('quote_id', $quote['id'])->whereNull('deleted_at')->exists()) {
                throw WorkOrderRefused::because('has_work_order');
            }
            $customer = $quote['customer'];
            $workOrder = new WorkOrder;
            $workOrder->forceFill([
                'quote_id' => $quote['id'], 'quote_number' => $quote['number'], 'plan_id' => $quote['plan_id'], 'plan_title' => $quote['plan_title'],
                'owner_id' => $ownerId ?? ($actor !== null ? $actor->id : $quote['owner_id']), 'customer_id' => $quote['customer_id'],
                'title' => mb_substr(trim($quote['title']) !== '' ? $quote['title'] : 'Werkorder '.$quote['number'], 0, 200),
                'internal_note' => mb_substr((string) ($quote['internal_note'] ?? ''), 0, 2000),
            ]);
            $workOrder->customer = self::cleanCustomer($customer);
            $workOrder->data = WorkOrderData::clean(['steps' => self::stepsFromQuote($quote['lines']), 'materials' => self::materialsFromQuote($quote['lines'])]);

            return $this->insert($workOrder, $input, $actor);
        });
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
     * Saves a work order. Without the right `planning` the date, times, days and assignee stay as they are.
     *
     * @param  Input  $input
     *
     * @throws WorkOrderRefused
     */
    public function update(WorkOrder $workOrder, array $input, ?User $actor, bool $canPlan): WorkOrder
    {
        return DB::transaction(function () use ($workOrder, $input, $actor, $canPlan): WorkOrder {
            $locked = $this->lock($workOrder->id);
            $base = $input['revision'] ?? null;
            if ($base !== null && $base !== $locked->revision) {
                throw WorkOrderRefused::because('conflict', extra: ['revision' => $locked->revision]);
            }
            if (! $canPlan) {
                unset($input['planned_date'], $input['start_time'], $input['end_time'], $input['days'], $input['assignee_id']);
            }
            $before = self::planningOf($locked);
            $this->fill($locked, $input);
            $locked->revision++;
            $locked->save();
            $this->stock->sync($locked, $actor);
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
        DB::transaction(function () use ($workOrder, $actor, $canPlan, $hasInvoice, $confirm): void {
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
            $locked->deleted_at = CarbonImmutable::now();
            $locked->save();
            $this->stock->sync($locked, $actor);
        });
    }

    /**
     * Restores a deleted work order, unless another live work order of the same quote exists meanwhile.
     *
     * @throws WorkOrderRefused
     */
    public function restore(string $id, ?User $actor): WorkOrder
    {
        return DB::transaction(function () use ($id, $actor): WorkOrder {
            $row = WorkOrder::query()->select(WorkOrder::COLUMNS)->whereKey($id)->whereNotNull('deleted_at')->lockForUpdate()->first();
            if ($row === null || ($row->data[self::PURGED] ?? false) === true) {
                throw WorkOrderRefused::because('not_found');
            }
            if ($row->quote_id !== null && WorkOrder::query()->where('quote_id', $row->quote_id)->whereNull('deleted_at')->exists()) {
                throw WorkOrderRefused::because('has_work_order');
            }
            $row->deleted_at = null;
            $row->save();
            $this->stock->sync($row, $actor);

            return $this->fresh($row->id);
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
        return DB::transaction(function () use ($id, $actor): WorkOrder {
            $row = WorkOrder::query()->select(WorkOrder::COLUMNS)->whereKey($id)->lockForUpdate()->first();
            if ($row === null) {
                throw WorkOrderRefused::because('not_found');
            }
            WorkOrderPhoto::query()->where('work_order_id', $id)->delete();
            WorkOrderHour::query()->where('work_order_id', $id)->delete();
            WorkOrderMaterial::query()->where('work_order_id', $id)->delete();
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
            $row->appointment = [];
            $row->save();
            $this->stock->sync($row, $actor);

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
        $this->fill($workOrder, $input);
        $workOrder->number = $this->nextNumber(CarbonImmutable::now('Europe/Amsterdam')->year);
        $workOrder->save();
        $this->stock->sync($workOrder, $actor);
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
     * @param  list<array{section: string, article_id: string|null, code: string|null, description: string, quantity_hundredths: int, unit: string|null}>  $lines
     * @return list<array<string, mixed>>
     */
    public static function stepsFromQuote(array $lines): array
    {
        $labour = [];
        foreach ($lines as $index => $line) {
            if ($line['section'] === 'arbeid') {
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
            $steps[] = ['id' => $id(), 'phase' => $item['rank'] === 9.0 ? 'oplevering' : 'uitvoering', 'title' => $line['description'] !== '' ? $line['description'] : 'Werkzaamheden', 'hours' => $hours];
        }
        if (array_filter($labour, static fn (array $item): bool => $item['rank'] === 9.0) === []) {
            $steps[] = ['id' => $id(), 'phase' => 'oplevering', 'title' => 'Installatie testen, inregelen en met de klant doorlopen', 'hours' => 0];
        }
        $steps[] = ['id' => $id(), 'phase' => 'oplevering', 'title' => 'Werkplek opruimen en de werkbon laten aftekenen', 'hours' => 0];

        return $steps;
    }

    /**
     * @param  list<array{section: string, article_id: string|null, code: string|null, description: string, quantity_hundredths: int, unit: string|null}>  $lines
     * @return list<array<string, mixed>>
     */
    public static function materialsFromQuote(array $lines): array
    {
        $materials = [];
        foreach ($lines as $line) {
            if ($line['section'] === 'materiaal') {
                $materials[] = [
                    'id' => 'm'.(count($materials) + 1), 'article_id' => $line['article_id'], 'code' => $line['code'] ?? '', 'description' => $line['description'],
                    'quantity_hundredths' => $line['quantity_hundredths'], 'unit' => $line['unit'] ?? '', 'picked' => false,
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
