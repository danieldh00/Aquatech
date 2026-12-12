<?php

namespace App\Domains\Planner;

use App\Domains\Klanten\Customer;
use App\Models\User;
use App\Support\Legacy\LegacySchema;
use App\Support\Legacy\LegacyValue;
use Illuminate\Support\Facades\DB;

/**
 * Takes the plans and the own sprinkler library of the old application over (ADR 0075). A plan keeps its id, so links
 * in old mails and quotes keep pointing at it. The owner is found again: a customer by id (customers keep their id,
 * ADR 0024), a staff member by e-mail address. A plan whose staff member is not here yet waits for a later start
 * (`plans_waiting`); a plan of a guest, a system account or a disabled account comes along without owner (visible with
 * plannen.alle). The background image moves to its own column.
 *
 * Idempotent: a plan that is here already (same id) is skipped; the library is only taken over while it is empty here.
 */
final class LegacyPlanImport
{
    private const array COLUMNS = [
        'id', 'owner_id', 'title', 'customer', 'address', 'data', 'review_status', 'review_question', 'review_requested_at',
        'reviewed_at', 'submitted_via', 'archived_at', 'created_at', 'updated_at',
    ];

    /** Plans per round: a plan can carry a background image of a few MB. */
    private const int CHUNK = 50;

    /**
     * @return array{plans_imported: int, plans_existing: int, plans_waiting: int, plans_without_owner: int, plans_unreadable: int, library_imported: int}
     */
    public function run(LegacySchema $legacy, string $legacyTenantId, bool $dryRun = false): array
    {
        $counts = ['plans_imported' => 0, 'plans_existing' => 0, 'plans_waiting' => 0, 'plans_without_owner' => 0, 'plans_unreadable' => 0, 'library_imported' => 0];
        $owners = $this->owners($legacy, $legacyTenantId);

        $legacy->table('plans')->select(self::COLUMNS)->where('tenant_id', $legacyTenantId)->whereNull('deleted_at')
            ->orderBy('id')->chunk(self::CHUNK, function ($rows) use (&$counts, $owners, $dryRun): void {
                $existing = Plan::query()->whereIn('id', $rows->pluck('id')->map(LegacyValue::id(...))->all())->pluck('id')->flip()->all();
                foreach ($rows as $row) {
                    $id = LegacyValue::id($row->id);
                    if (isset($existing[$id])) {
                        $counts['plans_existing']++;

                        continue;
                    }
                    $owner = $owners[LegacyValue::id($row->owner_id)] ?? [];
                    if ($owner['wait'] ?? false) {
                        $counts['plans_waiting']++;

                        continue;
                    }
                    $data = is_string($row->data) ? json_decode($row->data, true) : null;
                    if (! is_array($data)) {
                        $counts['plans_unreadable']++;

                        continue;
                    }
                    $background = is_string($data['background'] ?? null) ? $data['background'] : null;
                    unset($data['background']);
                    $counts['plans_imported']++;
                    if (($owner['user'] ?? null) === null && ($owner['customer'] ?? null) === null) {
                        $counts['plans_without_owner']++;
                    }
                    if ($dryRun) {
                        continue;
                    }
                    $status = in_array($row->review_status, [Plan::CONCEPT, Plan::IN_REVIEW, Plan::APPROVED], true) ? $row->review_status : Plan::CONCEPT;
                    $plan = new Plan;
                    $plan->timestamps = false;
                    $plan->forceFill([
                        'id' => $id,
                        'owner_id' => $owner['user'] ?? null,
                        'customer_id' => $owner['customer'] ?? null,
                        'title' => LegacyValue::text($row->title, 120) ?: 'Beregeningsplan',
                        'customer_name' => LegacyValue::text($row->customer, 120),
                        'address' => LegacyValue::text($row->address, 200),
                        'data' => $data,
                        'background' => $background,
                        'review_status' => $status,
                        'review_question' => LegacyValue::text($row->review_question, 500),
                        'review_requested_at' => LegacyValue::moment($row->review_requested_at),
                        'reviewed_at' => LegacyValue::moment($row->reviewed_at),
                        'submitted_via' => LegacyValue::text($row->submitted_via, 20) === '' ? 'import' : LegacyValue::text($row->submitted_via, 20),
                        'archived_at' => LegacyValue::moment($row->archived_at),
                        'created_at' => LegacyValue::moment($row->created_at) ?? now(),
                        'updated_at' => LegacyValue::moment($row->updated_at) ?? now(),
                    ])->save();
                }
            });

        if ($legacy->has('sprinkler_library') && ! SprinklerEntry::query()->exists()) {
            $entries = $legacy->table('sprinkler_library')->select(['kind', 'key', 'data'])->where('tenant_id', $legacyTenantId)->orderBy('kind')->orderBy('key')->get();
            DB::transaction(function () use ($entries, &$counts, $dryRun): void {
                foreach ($entries as $row) {
                    $data = is_string($row->data) ? json_decode($row->data, true) : null;
                    if (! is_array($data) || ! in_array($row->kind, ['body', 'nozzle'], true)) {
                        continue;
                    }
                    $counts['library_imported']++;
                    if (! $dryRun) {
                        $entry = new SprinklerEntry;
                        $entry->forceFill(['kind' => $row->kind, 'key' => LegacyValue::text($row->key, 120), 'data' => $data])->save();
                    }
                }
            });
        }

        return $counts;
    }

    /**
     * Per old owner id who owns the plan here: ['customer' => id], ['user' => id], [] (no owner) or ['wait' => true].
     *
     * @return array<string, array{user?: string, customer?: string, wait?: bool}>
     */
    private function owners(LegacySchema $legacy, string $legacyTenantId): array
    {
        $ownerIds = $legacy->table('plans')->where('tenant_id', $legacyTenantId)->whereNull('deleted_at')->distinct()->pluck('owner_id')
            ->map(LegacyValue::id(...))->filter()->values()->all();
        $customers = Customer::query()->whereIn('id', $ownerIds)->pluck('id')->flip()->all();
        $owners = [];
        foreach ($legacy->table('users')->select(['id', 'email', 'kind', 'disabled'])->whereIn('id', $ownerIds)->get() as $user) {
            $id = LegacyValue::id($user->id);
            if (isset($customers[$id])) {
                $owners[$id] = ['customer' => $id];

                continue;
            }
            $email = mb_strtolower(LegacyValue::text($user->email, 255));
            $here = $email === '' ? null : User::query()->whereRaw('lower(email) = ?', [$email])->value('id');
            if (is_string($here)) {
                $owners[$id] = ['user' => $here];
            } elseif ($user->kind !== 'account' || LegacyValue::flag($user->disabled)) {
                $owners[$id] = [];
            } else {
                $owners[$id] = ['wait' => true];
            }
        }

        return $owners;
    }
}
