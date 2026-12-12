<?php

namespace App\Domains\Planner;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Reading and saving plans with the same rule as the old application: a user sees his own plans, with the right
 * plannen.alle every plan of the organisation. Deleted plans are never found.
 */
final class PlanStore
{
    /** A plan this user may see, or null (also for an id that is no uuid). */
    public function find(User $user, string $id): ?Plan
    {
        if (! Str::isUuid($id)) {
            return null;
        }
        $query = Plan::query()->select(Plan::COLUMNS)->whereKey($id)->whereNull('deleted_at');
        if (! $user->hasRight('plannen.alle')) {
            $query->where('owner_id', $user->id);
        }

        return $query->first();
    }

    /**
     * Saves the drawing as a new concept of this user, or over an existing plan he may see (null when he may not).
     *
     * @param  array<string, mixed>  $state
     */
    public function save(User $user, ?string $planId, array $state, string $via): ?Plan
    {
        $plan = $planId === null ? new Plan : $this->find($user, $planId);
        if ($plan === null) {
            return null;
        }
        $meta = is_array($state['meta'] ?? null) ? $state['meta'] : [];
        if (! $plan->exists) {
            $plan->owner_id = $user->id;
            $plan->submitted_via = $via;
        }
        $plan->title = mb_substr(self::text($meta['name'] ?? null) ?: 'Beregeningsplan', 0, 120);
        $plan->customer_name = mb_substr(self::text($meta['customer'] ?? null), 0, 120);
        $plan->address = mb_substr(self::text($meta['address'] ?? null), 0, 200);
        $plan->data = $state;
        // A changed approved plan goes back for review, like in the planner.
        if ($plan->exists && $plan->review_status === Plan::APPROVED) {
            $plan->review_status = Plan::IN_REVIEW;
        }
        $plan->save();

        return $plan;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
