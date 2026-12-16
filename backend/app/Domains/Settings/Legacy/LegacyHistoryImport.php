<?php

namespace App\Domains\Settings\Legacy;

use App\Domains\Audit\AuditEntry;
use App\Domains\Planner\PlanHistory;
use App\Domains\Settings\AiUsage;
use App\Models\User;
use App\Support\Legacy\LegacySchema;
use App\Support\Legacy\LegacyValue;
use Illuminate\Support\Facades\DB;

/**
 * Takes the history of the old app over (TAK-0098): the timeline per plan (`history` to `plan_history`), the AI usage
 * (`ai_usage`, so the cost overview and the daily ceiling keep counting) and the audit log (`audit` to `audit_log`).
 * Every row keeps its id, so a second run skips what is here and adds only what is new. A staff member is found
 * again on e-mail address; a customer or an unknown account stays empty (the row comes along without user).
 * The old audit actions keep their name with the prefix `oud.`, the old detail goes into the context.
 */
final class LegacyHistoryImport
{
    private const int CHUNK = 500;

    /** The plan actions the timeline here knows (check constraint of plan_history). */
    private const array PLAN_ACTIONS = ['aangemaakt', 'bijgewerkt', 'verwijderd', 'ter_controle', 'goedgekeurd', 'heropend', 'ingediend'];

    /** @var array<string, string|null> old user id => user id here */
    private array $users = [];

    /**
     * @return array<string, int> counts for the report
     */
    public function run(LegacySchema $legacy, string $legacyTenantId, bool $dryRun = false): array
    {
        $counts = [
            'plan_history' => 0, 'plan_history_existing' => 0, 'plan_history_skipped' => 0,
            'ai_usage' => 0, 'ai_usage_existing' => 0,
            'audit' => 0, 'audit_existing' => 0,
        ];
        $this->users = $this->users($legacy, $legacyTenantId);

        DB::beginTransaction();
        try {
            if ($legacy->has('history')) {
                $this->planHistory($legacy, $legacyTenantId, $counts);
            }
            if ($legacy->has('ai_usage')) {
                $this->aiUsage($legacy, $legacyTenantId, $counts);
            }
            if ($legacy->has('audit')) {
                $this->audit($legacy, $legacyTenantId, $counts);
            }
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        return $counts;
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function planHistory(LegacySchema $legacy, string $legacyTenantId, array &$counts): void
    {
        $legacy->table('history')->where('tenant_id', $legacyTenantId)
            ->select(['id', 'user_id', 'plan_id', 'action', 'title', 'summary', 'snapshot', 'created_at', 'updated_at'])
            ->orderBy('id')->chunk(self::CHUNK, function ($rows) use (&$counts): void {
                $existing = PlanHistory::query()->whereIn('id', $rows->map(static fn (object $row): string => LegacyValue::id($row->id))->all())->pluck('id')->flip();
                foreach ($rows as $row) {
                    $id = LegacyValue::id($row->id);
                    $planId = LegacyValue::id($row->plan_id);
                    $action = LegacyValue::text($row->action, 20);
                    if ($existing->has($id)) {
                        $counts['plan_history_existing']++;

                        continue;
                    }
                    // A row without plan (or with an action the timeline does not know) has no place here.
                    if ($planId === '' || ! in_array($action, self::PLAN_ACTIONS, true)) {
                        $counts['plan_history_skipped']++;

                        continue;
                    }
                    $entry = new PlanHistory;
                    $entry->timestamps = false;
                    $entry->forceFill([
                        'id' => $id,
                        'plan_id' => $planId,
                        'user_id' => $this->users[LegacyValue::id($row->user_id)] ?? null,
                        'action' => $action,
                        'title' => LegacyValue::text($row->title, 120),
                        'summary' => self::json($row->summary) ?? [],
                        'snapshot' => self::json($row->snapshot),
                        'created_at' => LegacyValue::moment($row->created_at) ?? now(),
                        'updated_at' => LegacyValue::moment($row->updated_at) ?? LegacyValue::moment($row->created_at) ?? now(),
                    ])->save();
                    $counts['plan_history']++;
                }
            });
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function aiUsage(LegacySchema $legacy, string $legacyTenantId, array &$counts): void
    {
        $legacy->table('ai_usage')->where('tenant_id', $legacyTenantId)
            ->select(['id', 'user_id', 'feature', 'model', 'input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens', 'cost_usd_micro', 'cost_eur_micro', 'created_at'])
            ->orderBy('id')->chunk(self::CHUNK, function ($rows) use (&$counts): void {
                $existing = AiUsage::query()->whereIn('id', $rows->map(static fn (object $row): string => LegacyValue::id($row->id))->all())->pluck('id')->flip();
                foreach ($rows as $row) {
                    $id = LegacyValue::id($row->id);
                    if ($existing->has($id)) {
                        $counts['ai_usage_existing']++;

                        continue;
                    }
                    (new AiUsage)->forceFill([
                        'id' => $id,
                        // No foreign key: the usage stays counted for the daily ceiling even without a user here.
                        'user_id' => $this->users[LegacyValue::id($row->user_id)] ?? null,
                        'feature' => LegacyValue::text($row->feature, 40),
                        'model' => LegacyValue::text($row->model, 80),
                        'input_tokens' => LegacyValue::int($row->input_tokens),
                        'output_tokens' => LegacyValue::int($row->output_tokens),
                        'cache_read_tokens' => LegacyValue::int($row->cache_read_tokens),
                        'cache_write_tokens' => LegacyValue::int($row->cache_write_tokens),
                        'cost_usd_micro' => LegacyValue::int($row->cost_usd_micro),
                        'cost_eur_micro' => LegacyValue::int($row->cost_eur_micro),
                        'created_at' => LegacyValue::moment($row->created_at) ?? now(),
                    ])->save();
                    $counts['ai_usage']++;
                }
            });
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function audit(LegacySchema $legacy, string $legacyTenantId, array &$counts): void
    {
        $legacy->table('audit')->where('tenant_id', $legacyTenantId)
            ->select(['id', 'user_id', 'action', 'detail', 'ip', 'created_at'])
            ->orderBy('id')->chunk(self::CHUNK, function ($rows) use (&$counts): void {
                $existing = AuditEntry::query()->whereIn('id', $rows->map(static fn (object $row): string => LegacyValue::id($row->id))->all())->pluck('id')->flip();
                foreach ($rows as $row) {
                    $id = LegacyValue::id($row->id);
                    if ($existing->has($id)) {
                        $counts['audit_existing']++;

                        continue;
                    }
                    $ip = LegacyValue::text($row->ip, 45);
                    (new AuditEntry)->forceFill([
                        'id' => $id,
                        'event' => mb_substr('oud.'.LegacyValue::text($row->action, 60), 0, 64),
                        // No foreign key: the old user id stays when the account is not here, so the entry still names it.
                        'user_id' => $this->users[LegacyValue::id($row->user_id)] ?? self::uuidOrNull(LegacyValue::id($row->user_id)),
                        'ip_address' => $ip === '' ? null : $ip,
                        'user_agent' => null,
                        'context' => self::context($row->detail),
                        'occurred_at' => LegacyValue::moment($row->created_at) ?? now(),
                    ])->save();
                    $counts['audit']++;
                }
            });
    }

    /**
     * Old user id => user id here, matched on e-mail address (staff kept their address, not always their id).
     *
     * @return array<string, string|null>
     */
    private function users(LegacySchema $legacy, string $legacyTenantId): array
    {
        $here = [];
        foreach (User::query()->select(['id', 'email'])->get() as $user) {
            $here[mb_strtolower((string) $user->email)] = $user->id;
        }
        $users = [];
        foreach ($legacy->table('users')->where('tenant_id', $legacyTenantId)->select(['id', 'email'])->get() as $row) {
            $email = mb_strtolower(LegacyValue::text($row->email, 255));
            $users[LegacyValue::id($row->id)] = $email === '' ? null : ($here[$email] ?? null);
        }

        return $users;
    }

    /**
     * The old detail as a flat context: nested values become JSON text.
     *
     * @return array<string, scalar|null>|null
     */
    private static function context(mixed $detail): ?array
    {
        $decoded = self::json($detail);
        if ($decoded === null || $decoded === []) {
            return null;
        }
        $context = [];
        foreach ($decoded as $key => $value) {
            $context[(string) $key] = is_scalar($value) || $value === null ? $value : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return $context;
    }

    /**
     * An old JSON text (or already decoded value) as an array, or null.
     *
     * @return array<array-key, mixed>|null
     */
    private static function json(mixed $value): ?array
    {
        if (is_array($value)) {
            return $value;
        }
        $decoded = is_string($value) && $value !== '' ? json_decode($value, true) : null;

        return is_array($decoded) ? $decoded : null;
    }

    /** The id when it is a uuid, else null (an id from before the uuid conversion). */
    private static function uuidOrNull(string $id): ?string
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id) === 1 ? $id : null;
    }
}
