<?php

namespace App\Domains\WorkOrders;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A line of hours booked on a work order (ADR 0080): a date and either start/end time with a break, or a number of
 * minutes. Kind werk, reistijd or meerwerk.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $work_order_id
 * @property string|null $user_id
 * @property string $user_name
 * @property CarbonImmutable $work_date
 * @property string|null $start_time
 * @property string|null $end_time
 * @property int $break_minutes
 * @property int $minutes
 * @property string $kind
 * @property string $step_id
 * @property string $note
 * @property string|null $client_id
 * @property string|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class WorkOrderHour extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'work_order_hours';

    public const array KINDS = ['werk' => 'Werk', 'reistijd' => 'Reistijd', 'meerwerk' => 'Meerwerk'];

    public const array COLUMNS = [
        'id', 'work_order_id', 'user_id', 'user_name', 'work_date', 'start_time', 'end_time', 'break_minutes', 'minutes', 'kind', 'step_id',
        'note', 'client_id', 'created_by', 'created_at', 'updated_at',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['break_minutes' => 0, 'kind' => 'werk', 'step_id' => '', 'note' => '', 'user_name' => ''];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_date' => 'immutable_date',
            'break_minutes' => 'integer',
            'minutes' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
