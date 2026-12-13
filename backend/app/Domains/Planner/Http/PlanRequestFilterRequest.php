<?php

namespace App\Domains\Planner\Http;

use App\Domains\Planner\PlanHistory;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Eloquent\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The filters of Beheer > Aanvragen and its Excel export: action, user, period (Amsterdam days) and search text. */
final class PlanRequestFilterRequest extends FormRequest
{
    /** The steps of the timeline, as in the `plan_history_action_check` constraint. */
    public const array ACTIONS = ['aangemaakt', 'bijgewerkt', 'verwijderd', 'ter_controle', 'goedgekeurd', 'heropend', 'ingediend'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'action' => ['sometimes', 'nullable', Rule::in(self::ACTIONS)],
            'user' => ['sometimes', 'nullable', 'uuid'],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,200'],
        ];
    }

    /**
     * The timeline of all plans (also of deleted and purged plans) with the customer and address of the plan, newest
     * first. The plan is joined in the same organisation; a purged plan has no row and shows empty texts.
     *
     * @return Builder<PlanHistory>
     */
    public function requestQuery(): Builder
    {
        $query = PlanHistory::query()
            ->leftJoin('plans', static function (JoinClause $join): void {
                $join->on('plans.id', '=', 'plan_history.plan_id')->on('plans.tenant_id', '=', 'plan_history.tenant_id');
            })
            ->select([
                'plan_history.id', 'plan_history.plan_id', 'plan_history.user_id', 'plan_history.action', 'plan_history.title',
                'plan_history.summary', 'plan_history.created_at', 'plan_history.updated_at',
                'plans.customer_name', 'plans.address', 'plans.deleted_at as plan_deleted_at', 'plans.id as plan_row_id',
            ])
            ->selectRaw('plan_history.snapshot is not null as has_snapshot')
            ->orderByDesc('plan_history.updated_at')->orderByDesc('plan_history.id');
        if ($this->filled('action')) {
            $query->where('plan_history.action', $this->string('action')->toString());
        }
        if ($this->filled('user')) {
            $query->where('plan_history.user_id', $this->string('user')->toString());
        }
        if ($this->filled('from')) {
            $query->where('plan_history.updated_at', '>=', CarbonImmutable::parse($this->string('from')->toString(), 'Europe/Amsterdam')->startOfDay());
        }
        if ($this->filled('to')) {
            $query->where('plan_history.updated_at', '<', CarbonImmutable::parse($this->string('to')->toString(), 'Europe/Amsterdam')->addDay()->startOfDay());
        }
        $term = trim($this->string('q')->toString());
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(static function (BuilderContract $inner) use ($like): void {
                $inner->where('plan_history.title', 'ilike', $like)->orWhere('plans.customer_name', 'ilike', $like)->orWhere('plans.address', 'ilike', $like);
            });
        }

        return $query;
    }
}
