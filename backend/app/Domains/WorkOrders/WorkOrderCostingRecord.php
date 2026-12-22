<?php

namespace App\Domains\WorkOrders;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The saved nacalculatie of a work order (ADR 0170). As a concept `lines` holds only what the administrator changed or
 * added; once final it holds every line with the cost price of that moment. No row: nothing was changed yet.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $work_order_id
 * @property string $status
 * @property int $revision
 * @property list<array<string, mixed>> $lines
 * @property CarbonImmutable|null $finalized_at
 * @property string|null $finalized_by
 * @property string $finalized_by_name
 */
final class WorkOrderCostingRecord extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'work_order_costings';

    public const string CONCEPT = 'concept';

    public const string FINAL = 'definitief';

    public const array COLUMNS = ['id', 'work_order_id', 'status', 'revision', 'lines', 'finalized_at', 'finalized_by', 'finalized_by_name'];

    /** Whether the nacalculatie of this work order is final. */
    public static function isFinal(string $workOrderId): bool
    {
        return self::query()->where('work_order_id', $workOrderId)->where('status', self::FINAL)->exists();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['lines' => 'array', 'revision' => 'integer', 'finalized_at' => 'immutable_datetime'];
    }
}
