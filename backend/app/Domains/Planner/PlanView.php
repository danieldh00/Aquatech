<?php

namespace App\Domains\Planner;

use App\Models\User;

/**
 * The plans in the shape of the old API (ADR 0076: the planner screen is the old planner code, so its contract stays):
 * `{ id, title, customer, address, createdAt, updatedAt, revision, owner, review, summary, deletedAt, historyCount }` and with
 * `data` (including the background) for one plan.
 */
final class PlanView
{
    public const string ARCHIVE_HIDE = 'verberg';

    public const string ARCHIVE_ONLY = 'alleen';

    public const string ARCHIVE_ALL = 'alles';

    /** At most this many plans per list; the newest first. */
    public const int LIMIT = 2000;

    /**
     * The plans for the overview and "Mijn plannen": own plans, or all with `$all`. Deleted plans and the timeline
     * count only for a beheerder (`$admin`). `truncated` says that more than LIMIT plans matched (the screen says so).
     *
     * @return array{items: list<array<string, mixed>>, truncated: bool}
     */
    public static function list(User $user, bool $all, ?string $review, string $archive, bool $withDeleted, bool $admin): array
    {
        $query = Plan::query()
            ->select(['id', 'owner_id', 'title', 'customer_name', 'address', 'review_status', 'review_question', 'review_requested_at',
                'reviewed_by', 'reviewed_at', 'submitted_via', 'archived_at', 'deleted_at', 'created_at', 'updated_at', 'revision'])
            ->selectRaw("data->'areas' as areas_json")
            ->selectRaw("case when jsonb_typeof(data->'sprinklers') = 'array' then jsonb_array_length(data->'sprinklers') else 0 end as sprinkler_count")
            ->selectRaw("case when jsonb_typeof(data->'zones') = 'array' then jsonb_array_length(data->'zones') else 0 end as zone_count")
            ->selectRaw("case when jsonb_typeof(data->'elements') = 'array' then jsonb_array_length(data->'elements') else 0 end as element_count");
        if ($admin) {
            $query->selectSub(PlanHistory::query()->selectRaw('count(*)')->whereColumn('plan_history.plan_id', 'plans.id'), 'history_count');
        }
        if (! $all) {
            PlanStore::ownedBy($query, $user);
        }
        if (! ($admin && $withDeleted)) {
            $query->whereNull('deleted_at');
        }
        if (in_array($review, [Plan::CONCEPT, Plan::IN_REVIEW, Plan::APPROVED], true)) {
            $query->where('review_status', $review);
        }
        match ($archive) {
            self::ARCHIVE_ONLY => $query->whereNotNull('archived_at'),
            self::ARCHIVE_ALL => null,
            default => $query->whereNull('archived_at'),
        };
        $plans = $query->orderByDesc('updated_at')->orderBy('id')->limit(self::LIMIT + 1)->get();
        $truncated = $plans->count() > self::LIMIT;
        $plans = $plans->take(self::LIMIT);

        $names = self::names($plans->pluck('owner_id')->merge($plans->pluck('reviewed_by'))->filter()->unique()->values()->all());
        $rows = [];
        foreach ($plans as $plan) {
            $attributes = $plan->getAttributes();
            $areas = is_string($attributes['areas_json'] ?? null) ? json_decode($attributes['areas_json'], true) : null;
            $row = self::base($plan, $names);
            $row['summary'] = PlanSummary::of($areas, self::int($attributes['sprinkler_count'] ?? 0),
                self::int($attributes['zone_count'] ?? 0), self::int($attributes['element_count'] ?? 0));
            $row['deletedAt'] = $plan->deleted_at?->toIso8601String();
            $row['archivedAt'] = $plan->archived_at?->toIso8601String();
            if ($admin) {
                $row['historyCount'] = self::int($attributes['history_count'] ?? 0);
            }
            $rows[] = $row;
        }

        return ['items' => $rows, 'truncated' => $truncated];
    }

    /**
     * One plan with its drawing; the background goes back into `data.background`, as the planner expects.
     *
     * @return array<string, mixed>
     */
    public static function detail(Plan $plan): array
    {
        $names = self::names(array_values(array_filter([$plan->owner_id, $plan->reviewed_by])));
        $data = $plan->data;
        $stored = Plan::query()->whereKey($plan->id)->value('background');
        $background = PlanBackground::unpack(is_string($stored) ? $stored : null);
        if ($background !== null) {
            $data['background'] = $background;
        }

        return [...self::base($plan, $names), 'data' => $data === [] ? new \stdClass : $data];
    }

    /**
     * The answer after saving: the plan without the drawing, plus its review status.
     *
     * @return array<string, mixed>
     */
    public static function saved(Plan $plan): array
    {
        return [
            'id' => $plan->id,
            'title' => $plan->title,
            'customer' => $plan->customer_name,
            'address' => $plan->address,
            'createdAt' => $plan->created_at?->toIso8601String(),
            'updatedAt' => $plan->updated_at?->toIso8601String(),
            'reviewStatus' => $plan->review_status,
            'revision' => $plan->revision,
        ];
    }

    /**
     * @return array{status: string, question: string, requestedAt: string|null, reviewedAt: string|null, reviewedBy: string|null, via: string}
     */
    public static function review(Plan $plan, ?string $reviewerName = null): array
    {
        if ($reviewerName === null && $plan->reviewed_by !== null) {
            $reviewerName = self::names([$plan->reviewed_by])[$plan->reviewed_by] ?? 'Verwijderde gebruiker';
        }

        return [
            'status' => $plan->review_status,
            'question' => $plan->review_question,
            'requestedAt' => $plan->review_requested_at?->toIso8601String(),
            'reviewedAt' => $plan->reviewed_at?->toIso8601String(),
            'reviewedBy' => $plan->reviewed_by === null ? null : $reviewerName,
            'via' => $plan->submitted_via,
        ];
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    private static function base(Plan $plan, array $names): array
    {
        return [
            'id' => $plan->id,
            'title' => $plan->title,
            'customer' => $plan->customer_name,
            'address' => $plan->address,
            'createdAt' => $plan->created_at?->toIso8601String(),
            'updatedAt' => $plan->updated_at?->toIso8601String(),
            'revision' => $plan->revision,
            'owner' => $plan->owner_id === null ? null : ['id' => $plan->owner_id, 'displayName' => $names[$plan->owner_id] ?? 'Verwijderde gebruiker'],
            'review' => self::review($plan, $plan->reviewed_by === null ? null : ($names[$plan->reviewed_by] ?? 'Verwijderde gebruiker')),
        ];
    }

    /**
     * Display names of users in one query.
     *
     * @param  array<mixed>  $ids
     * @return array<string, string>
     */
    public static function names(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $names = [];
        foreach (User::query()->select(['id', 'name'])->whereIn('id', $ids)->get() as $user) {
            $names[$user->id] = $user->name;
        }

        return $names;
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
