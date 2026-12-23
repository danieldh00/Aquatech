<?php

namespace App\Domains\WorkOrders;

use App\Domains\Articles\ArticleDirectory;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Hours and material booked on a work order (ADR 0080). A line has an optional client id from the browser: the same line
 * sent twice (no network, retry, later sync) is stored once. Booking for a colleague, and changing anything after
 * Gereed or Geannuleerd, needs the right `planning`; without it a user only changes his own lines. Material with a
 * known article is reserved, in the same transaction; it leaves the stock when the nacalculatie is made final. After that
 * nothing is registered any more (ADR 0170).
 *
 * @phpstan-type HoursInput array{work_date: string, start_time?: string|null, end_time?: string|null, break_minutes?: int, minutes?: int|null, kind?: string, step_id?: string, note?: string, client_id?: string|null, user_id?: string|null}
 * @phpstan-type MaterialInput array{used_on: string, article_id?: string|null, code?: string, description?: string, unit?: string, quantity_hundredths: int, unit_price_cents?: int|null, vat_rate?: int|null, note?: string, client_id?: string|null, user_id?: string|null}
 */
final class WorkLog
{
    public const int MAX_ENTRIES = 1000;

    public const int MAX_MINUTES = 1440;

    public function __construct(
        private readonly WorkOrderBook $book,
        private readonly WorkOrderStock $stock,
        private readonly ArticleDirectory $articles,
    ) {}

    /**
     * @param  HoursInput  $input
     * @return array{entry: WorkOrderHour, existing: bool}
     *
     * @throws WorkOrderRefused
     */
    public function addHours(WorkOrder $workOrder, array $input, User $actor, bool $canPlan): array
    {
        return DB::transaction(function () use ($workOrder, $input, $actor, $canPlan): array {
            $locked = $this->openFor($workOrder->id, $canPlan);
            $clientId = $input['client_id'] ?? null;
            if (is_string($clientId) && $clientId !== '') {
                $duplicate = WorkOrderHour::query()->select(WorkOrderHour::COLUMNS)->where('client_id', $clientId)->first();
                if ($duplicate !== null) {
                    // Only the creator gets an existing row back: a key from someone else never reveals that row.
                    if ($duplicate->work_order_id !== $locked->id || $duplicate->created_by !== $actor->id) {
                        throw WorkOrderRefused::because('client_conflict');
                    }

                    return ['entry' => $duplicate, 'existing' => true];
                }
            }
            if (WorkOrderHour::query()->where('work_order_id', $locked->id)->count() >= self::MAX_ENTRIES) {
                throw WorkOrderRefused::because('too_many');
            }
            $for = $this->forUser($input['user_id'] ?? null, $actor, $canPlan);
            $entry = new WorkOrderHour;
            $entry->forceFill(['work_order_id' => $locked->id, 'client_id' => is_string($clientId) && $clientId !== '' ? $clientId : null, 'created_by' => $actor->id,
                'user_id' => $for->id, 'user_name' => mb_substr($for->name, 0, 200)]);
            $this->fillHours($entry, $input);
            $entry->save();
            $this->touch($locked);

            return ['entry' => $this->hoursEntry($entry->id), 'existing' => false];
        });
    }

    /**
     * @param  HoursInput  $input
     *
     * @throws WorkOrderRefused
     */
    public function updateHours(WorkOrder $workOrder, string $entryId, array $input, User $actor, bool $canPlan): WorkOrderHour
    {
        return DB::transaction(function () use ($workOrder, $entryId, $input, $actor, $canPlan): WorkOrderHour {
            $locked = $this->openFor($workOrder->id, $canPlan);
            $entry = $this->ownHours($locked, $entryId, $actor, $canPlan);
            if (array_key_exists('user_id', $input) && $input['user_id'] !== null && $input['user_id'] !== $entry->user_id) {
                $for = $this->forUser($input['user_id'], $actor, $canPlan);
                $entry->user_id = $for->id;
                $entry->user_name = mb_substr($for->name, 0, 200);
            }
            $this->fillHours($entry, $input);
            $entry->save();
            $this->touch($locked);

            return $this->hoursEntry($entry->id);
        });
    }

    /**
     * @throws WorkOrderRefused
     */
    public function removeHours(WorkOrder $workOrder, string $entryId, User $actor, bool $canPlan): void
    {
        DB::transaction(function () use ($workOrder, $entryId, $actor, $canPlan): void {
            $locked = $this->openFor($workOrder->id, $canPlan);
            $this->ownHours($locked, $entryId, $actor, $canPlan)->delete();
            $this->touch($locked);
        });
    }

    /**
     * @param  MaterialInput  $input
     * @return array{entry: WorkOrderMaterial, existing: bool}
     *
     * @throws WorkOrderRefused
     */
    public function addMaterial(WorkOrder $workOrder, array $input, User $actor, bool $canPlan): array
    {
        return DB::transaction(function () use ($workOrder, $input, $actor, $canPlan): array {
            $locked = $this->openFor($workOrder->id, $canPlan);
            $clientId = $input['client_id'] ?? null;
            if (is_string($clientId) && $clientId !== '') {
                $duplicate = WorkOrderMaterial::query()->select(WorkOrderMaterial::COLUMNS)->where('client_id', $clientId)->first();
                if ($duplicate !== null) {
                    // Only the creator gets an existing row back: a key from someone else never reveals that row.
                    if ($duplicate->work_order_id !== $locked->id || $duplicate->created_by !== $actor->id) {
                        throw WorkOrderRefused::because('client_conflict');
                    }

                    return ['entry' => $duplicate, 'existing' => true];
                }
            }
            if (WorkOrderMaterial::query()->where('work_order_id', $locked->id)->count() >= self::MAX_ENTRIES) {
                throw WorkOrderRefused::because('too_many');
            }
            $for = $this->forUser($input['user_id'] ?? null, $actor, $canPlan);
            $entry = new WorkOrderMaterial;
            $entry->forceFill(['work_order_id' => $locked->id, 'client_id' => is_string($clientId) && $clientId !== '' ? $clientId : null, 'created_by' => $actor->id,
                'user_id' => $for->id, 'user_name' => mb_substr($for->name, 0, 200)]);
            $this->fillMaterial($entry, $input);
            $entry->save();
            $this->stock->sync($locked);
            $this->touch($locked);

            return ['entry' => $this->materialEntry($entry->id), 'existing' => false];
        });
    }

    /**
     * @param  MaterialInput  $input
     *
     * @throws WorkOrderRefused
     */
    public function updateMaterial(WorkOrder $workOrder, string $entryId, array $input, User $actor, bool $canPlan): WorkOrderMaterial
    {
        return DB::transaction(function () use ($workOrder, $entryId, $input, $actor, $canPlan): WorkOrderMaterial {
            $locked = $this->openFor($workOrder->id, $canPlan);
            $entry = $this->ownMaterial($locked, $entryId, $actor, $canPlan);
            if (array_key_exists('user_id', $input) && $input['user_id'] !== null && $input['user_id'] !== $entry->user_id) {
                $for = $this->forUser($input['user_id'], $actor, $canPlan);
                $entry->user_id = $for->id;
                $entry->user_name = mb_substr($for->name, 0, 200);
            }
            $this->fillMaterial($entry, $input);
            $entry->save();
            $this->stock->sync($locked);
            $this->touch($locked);

            return $this->materialEntry($entry->id);
        });
    }

    /**
     * Removes a material line; its reservation goes with it.
     *
     * @throws WorkOrderRefused
     */
    public function removeMaterial(WorkOrder $workOrder, string $entryId, User $actor, bool $canPlan): void
    {
        DB::transaction(function () use ($workOrder, $entryId, $actor, $canPlan): void {
            $locked = $this->openFor($workOrder->id, $canPlan);
            $entry = $this->ownMaterial($locked, $entryId, $actor, $canPlan);
            $entry->delete();
            $this->stock->sync($locked);
            $this->touch($locked);
        });
    }

    /**
     * Everything booked on one work order, oldest first.
     *
     * @return array{hours: list<WorkOrderHour>, materials: list<WorkOrderMaterial>}
     */
    public function forWorkOrder(string $workOrderId): array
    {
        return $this->forWorkOrders([$workOrderId])[$workOrderId];
    }

    /**
     * The same for several work orders, with one query each for hours and material.
     *
     * @param  list<string>  $ids
     * @return array<string, array{hours: list<WorkOrderHour>, materials: list<WorkOrderMaterial>}>
     */
    public function forWorkOrders(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $hours = [];
        $materials = [];
        foreach (WorkOrderHour::query()->select(WorkOrderHour::COLUMNS)->whereIn('work_order_id', $ids)->orderBy('work_date')->orderBy('created_at')->orderBy('id')->get() as $hour) {
            $hours[$hour->work_order_id][] = $hour;
        }
        foreach (WorkOrderMaterial::query()->select(WorkOrderMaterial::COLUMNS)->whereIn('work_order_id', $ids)->orderBy('used_on')->orderBy('created_at')->orderBy('id')->get() as $material) {
            $materials[$material->work_order_id][] = $material;
        }
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = ['hours' => $hours[$id] ?? [], 'materials' => $materials[$id] ?? []];
        }

        return $out;
    }

    /**
     * Minutes and material lines per work order, for the list (one query each).
     *
     * @param  list<string>  $ids
     * @return array<string, array{minutes: int, materials: int}>
     */
    public function counts(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach (WorkOrderHour::query()->whereIn('work_order_id', $ids)->groupBy('work_order_id')->selectRaw('work_order_id, sum(minutes) as minutes')->get() as $row) {
            $id = $row->getAttribute('work_order_id');
            $minutes = $row->getAttribute('minutes');
            if (is_string($id)) {
                $out[$id] = ['minutes' => is_numeric($minutes) ? (int) $minutes : 0, 'materials' => 0];
            }
        }
        foreach (WorkOrderMaterial::query()->whereIn('work_order_id', $ids)->groupBy('work_order_id')->selectRaw('work_order_id, count(*) as lines')->get() as $row) {
            $id = $row->getAttribute('work_order_id');
            $lines = $row->getAttribute('lines');
            if (is_string($id)) {
                $out[$id] = ['minutes' => $out[$id]['minutes'] ?? 0, 'materials' => is_numeric($lines) ? (int) $lines : 0];
            }
        }

        return $out;
    }

    /**
     * The timesheet over a period: hours and material of every work order that is not deleted, optionally of one user.
     *
     * @return array{hours: list<array<string, mixed>>, materials: list<array<string, mixed>>}
     */
    public function period(string $from, string $to, ?string $userId, int $limit = 0): array
    {
        $hours = DB::table('work_order_hours as h')->join('work_orders as w', 'w.id', '=', 'h.work_order_id')
            ->where('h.tenant_id', $this->tenantId())->where('w.tenant_id', $this->tenantId())->whereNull('w.deleted_at')
            ->whereBetween('h.work_date', [$from, $to])
            ->when($userId !== null, static fn ($query) => $query->where('h.user_id', $userId))
            ->orderBy('h.work_date')->orderBy('h.user_name')->orderBy('w.number')
            ->when($limit > 0, static fn ($query) => $query->limit($limit))
            ->get(['h.id', 'h.work_date', 'h.user_id', 'h.user_name', 'h.start_time', 'h.end_time', 'h.break_minutes', 'h.minutes', 'h.kind', 'h.note',
                'w.id as work_order_id', 'w.number', 'w.title', 'w.customer_name']);
        $materials = DB::table('work_order_materials as m')->join('work_orders as w', 'w.id', '=', 'm.work_order_id')
            ->where('m.tenant_id', $this->tenantId())->where('w.tenant_id', $this->tenantId())->whereNull('w.deleted_at')
            ->whereBetween('m.used_on', [$from, $to])
            ->when($userId !== null, static fn ($query) => $query->where('m.user_id', $userId))
            ->orderBy('m.used_on')->orderBy('m.user_name')->orderBy('w.number')
            ->when($limit > 0, static fn ($query) => $query->limit($limit))
            ->get(['m.id', 'm.used_on', 'm.user_id', 'm.user_name', 'm.code', 'm.description', 'm.unit', 'm.quantity_hundredths', 'm.note',
                'w.id as work_order_id', 'w.number', 'w.title', 'w.customer_name']);

        return [
            'hours' => self::rows($hours->all()),
            'materials' => self::rows($materials->all()),
        ];
    }

    /**
     * The work order for a booking, locked: exists and, for whoever may not plan, is not closed.
     *
     * @throws WorkOrderRefused
     */
    private function openFor(string $workOrderId, bool $canPlan): WorkOrder
    {
        $workOrder = $this->book->lock($workOrderId);
        if (! $canPlan && $workOrder->isLocked()) {
            throw WorkOrderRefused::because('locked');
        }
        if (WorkOrderCostingRecord::isFinal($workOrder->id)) {
            throw WorkOrderRefused::because('costing_final');
        }

        return $workOrder;
    }

    /**
     * @throws WorkOrderRefused
     */
    private function forUser(?string $userId, User $actor, bool $canPlan): User
    {
        if ($userId === null || $userId === $actor->id) {
            return $actor;
        }
        if (! $canPlan) {
            throw WorkOrderRefused::because('for_other');
        }
        $user = User::query()->select(['id', 'name', 'disabled_at'])->whereKey($userId)->whereNull('disabled_at')->first();
        if ($user === null) {
            throw WorkOrderRefused::because('invalid_assignee');
        }

        return $user;
    }

    /**
     * @throws WorkOrderRefused
     */
    private function ownHours(WorkOrder $workOrder, string $entryId, User $actor, bool $canPlan): WorkOrderHour
    {
        $entry = WorkOrderHour::query()->select(WorkOrderHour::COLUMNS)->whereKey($entryId)->where('work_order_id', $workOrder->id)->lockForUpdate()->first();
        if ($entry === null) {
            throw WorkOrderRefused::because('entry_not_found');
        }
        if (! $canPlan && $entry->user_id !== $actor->id) {
            throw WorkOrderRefused::because('not_own');
        }

        return $entry;
    }

    /**
     * @throws WorkOrderRefused
     */
    private function ownMaterial(WorkOrder $workOrder, string $entryId, User $actor, bool $canPlan): WorkOrderMaterial
    {
        $entry = WorkOrderMaterial::query()->select(WorkOrderMaterial::COLUMNS)->whereKey($entryId)->where('work_order_id', $workOrder->id)->lockForUpdate()->first();
        if ($entry === null) {
            throw WorkOrderRefused::because('entry_not_found');
        }
        if (! $canPlan && $entry->user_id !== $actor->id) {
            throw WorkOrderRefused::because('not_own');
        }

        return $entry;
    }

    /**
     * @param  HoursInput  $input
     *
     * @throws WorkOrderRefused
     */
    private function fillHours(WorkOrderHour $entry, array $input): void
    {
        $date = WorkOrderData::date($input['work_date']);
        if ($date === null) {
            throw new WorkOrderRefused('invalid_hours', 422, 'Vul een geldige datum in.');
        }
        self::notInFuture($date);
        $start = WorkOrderData::time($input['start_time'] ?? null);
        $end = WorkOrderData::time($input['end_time'] ?? null);
        $break = max(0, min(self::MAX_MINUTES, $input['break_minutes'] ?? 0));
        if ($start !== null && $end !== null) {
            $minutes = self::minutesOf($end) - self::minutesOf($start);
            $minutes = ($minutes <= 0 ? $minutes + 1440 : $minutes) - $break;
        } else {
            [$start, $end, $break] = [null, null, 0];
            $minutes = $input['minutes'] ?? 0;
        }
        if ($minutes <= 0) {
            throw new WorkOrderRefused('invalid_hours', 422, 'Vul de begin- en eindtijd of het aantal uren in.');
        }
        if ($minutes > self::MAX_MINUTES) {
            throw new WorkOrderRefused('invalid_hours', 422, 'Meer dan 24 uur op één dag kan niet.');
        }
        $kind = $input['kind'] ?? 'werk';
        $entry->forceFill([
            'work_date' => $date, 'start_time' => $start, 'end_time' => $end, 'break_minutes' => $break, 'minutes' => $minutes,
            'kind' => isset(WorkOrderHour::KINDS[$kind]) ? $kind : 'werk', 'step_id' => mb_substr($input['step_id'] ?? '', 0, 40),
            'note' => trim(mb_substr($input['note'] ?? '', 0, 500)),
        ]);
    }

    /**
     * @param  MaterialInput  $input
     *
     * @throws WorkOrderRefused
     */
    private function fillMaterial(WorkOrderMaterial $entry, array $input): void
    {
        $date = WorkOrderData::date($input['used_on']);
        if ($date === null) {
            throw new WorkOrderRefused('invalid_material', 422, 'Vul een geldige datum in.');
        }
        self::notInFuture($date);
        $quantity = $input['quantity_hundredths'];
        if ($quantity === 0 || abs($quantity) > 10_000_000) {
            throw new WorkOrderRefused('invalid_material', 422, 'Vul een aantal in (negatief voor retour).');
        }
        $articleId = $input['article_id'] ?? null;
        $code = trim(mb_substr($input['code'] ?? '', 0, 40));
        $description = trim(mb_substr($input['description'] ?? '', 0, 500));
        $unit = trim(mb_substr($input['unit'] ?? '', 0, 12));
        $article = is_string($articleId) ? $this->articles->find($articleId) : ($code !== '' ? ($this->articles->byCodes([$code])[mb_strtoupper($code)] ?? null) : null);
        if (is_string($articleId) && $article === null) {
            throw new WorkOrderRefused('invalid_material', 422, 'Dit artikel bestaat niet (meer).');
        }
        if ($article !== null && $article['is_group']) {
            throw new WorkOrderRefused('invalid_material', 422, 'Kies de maat of uitvoering (subartikel) van dit artikel.');
        }
        if ($article !== null) {
            $code = $article['code'];
            $description = $description !== '' ? $description : $article['name'];
            $unit = $unit !== '' ? $unit : $article['unit'];
        }
        if ($description === '' && $code === '') {
            throw new WorkOrderRefused('invalid_material', 422, 'Kies een materiaal of vul een omschrijving in.');
        }
        $entry->forceFill([
            'used_on' => $date, 'article_id' => $article['id'] ?? null, 'code' => $code, 'description' => $description, 'unit' => $unit,
            'quantity_hundredths' => $quantity, 'note' => trim(mb_substr($input['note'] ?? '', 0, 500)),
        ]);
        // Only given by whoever may see prices; a change without them keeps the stored price.
        if (array_key_exists('unit_price_cents', $input)) {
            $entry->unit_price_cents = $input['unit_price_cents'] === null ? null : WorkOrderData::price($input['unit_price_cents']);
            $entry->vat_rate = ($input['vat_rate'] ?? null) === null ? null : WorkOrderData::vatRate($input['vat_rate']);
        }
    }

    /**
     * @throws WorkOrderRefused
     */
    private static function notInFuture(string $date): void
    {
        if ($date > CarbonImmutable::now('Europe/Amsterdam')->addDay()->toDateString()) {
            throw WorkOrderRefused::because('future');
        }
    }

    private static function minutesOf(string $time): int
    {
        return (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
    }

    private function hoursEntry(string $id): WorkOrderHour
    {
        return WorkOrderHour::query()->select(WorkOrderHour::COLUMNS)->whereKey($id)->firstOrFail();
    }

    private function materialEntry(string $id): WorkOrderMaterial
    {
        return WorkOrderMaterial::query()->select(WorkOrderMaterial::COLUMNS)->whereKey($id)->firstOrFail();
    }

    /** A booking changes the work order: its moment moves, so an offline save on an older state is caught. */
    private function touch(WorkOrder $workOrder): void
    {
        WorkOrder::query()->whereKey($workOrder->id)->update(['updated_at' => CarbonImmutable::now()]);
    }

    private function tenantId(): string
    {
        return app(Tenancy::class)->id();
    }

    /**
     * Query rows as plain arrays with column names as keys.
     *
     * @param  array<array-key, object>  $rows
     * @return list<array<string, mixed>>
     */
    private static function rows(array $rows): array
    {
        $result = [];
        foreach ($rows as $row) {
            $values = [];
            foreach (get_object_vars($row) as $column => $value) {
                $values[(string) $column] = $value;
            }
            $result[] = $values;
        }

        return $result;
    }
}
