<?php

namespace App\Domains\Planner;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One step in the timeline of a plan (ADR 0076). `snapshot` is the drawing without the background image.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $plan_id
 * @property string|null $user_id
 * @property string $action
 * @property string $title
 * @property array<string, mixed> $summary
 * @property array<string, mixed>|null $snapshot
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class PlanHistory extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'plan_history';

    /** Columns of the timeline list: never the snapshot. */
    public const array COLUMNS = ['id', 'tenant_id', 'plan_id', 'user_id', 'action', 'title', 'summary', 'created_at', 'updated_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'summary' => 'array',
            'snapshot' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
