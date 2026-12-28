<?php

namespace App\Domains\Planner;

use App\Domains\Klanten\Customer;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reading and saving plans with the same rules as the old application (ADR 0075, 0076): a user sees his own plans, with
 * the right plannen.alle every plan of the organisation. Deleted plans are never found, except by a beheerder in the
 * list. Every change gets a step in the timeline (`plan_history`).
 */
final class PlanStore
{
    public function __construct(private readonly Tenancy $tenancy) {}

    /** Changes by the same user within this many minutes are one step in the timeline. */
    private const int MERGE_MINUTES = 30;

    /** A plan this user may see, or null (also for an id that is no uuid). */
    public function find(User $user, string $id): ?Plan
    {
        if (! Str::isUuid($id)) {
            return null;
        }
        $query = Plan::query()->select(Plan::COLUMNS)->whereKey($id)->whereNull('deleted_at');
        if (! $user->hasRight('plannen.alle')) {
            self::ownedBy($query, $user);
        }

        return $query->first();
    }

    /**
     * Limits a plan query to the plans of this user: the ones he made, and the ones of his customer card. A plan the
     * old app took over for a customer has no owner, only `customer_id` (LegacyPlanImport, TAK-0121).
     *
     * @param  Builder<Plan>  $query
     */
    public static function ownedBy(Builder $query, User $user): void
    {
        $query->where(fn (Builder $own) => $own->where('owner_id', $user->id)
            ->orWhereIn('customer_id', Customer::query()->select('id')->where('user_id', $user->id)->whereNull('anonymized_at')));
    }

    /** Whether this user owns the plan (made it, or it is a plan of his customer card). */
    public static function isOwner(Plan $plan, User $user): bool
    {
        if ($plan->owner_id === $user->id) {
            return true;
        }

        return $plan->customer_id !== null
            && Customer::query()->whereKey($plan->customer_id)->where('user_id', $user->id)->whereNull('anonymized_at')->exists();
    }

    /**
     * Saves the drawing as a new concept of this user, or over an existing plan he may see (null when he may not).
     * A `background` in the drawing goes to its own column; without that key the stored background stays. The same
     * drawing again changes nothing, so browsing through an approved plan keeps the approval.
     *
     * @param  array<string, mixed>  $state
     * @param  int|null  $revision  the revision the change was made on; null = do not check (the AI connection)
     *
     * @throws PlanChangedException when the plan has another revision by now
     */
    public function save(User $user, ?string $planId, array $state, string $via, ?int $revision = null): ?Plan
    {
        $plan = $planId === null ? new Plan : $this->find($user, $planId);
        if ($plan === null) {
            return null;
        }
        $hasBackground = array_key_exists('background', $state);
        $background = PlanBackground::pack($state['background'] ?? null);
        unset($state['background'], $state['serverId'], $state['serverRevision'], $state['calc']);

        return DB::transaction(function () use ($user, $plan, $state, $via, $hasBackground, $background, $revision): Plan {
            if ($plan->exists) {
                // Two devices can save at the same moment: the second one waits here and then sees the new revision.
                $plan = Plan::query()->select(Plan::COLUMNS)->whereKey($plan->id)->lockForUpdate()->firstOrFail();
                if ($revision !== null && $revision !== $plan->revision) {
                    throw new PlanChangedException;
                }
                if ($this->isSame($plan, $state, $hasBackground, $background)) {
                    return $plan;
                }
                $plan->revision++;
            }
            $meta = is_array($state['meta'] ?? null) ? $state['meta'] : [];
            $isNew = ! $plan->exists;
            if ($isNew) {
                $plan->owner_id = $user->id;
                $plan->submitted_via = $via;
            }
            $plan->title = mb_substr(self::text($meta['name'] ?? null) ?: 'Beregeningsplan', 0, 120);
            $plan->customer_name = mb_substr(self::text($meta['customer'] ?? null), 0, 120);
            $plan->address = mb_substr(self::text($meta['address'] ?? null), 0, 200);
            $plan->data = $state;
            if ($hasBackground) {
                $plan->background = $background;
            }
            // A changed approved plan goes back for review, unless the one who changes it may approve (old rule);
            // a change through the AI connection always goes back.
            if (! $isNew && $plan->review_status === Plan::APPROVED && ($via === 'ai' || ! $user->hasRight('plannen.goedkeuren'))) {
                $plan->review_status = Plan::IN_REVIEW;
                $plan->review_requested_at = now()->toImmutable();
                $plan->reviewed_by = null;
                $plan->reviewed_at = null;
            }
            $plan->save();
            $this->record($plan, $user->id, $isNew ? 'aangemaakt' : 'bijgewerkt', $state, merge: ! $isNew);

            return $plan;
        });
    }

    /**
     * Whether the stored drawing is this one. PostgreSQL compares: jsonb ignores the order of keys and the notation of
     * numbers, which a comparison in PHP does not.
     *
     * @param  array<string, mixed>  $state
     */
    private function isSame(Plan $plan, array $state, bool $hasBackground, ?string $background): bool
    {
        $query = Plan::query()->whereKey($plan->id)->whereRaw('data = ?::jsonb', [json_encode($state, JSON_THROW_ON_ERROR)]);
        if ($hasBackground) {
            $query->whereRaw('background IS NOT DISTINCT FROM ?::text', [$background]);
        }

        return $query->exists();
    }

    /** Marks a plan as deleted (it stays in the timeline and for a beheerder). False when the user may not see it. */
    public function delete(User $user, string $id): bool
    {
        $plan = $this->find($user, $id);
        // Deleting stays with the owner or a beheerder (as in the old app): plannen.alle may see and edit, not delete.
        if ($plan === null || (! self::isOwner($plan, $user) && ! ($user->hasRight('plannen.volledig') && $user->hasRight('plannen.alle')))) {
            return false;
        }
        DB::transaction(function () use ($plan, $user): void {
            $plan->deleted_at = now()->toImmutable();
            $plan->save();
            $this->record($plan, $user->id, 'verwijderd', $plan->data);
        });

        return true;
    }

    /**
     * Offers a plan for review with a question.
     *
     * @return array<string, mixed>|null the review, or null when the user may not see the plan
     */
    public function requestReview(User $user, string $id, string $question): ?array
    {
        $plan = $this->find($user, $id);
        if ($plan === null) {
            return null;
        }
        DB::transaction(function () use ($plan, $user, $question): void {
            $plan->review_status = Plan::IN_REVIEW;
            $plan->review_question = mb_substr($question, 0, 500);
            $plan->review_requested_at = now()->toImmutable();
            $plan->reviewed_by = null;
            $plan->reviewed_at = null;
            if ($plan->submitted_via === '') {
                $plan->submitted_via = 'account';
            }
            $plan->save();
            $this->record($plan, $user->id, 'ter_controle', $plan->data);
        });

        return PlanView::review($plan);
    }

    /**
     * Approves a plan ('approve') or takes the approval back ('reopen').
     *
     * @param  int|null  $revision  the revision the reviewer saw; null = do not check
     * @return array<string, mixed>|null
     *
     * @throws PlanChangedException when the plan has another revision by now
     */
    public function review(User $user, string $id, bool $approve, ?int $revision): ?array
    {
        $plan = $this->find($user, $id);
        if ($plan === null) {
            return null;
        }
        $plan = DB::transaction(function () use ($plan, $user, $approve, $revision): Plan {
            // A colleague can save at the same moment: what is approved is what the reviewer saw.
            $plan = Plan::query()->select(Plan::COLUMNS)->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            if ($revision !== null && $revision !== $plan->revision) {
                throw new PlanChangedException;
            }
            $plan->review_status = $approve ? Plan::APPROVED : Plan::CONCEPT;
            $plan->reviewed_by = $approve ? $user->id : null;
            $plan->reviewed_at = $approve ? now()->toImmutable() : null;
            $plan->save();
            $this->record($plan, $user->id, $approve ? 'goedgekeurd' : 'heropend', $plan->data);

            return $plan;
        });

        return PlanView::review($plan);
    }

    /**
     * Removes a plan for good, also when it was deleted, and empties its timeline (AVG). Null when nothing was found, false
     * when a quote or work order still uses the plan: it would lose its zones and drawing.
     *
     * @return array{plan: bool, history: int}|false|null
     */
    public function purge(string $id): array|false|null
    {
        if (! Str::isUuid($id)) {
            return null;
        }

        return DB::transaction(function () use ($id): array|false|null {
            $exists = Plan::query()->whereKey($id)->lockForUpdate()->exists();
            if ($exists && $this->inUse($id)) {
                return false;
            }

            return $this->erase($id);
        });
    }

    /** A deleted quote or work order does not count: nobody can remove it for good, so the plan could never go (AVG). */
    private function inUse(string $id): bool
    {
        foreach (['quotes', 'work_orders'] as $table) {
            if (DB::table($table)->where('tenant_id', $this->tenancy->id())->where('plan_id', $id)->whereNull('deleted_at')->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * The purge itself, without the check on use: for the clean-up of drawings nobody handled, which has its own rule.
     *
     * @return array{plan: bool, history: int}|null
     */
    public function erase(string $id): ?array
    {
        return DB::transaction(function () use ($id): ?array {
            $cleared = PlanHistory::query()->where('plan_id', $id)
                ->update(['snapshot' => null, 'title' => 'Gewist plan', 'summary' => '{}']);
            $removed = Plan::query()->whereKey($id)->delete();

            return $removed === 0 && $cleared === 0 ? null : ['plan' => $removed > 0, 'history' => $cleared];
        });
    }

    /**
     * Adds a step to the timeline. A change merges with the previous change of the same user within 30 minutes.
     *
     * @param  array<string, mixed>  $data  the drawing without background
     */
    public function record(Plan $plan, ?string $userId, string $action, array $data, bool $merge = false): void
    {
        $summary = PlanSummary::ofData($data);
        if ($merge) {
            $last = PlanHistory::query()->select(['id', 'user_id', 'action', 'updated_at'])->where('plan_id', $plan->id)
                ->orderByDesc('created_at')->orderByDesc('id')->first();
            if ($last !== null && $last->action === 'bijgewerkt' && $last->user_id === $userId
                && $last->updated_at !== null && $last->updated_at->greaterThan(now()->subMinutes(self::MERGE_MINUTES))) {
                $last->forceFill(['title' => $plan->title, 'summary' => $summary, 'snapshot' => $data])->save();

                return;
            }
        }
        $entry = new PlanHistory;
        $entry->forceFill([
            'plan_id' => $plan->id,
            'user_id' => $userId,
            'action' => $action,
            'title' => $plan->title,
            'summary' => $summary,
            'snapshot' => $data,
        ])->save();
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
